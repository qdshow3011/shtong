<?php

namespace App\Services\Ai;

use App\Models\AiModel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * 从 OpenRouter /models 同步约 20 个对话模型（5 家各约 4 个）+ 若干 embeddings。
 * 同步失败抛异常且不触碰旧目录。
 */
class AiModelSyncService
{
    /** provider 前缀 => 每家保留数量 */
    private const CHAT_PROVIDERS = [
        'openai' => 4,
        'anthropic' => 4,
        'google' => 4,
        'x-ai' => 4,
        'meta-llama' => 4,
    ];

    /** 优先保留的模型（目录中存在时优先入选，其余按创建时间新到旧补足） */
    private const PREFERRED = [
        'openai/gpt-6.2-sol', 'openai/gpt-6.1-terra', 'openai/gpt-6-luna', 'openai/gpt-5',
        'anthropic/claude-sonnet-5.5', 'anthropic/claude-opus-5.5', 'anthropic/claude-haiku-5.5', 'anthropic/claude-fable-5.2',
        'google/gemini-4-neon', 'google/gemini-4-hydrogen', 'google/gemini-4-carbon', 'google/gemini-3.8-flash',
        'x-ai/grok-4.7', 'x-ai/grok-4.6', 'x-ai/grok-4.5', 'x-ai/grok-4.3',
        'meta-llama/llama-4-maverick', 'meta-llama/llama-4-scout', 'meta-llama/llama-3.3-70b-instruct', 'meta-llama/llama-3.1-70b-instruct',
    ];

    private const PREFERRED_EMBEDDINGS = [
        'openai/text-embedding-3-small', 'openai/text-embedding-3-large',
        'google/gemini-embedding-001', 'cohere/embed-multilingual-v3.0',
        'baai/bge-m3', 'qwen/qwen3-embedding-4b',
    ];

    public function sync(): array
    {
        $url = rtrim((string) config('ai.openrouter_base_url'), '/') . '/models';
        $headers = [];
        if (config('ai.openrouter_api_key')) {
            $headers['Authorization'] = 'Bearer ' . config('ai.openrouter_api_key');
        }
        try {
            $response = Http::timeout(60)->withHeaders($headers)->get($url);
        } catch (\Throwable $e) {
            throw new RuntimeException('OpenRouter 模型目录请求失败: ' . $e->getMessage());
        }
        if (!$response->successful()) {
            throw new RuntimeException('OpenRouter 模型目录请求失败，HTTP ' . $response->status());
        }
        $all = $response->json('data');
        if (!is_array($all) || $all === []) {
            throw new RuntimeException('OpenRouter 模型目录为空，未更新旧目录');
        }
        // Embeddings 是独立目录；取不到时保留对话目录同步，不清空旧 embeddings 之外的模型。
        try {
            $embeddingResponse = Http::timeout(60)->withHeaders($headers)
                ->get(rtrim((string) config('ai.openrouter_base_url'), '/') . '/embeddings/models');
            if ($embeddingResponse->successful() && is_array($embeddingResponse->json('data'))) {
                $all = array_merge($all, $embeddingResponse->json('data'));
            }
        } catch (\Throwable) {
        }

        $chat = [];
        $embedding = [];
        foreach ($all as $item) {
            if (!is_array($item) || empty($item['id'])) {
                continue;
            }
            $id = (string) $item['id'];
            if (str_contains($id, ':free') || str_contains($id, ':batch')) {
                continue;
            }
            $modality = (string) ($item['architecture']['modality'] ?? '');
            if (str_contains($modality, 'embedding') || str_contains($id, 'embed')) {
                $embedding[] = $item;
                continue;
            }
            if (!str_ends_with($modality, '->text') || str_contains($id, 'guard') || str_contains($id, 'image')) {
                continue;
            }
            $provider = strstr($id, '/', true) ?: '';
            if (isset(self::CHAT_PROVIDERS[$provider])) {
                $chat[$provider][] = $item;
            }
        }

        $selected = [];
        foreach (self::CHAT_PROVIDERS as $provider => $limit) {
            $items = $chat[$provider] ?? [];
            usort($items, function ($a, $b) {
                $pa = in_array($a['id'], self::PREFERRED, true) ? 0 : 1;
                $pb = in_array($b['id'], self::PREFERRED, true) ? 0 : 1;
                if ($pa !== $pb) {
                    return $pa <=> $pb;
                }
                return ((int) ($b['created'] ?? 0)) <=> ((int) ($a['created'] ?? 0));
            });
            foreach (array_slice($items, 0, $limit) as $item) {
                $selected[] = [$item, 'chat'];
            }
        }
        usort($embedding, function ($a, $b) {
            $pa = array_search($a['id'], self::PREFERRED_EMBEDDINGS, true);
            $pb = array_search($b['id'], self::PREFERRED_EMBEDDINGS, true);
            $pa = $pa === false ? PHP_INT_MAX : $pa;
            $pb = $pb === false ? PHP_INT_MAX : $pb;
            return $pa !== $pb ? $pa <=> $pb : ((int) ($b['created'] ?? 0)) <=> ((int) ($a['created'] ?? 0));
        });
        foreach (array_slice($embedding, 0, 6) as $item) {
            $selected[] = [$item, 'embedding'];
        }

        if ($selected === []) {
            throw new RuntimeException('未筛选到可用模型，未更新旧目录');
        }

        return DB::transaction(function () use ($selected) {
            $keepIds = [];
            $sort = 0;
            foreach ($selected as [$item, $kind]) {
                $id = (string) $item['id'];
                $keepIds[] = $id;
                $params = $item['supported_parameters'] ?? [];
                $inputModalities = $item['architecture']['input_modalities'] ?? [];
                AiModel::updateOrCreate(
                    ['model_id' => $id],
                    [
                        'name' => (string) ($item['name'] ?? $id),
                        'provider' => strstr($id, '/', true) ?: 'unknown',
                        'kind' => $kind,
                        'context_length' => $item['context_length'] ?? null,
                        'prompt_price' => isset($item['pricing']['prompt']) ? (string) $item['pricing']['prompt'] : null,
                        'completion_price' => isset($item['pricing']['completion']) ? (string) $item['pricing']['completion'] : null,
                        'capabilities' => [
                            'tools' => in_array('tools', $params, true),
                            'reasoning' => in_array('reasoning', $params, true) || in_array('include_reasoning', $params, true),
                            'image' => in_array('image', $inputModalities, true),
                            'streaming' => $kind === 'chat',
                        ],
                        'endpoints' => $kind === 'embedding'
                            ? ['embeddings']
                            : ['chat/completions', 'responses', 'messages'],
                        'enabled' => true,
                        'sort' => $sort++,
                    ]
                );
            }
            // 目录外旧模型停用（不删除，保留历史用量可追溯）
            AiModel::whereNotIn('model_id', $keepIds)->update(['enabled' => false]);
            return [
                'chat' => count(array_filter($selected, fn ($s) => $s[1] === 'chat')),
                'embedding' => count(array_filter($selected, fn ($s) => $s[1] === 'embedding')),
                'total' => count($selected),
            ];
        });
    }
}
