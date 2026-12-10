<?php

namespace App\Http\Controllers\V1\User;

use App\Http\Controllers\Controller;
use App\Models\AiKey;
use App\Models\AiModel;
use App\Models\AiUsage;
use App\Models\User;
use App\Services\Ai\AiEntitlementService;
use App\Services\Ai\AiGatewayService;
use App\Services\Ai\AiQuotaException;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class AiController extends Controller
{
    public function __construct(
        private AiEntitlementService $entitlements,
        private AiGatewayService $gateway,
    ) {
    }

    public function overview(Request $request)
    {
        $user = User::find($request->user()->id);
        $models = AiModel::where('enabled', true)->orderBy('sort')->orderBy('model_id')->get()
            ->map(fn (AiModel $m) => $m->toPublicArray())->all();
        $keys = AiKey::where('user_id', $user->id)->orderByDesc('id')->get()
            ->map(function (AiKey $k) {
                $this->entitlements->rollKeyPeriod($k);
                return $k->toPublicArray();
            })->all();
        $monthStart = Carbon::now()->startOfMonth();
        $settled = AiUsage::where('v2_ai_usage.user_id', $user->id)
            ->where('v2_ai_usage.status', 'settled')->where('v2_ai_usage.created_at', '>=', $monthStart);
        $monthCost = (int) (clone $settled)->sum('cost_cents');
        $monthRequests = (clone $settled)->count();
        $byModel = (clone $settled)->selectRaw('model_id as model, SUM(cost_cents) as cost_cny_cents, COUNT(*) as request_count')
            ->groupBy('model_id')->orderByDesc('cost_cny_cents')->get()
            ->map(fn ($row) => ['model' => $row->model, 'cost_cny_cents' => (int) $row->cost_cny_cents, 'request_count' => (int) $row->request_count])->all();
        $byKey = (clone $settled)->leftJoin('v2_ai_key', 'v2_ai_key.id', '=', 'v2_ai_usage.ai_key_id')
            ->selectRaw("COALESCE(v2_ai_key.name, '内置聊天') as key_name, SUM(v2_ai_usage.cost_cents) as cost_cny_cents, COUNT(*) as request_count")
            ->groupBy('key_name')->orderByDesc('cost_cny_cents')->get()
            ->map(fn ($row) => ['key_name' => $row->key_name, 'cost_cny_cents' => (int) $row->cost_cny_cents, 'request_count' => (int) $row->request_count])->all();
        $usageSummary = [
            'month_cost_cents' => $monthCost,
            'month_cost_cny_cents' => $monthCost,
            'month_requests' => $monthRequests,
            'request_count' => $monthRequests,
            'month_prompt_tokens' => (int) (clone $settled)->sum('prompt_tokens'),
            'month_completion_tokens' => (int) (clone $settled)->sum('completion_tokens'),
            'by_model' => $byModel,
            'by_key' => $byKey,
        ];
        $entitlement = $this->entitlements->overview($user);
        return $this->success([
            'entitlement' => $entitlement['active'] ? $entitlement : null,
            'models' => $models,
            'keys' => $keys,
            'usage_summary' => $usageSummary,
            'ai_base_url' => config('ai.base_url'),
        ]);
    }

    public function createKey(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:64',
            'sub_quota_cents' => 'nullable|integer|min:0',
            'monthly_subquota_cny_cents' => 'nullable|integer|min:0',
            'allowed_models' => 'nullable|array',
            'allowed_models.*' => 'string|max:128',
            'expires_at' => 'nullable|integer',
        ]);
        $user = User::find($request->user()->id);
        $overview = $this->entitlements->overview($user);
        if (!$overview['active']) {
            return $this->fail([402, '尚未开通 AI 大模型权益']);
        }
        if ($overview['key_limit'] !== null
            && AiKey::where('user_id', $user->id)->count() >= $overview['key_limit']) {
            return $this->fail([400, '应用密钥数量已达套餐上限']);
        }
        $plain = 'bh-sk-' . Str::random(48);
        $key = AiKey::create([
            'user_id' => $user->id,
            'name' => $validated['name'],
            'key_hash' => AiKey::hashKey($plain),
            'key_prefix' => substr($plain, 0, 12),
            'sub_quota_cents' => $validated['sub_quota_cents'] ?? $validated['monthly_subquota_cny_cents'] ?? null,
            'allowed_models' => $validated['allowed_models'] ?? null,
            'enabled' => true,
            'expires_at' => $validated['expires_at'] ?? null,
            'used_period' => date('Y-m'),
        ]);
        // 明文密钥只显示一次
        return $this->success(array_merge($key->toPublicArray(), ['api_key' => $plain, 'secret' => $plain, 'key' => $key->toPublicArray()]));
    }

    public function disableKey(Request $request, int $id)
    {
        return $this->setKeyEnabled($request, $id, false);
    }

    public function enableKey(Request $request, int $id)
    {
        return $this->setKeyEnabled($request, $id, true);
    }

    public function deleteKey(Request $request, int $id)
    {
        $key = AiKey::where('user_id', $request->user()->id)->find($id);
        if (!$key) {
            return $this->fail([404, '密钥不存在']);
        }
        $key->delete();
        return $this->success(true);
    }

    private function setKeyEnabled(Request $request, int $id, bool $enabled)
    {
        $key = AiKey::where('user_id', $request->user()->id)->find($id);
        if (!$key) {
            return $this->fail([404, '密钥不存在']);
        }
        $key->enabled = $enabled;
        $key->save();
        return $this->success($key->toPublicArray());
    }

    public function usage(Request $request)
    {
        $perPage = min(100, max(1, (int) $request->input('per_page', 20)));
        $page = AiUsage::where('user_id', $request->user()->id)
            ->orderByDesc('id')->paginate($perPage);
        return $this->success([
            'data' => collect($page->items())->map(fn (AiUsage $u) => $u->toPublicArray())->all(),
            'total' => $page->total(),
            'current_page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
        ]);
    }

    /** 内置聊天：登录态调用，复用网关预留/结算，与其他 App 共用额度池 */
    public function chat(Request $request)
    {
        $user = User::find($request->user()->id);
        $payload = $request->only(['model', 'messages', 'stream', 'temperature', 'max_tokens', 'tools', 'tool_choice', 'reasoning']);
        try {
            return $this->gateway->handle('chat', $payload, $user, null);
        } catch (AiQuotaException $e) {
            return response()->json(['error' => ['message' => $e->getMessage(), 'code' => $e->errorCode]], $e->status);
        }
    }
}
