<?php

namespace App\Services\Ai;

use App\Models\AiChannel;
use App\Models\AiKey;
use App\Models\AiModel;
use App\Models\User;
use Illuminate\Http\Client\Response as HttpResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * AI 网关：虚拟密钥鉴权、模型白名单/别名、预留结算、转发 OpenRouter。
 * 默认不保存提示词与回答正文，只记录 token 与人民币成本。
 */
class AiGatewayService
{
    public const ENDPOINT_PATHS = [
        'chat' => 'chat/completions',
        'responses' => 'responses',
        'messages' => 'messages',
        'embeddings' => 'embeddings',
    ];

    public function __construct(private AiEntitlementService $entitlements)
    {
    }

    public function authenticateKey(Request $request): AiKey
    {
        $plain = null;
        $auth = (string) $request->header('Authorization', '');
        if (str_starts_with($auth, 'Bearer ')) {
            $bearer = trim(substr($auth, 7));
            if (str_starts_with($bearer, 'bh-sk-')) {
                $plain = $bearer;
            }
        }
        $plain = $plain ?: $request->header('x-api-key');
        if (!$plain || !str_starts_with($plain, 'bh-sk-')) {
            throw new AiQuotaException('缺少或无效的 API Key', 401, 'invalid_api_key');
        }
        $key = AiKey::where('key_hash', AiKey::hashKey($plain))->first();
        if (!$key || !$key->enabled) {
            throw new AiQuotaException('API Key 无效或已停用', 401, 'invalid_api_key');
        }
        if ($key->expires_at !== null && $key->expires_at <= time()) {
            throw new AiQuotaException('API Key 已过期', 401, 'api_key_expired');
        }
        $user = User::find($key->user_id);
        if (!$user || $user->banned) {
            throw new AiQuotaException('账号不可用', 403, 'account_unavailable');
        }
        $key->setRelation('user', $user);
        return $key;
    }

    public function resolveModel(string $requested, string $endpoint, ?AiKey $key): AiModel
    {
        $aliases = (array) config('ai.aliases', []);
        $resolved = $aliases[$requested] ?? $requested;
        $model = AiModel::where('model_id', $resolved)->where('enabled', true)->first();
        if (!$model) {
            throw new AiQuotaException('模型不在可用目录中: ' . $requested, 400, 'model_not_allowed');
        }
        $wantKind = $endpoint === 'embeddings' ? 'embedding' : 'chat';
        if ($model->kind !== $wantKind) {
            throw new AiQuotaException('模型与接口类型不匹配: ' . $requested, 400, 'model_not_allowed');
        }
        if ($key && !empty($key->allowed_models)) {
            $allowed = $key->allowed_models;
            if (!in_array($requested, $allowed, true) && !in_array($resolved, $allowed, true)) {
                throw new AiQuotaException('该应用密钥无权使用此模型', 403, 'model_not_allowed_for_key');
            }
        }
        return $model;
    }

    public function listModels(): array
    {
        $models = AiModel::where('enabled', true)->orderBy('sort')->orderBy('model_id')->get();
        $data = $models->map(fn (AiModel $m) => [
            'id' => $m->model_id,
            'object' => 'model',
            'owned_by' => $m->provider,
            'name' => $m->name,
            'kind' => $m->kind,
            'context_length' => $m->context_length,
            'capabilities' => $m->capabilities ?? [],
        ])->all();
        $enabledIds = $models->pluck('model_id')->all();
        foreach ((array) config('ai.aliases', []) as $alias => $target) {
            if (in_array($target, $enabledIds, true)) {
                $data[] = [
                    'id' => $alias,
                    'object' => 'model',
                    'owned_by' => 'besthubs',
                    'name' => $alias,
                    'kind' => 'chat',
                    'context_length' => null,
                    'capabilities' => [],
                ];
            }
        }
        return ['object' => 'list', 'data' => $data];
    }

    /**
     * @throws AiQuotaException
     */
    public function handle(string $endpoint, array $payload, User $user, ?AiKey $key, array $extraHeaders = []): JsonResponse|StreamedResponse
    {
        $requested = (string) ($payload['model'] ?? '');
        if ($requested === '') {
            throw new AiQuotaException('缺少 model 参数', 400, 'model_required');
        }
        $model = $this->resolveModel($requested, $endpoint, $key);
        $payload['model'] = $model->model_id;

        $stream = !empty($payload['stream']) && $endpoint !== 'embeddings';
        if ($stream && $endpoint === 'chat') {
            $payload['stream_options'] = array_merge($payload['stream_options'] ?? [], ['include_usage' => true]);
        }

        $reserveCents = $this->entitlements->estimateReserveCents($model, $endpoint, $payload);
        $usage = $this->entitlements->reserve($user, $key, $model->model_id, $endpoint, $reserveCents);

        // 上游解析：模型所属渠道 / 默认渠道 / 环境变量密钥；无可用密钥 503
        $upstream = $this->upstreamCandidates($model);
        if ($upstream['keys'] === []) {
            $this->entitlements->release($usage, 'failed');
            throw new AiQuotaException('AI 服务尚未配置上游密钥', 503, 'ai_not_configured');
        }
        $url = rtrim($upstream['base_url'], '/') . '/' . self::ENDPOINT_PATHS[$endpoint];
        $headers = array_merge([
            'Content-Type' => 'application/json',
            'X-Title' => 'BestHubs',
        ], $extraHeaders);

        try {
            $response = $this->attemptUpstream($url, $payload, $upstream['keys'], $headers, $stream);
        } catch (\Throwable $e) {
            $this->entitlements->release($usage, 'failed');
            throw new AiQuotaException('AI 上游请求失败', 502, 'upstream_error');
        }

        if (!$response->successful()) {
            $this->entitlements->release($usage, 'failed');
            $body = $response->json();
            return response()->json(
                is_array($body) ? $body : ['error' => ['message' => 'AI 上游错误', 'code' => 'upstream_error']],
                $response->status()
            );
        }

        if ($stream) {
            return $this->streamResponse($response, $usage, $model);
        }

        $body = $response->json() ?? [];
        [$tokens, $costCents] = $this->parseUsage(is_array($body) ? $body : [], $model);
        $this->entitlements->settle($usage, $costCents, $tokens, $body['id'] ?? null);
        return response()->json($body, $response->status());
    }

    /**
     * 上游解析：模型所属渠道（启用且配有密钥）优先，否则默认渠道，
     * 均无可用密钥时回退环境变量密钥。返回 base_url 与按序尝试的密钥列表。
     * 密钥只在方法内使用，永不返回给调用方以外的任何接口。
     *
     * @return array{base_url: string, keys: string[]}
     */
    public function upstreamCandidates(?AiModel $model): array
    {
        $channel = null;
        if ($model && $model->channel_id) {
            $channel = AiChannel::where('id', $model->channel_id)->where('enabled', true)->first();
        }
        if (!$channel) {
            $channel = AiChannel::where('is_default', true)->where('enabled', true)
                ->orderBy('sort')->orderBy('id')->first();
        }
        if ($channel) {
            $keys = $channel->plainKeysInOrder();
            if ($keys !== []) {
                return ['base_url' => $channel->base_url, 'keys' => $keys];
            }
        }
        $envKey = config('ai.openrouter_api_key');
        return [
            'base_url' => (string) config('ai.openrouter_base_url'),
            'keys' => $envKey ? [$envKey] : [],
        ];
    }

    /**
     * 按序试密钥：401/403 视为本把密钥失效，换下一把继续；其他状态直接返回。
     * 传输异常直接抛出（与密钥无关，不逐把重试）。
     */
    private function attemptUpstream(string $url, array $payload, array $keys, array $headers, bool $stream): HttpResponse
    {
        $last = null;
        foreach ($keys as $key) {
            $pending = Http::timeout(300)
                ->withHeaders(array_merge($headers, ['Authorization' => 'Bearer ' . $key]));
            if ($stream) {
                $pending = $pending->withOptions(['stream' => true]);
            }
            $response = $pending->post($url, $payload);
            $last = $response;
            if ($response->status() !== 401 && $response->status() !== 403) {
                return $response;
            }
        }
        return $last;
    }

    /** 流式转发：上游已在 handle() 内按序试密钥并成功，此处只消费响应流并结算 */
    private function streamResponse(HttpResponse $response, $usage, AiModel $model): StreamedResponse|JsonResponse
    {
        $psrBody = $response->toPsrResponse()->getBody();
        $entitlements = $this->entitlements;
        return response()->stream(function () use ($psrBody, $usage, $model, $entitlements) {
            $buffer = '';
            try {
                while (!$psrBody->eof()) {
                    $chunk = $psrBody->read(8192);
                    if ($chunk === '') {
                        break;
                    }
                    echo $chunk;
                    if (function_exists('flush')) {
                        @flush();
                    }
                    $buffer .= $chunk;
                    if (strlen($buffer) > 524288) {
                        $buffer = substr($buffer, -524288);
                    }
                }
            } catch (\Throwable $e) {
                $entitlements->release($usage, 'failed');
                return;
            }
            [$tokens, $costCents, $requestId] = $this->parseStreamUsage($buffer, $model);
            $entitlements->settle($usage, $costCents, $tokens, $requestId);
        }, 200, [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    /** @return array{0: array, 1: int} [tokens, cost_cents] */
    public function parseUsage(array $body, AiModel $model): array
    {
        $usage = $body['usage'] ?? ($body['response']['usage'] ?? ($body['message']['usage'] ?? []));
        return $this->usageToCost(is_array($usage) ? $usage : [], $model);
    }

    /** @return array{0: array, 1: int, 2: ?string} */
    public function parseStreamUsage(string $buffer, AiModel $model): array
    {
        $merged = [];
        $requestId = null;
        foreach (preg_split('/\r?\n/', $buffer) ?: [] as $line) {
            $line = trim($line);
            if (!str_starts_with($line, 'data:')) {
                continue;
            }
            $json = trim(substr($line, 5));
            if ($json === '' || $json === '[DONE]') {
                continue;
            }
            $decoded = json_decode($json, true);
            if (!is_array($decoded)) {
                continue;
            }
            $requestId = $decoded['id'] ?? ($decoded['response']['id'] ?? $requestId);
            $usage = $decoded['usage'] ?? ($decoded['response']['usage'] ?? ($decoded['message']['usage'] ?? null));
            if (is_array($usage)) {
                foreach ($usage as $k => $v) {
                    if (is_numeric($v)) {
                        $merged[$k] = max((float) ($merged[$k] ?? 0), (float) $v);
                    } elseif (is_array($v)) {
                        $merged[$k] = $v;
                    }
                }
            }
        }
        [$tokens, $costCents] = $this->usageToCost($merged, $model);
        return [$tokens, $costCents, $requestId];
    }

    /** @return array{0: array, 1: int} */
    private function usageToCost(array $usage, AiModel $model): array
    {
        $tokens = [
            'prompt_tokens' => (int) ($usage['prompt_tokens'] ?? $usage['input_tokens'] ?? 0),
            'completion_tokens' => (int) ($usage['completion_tokens'] ?? $usage['output_tokens'] ?? 0),
            'reasoning_tokens' => (int) ($usage['completion_tokens_details']['reasoning_tokens']
                ?? $usage['output_tokens_details']['reasoning_tokens'] ?? 0),
            'cached_tokens' => (int) ($usage['prompt_tokens_details']['cached_tokens']
                ?? $usage['input_tokens_details']['cached_tokens']
                ?? $usage['cache_read_input_tokens'] ?? 0),
        ];
        if (isset($usage['cost']) && is_numeric($usage['cost'])) {
            // 上游已报成本：按实报结算，不再乘倍率
            $credits = (float) $usage['cost'];
        } else {
            // 按 token 单价自算：输入/输出单价各乘本模型倍率（默认 1.0）
            $credits = $tokens['prompt_tokens'] * (float) ($model->prompt_price ?? 0) * (float) ($model->prompt_multiplier ?? 1)
                + $tokens['completion_tokens'] * (float) ($model->completion_price ?? 0) * (float) ($model->completion_multiplier ?? 1);
        }
        $cents = (int) ceil($credits * (float) config('ai.cny_per_credit', 7.60) * 100);
        if ($cents <= 0 && ($tokens['prompt_tokens'] > 0 || $tokens['completion_tokens'] > 0)) {
            $cents = 1;
        }
        return [$tokens, max(0, $cents)];
    }
}
