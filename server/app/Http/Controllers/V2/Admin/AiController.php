<?php

namespace App\Http\Controllers\V2\Admin;

use App\Http\Controllers\Controller;
use App\Models\AiModel;
use App\Models\AiUsage;
use App\Models\User;
use App\Services\Ai\AiEntitlementService;
use App\Services\Ai\AiModelSyncService;
use App\Services\Ai\AiSceneModelService;
use Carbon\Carbon;
use Illuminate\Http\Request;

class AiController extends Controller
{
    /** 可在后台保存的非密钥配置：admin_setting 键 => config/ai.php 键 */
    private const SETTING_KEYS = [
        'ai_openrouter_base_url' => 'openrouter_base_url',
        'ai_cny_per_credit' => 'cny_per_credit',
        'ai_monthly_cap_cents' => 'monthly_cap_cents',
        'ai_default_reserve_cents' => 'default_reserve_cents',
        'ai_default_max_output_tokens' => 'default_max_output_tokens',
        'ai_base_url' => 'base_url',
        'ai_aliases' => 'aliases',
        'ai_scene_models' => 'scene_models',
    ];

    private const ALIAS_KEYS = ['besthubs/fast', 'besthubs/balanced', 'besthubs/coding', 'besthubs/flagship'];

    public function __construct(
        private AiEntitlementService $entitlements,
        private AiModelSyncService $modelSync,
    ) {
    }

    /** AI上游渠道配置（只回状态，绝不回显密钥） */
    public function fetchConfig()
    {
        return $this->success($this->effectiveConfig());
    }

    /** 保存 AI 非密钥配置到 admin_setting；密钥仍只走环境变量，传入也会被忽略 */
    public function saveConfig(Request $request)
    {
        $validated = $request->validate([
            'openrouter_base_url' => 'sometimes|url|max:255',
            'cny_per_credit' => 'sometimes|numeric|min:0.01|max:100',
            'monthly_cap_cents' => 'sometimes|integer|min:0|max:100000000',
            'default_reserve_cents' => 'sometimes|integer|min:0|max:100000',
            'default_max_output_tokens' => 'sometimes|integer|min:1|max:200000',
            'base_url' => 'sometimes|url|max:255',
            'aliases' => 'sometimes|array',
            'aliases.*' => 'string|max:128',
            'scene_models' => 'sometimes|array',
            'scene_models.*' => 'array',
            'scene_models.*.*' => 'string|max:128',
        ]);
        $settings = [];
        foreach (self::SETTING_KEYS as $settingKey => $configKey) {
            if (!array_key_exists($configKey, $validated)) {
                continue;
            }
            $value = $validated[$configKey];
            if ($configKey === 'aliases') {
                $value = array_intersect_key($value, array_flip(self::ALIAS_KEYS));
                $settings[$settingKey] = json_encode($value);
                config()->set('ai.aliases', array_merge((array) config('ai.aliases', []), $value));
                continue;
            }
            if ($configKey === 'scene_models') {
                $value = array_intersect_key($value, array_flip(AiSceneModelService::SCENARIOS));
                $settings[$settingKey] = json_encode($value);
                config()->set('ai.scene_models', $value);
                continue;
            }
            $settings[$settingKey] = $value;
            config()->set('ai.' . $configKey, $value);
        }
        if ($settings) {
            try {
                admin_setting($settings);
            } catch (\Throwable) {
                // Redis 缓存不可用时直写设置表，保证配置落库（缓存恢复后自动刷新）
                foreach ($settings as $key => $value) {
                    \App\Models\Setting::createOrUpdate(strtolower($key), $value);
                }
            }
        }
        return $this->success($this->effectiveConfig());
    }

    private function effectiveConfig(): array
    {
        $config = [];
        foreach (self::SETTING_KEYS as $settingKey => $configKey) {
            $saved = null;
            try {
                $saved = admin_setting($settingKey);
            } catch (\Throwable) {
                $saved = null;
            }
            $config[$configKey] = $saved ?? config('ai.' . $configKey);
        }
        if (is_string($config['aliases'])) {
            $decoded = json_decode($config['aliases'], true);
            $config['aliases'] = is_array($decoded) ? $decoded : (array) config('ai.aliases', []);
        }
        if (is_string($config['scene_models'])) {
            $decoded = json_decode($config['scene_models'], true);
            $config['scene_models'] = is_array($decoded) ? $decoded : (array) config('ai.scene_models', []);
        }
        $config['cny_per_credit'] = (float) $config['cny_per_credit'];
        $config['monthly_cap_cents'] = (int) $config['monthly_cap_cents'];
        $config['default_reserve_cents'] = (int) $config['default_reserve_cents'];
        $config['default_max_output_tokens'] = (int) $config['default_max_output_tokens'];
        // 密钥只显示是否已配置，绝不回显
        $config['openrouter_key_configured'] = !empty(config('ai.openrouter_api_key'));
        return $config;
    }

    /** AI模型目录：按公司分类 */
    public function models()
    {
        $models = AiModel::orderBy('provider')->orderBy('sort')->orderBy('model_id')->get()
            ->map(fn (AiModel $m) => array_merge($m->toPublicArray(), [
                'enabled' => (bool) $m->enabled,
                'prompt_price' => $m->prompt_price,
                'completion_price' => $m->completion_price,
            ]));
        return $this->success([
            'models' => $models->values(),
            'by_provider' => $models->groupBy('provider')->map->values(),
        ]);
    }

    /** AI模型启用/停用 */
    public function toggleModel(Request $request)
    {
        $validated = $request->validate([
            'model_id' => 'required|string|max:191',
            'enabled' => 'required|boolean',
        ]);
        $model = AiModel::where('model_id', $validated['model_id'])->first();
        if (!$model) {
            return $this->fail([404, '模型不存在']);
        }
        $model->enabled = (bool) $validated['enabled'];
        $model->save();
        return $this->success(array_merge($model->toPublicArray(), ['enabled' => (bool) $model->enabled]));
    }

    /** AI用户额度概览 */
    public function userOverview(Request $request)
    {
        $validated = $request->validate(['user_id' => 'required|integer']);
        $user = User::find($validated['user_id']);
        if (!$user) {
            return $this->fail([404, '用户不存在']);
        }
        return $this->success([
            'user' => ['id' => $user->id, 'email' => $user->email],
            'overview' => $this->entitlements->overview($user),
        ]);
    }

    /** AI调用日志（分页，无提示词正文） */
    public function usageLogs(Request $request)
    {
        $validated = $request->validate([
            'page' => 'sometimes|integer|min:1',
            'per_page' => 'sometimes|integer|min:1|max:100',
            'user_id' => 'sometimes|integer',
            'model_id' => 'sometimes|string|max:191',
            'status' => 'sometimes|string|max:16',
        ]);
        $query = AiUsage::query()->orderByDesc('id');
        if (!empty($validated['user_id'])) {
            $query->where('user_id', $validated['user_id']);
        }
        if (!empty($validated['model_id'])) {
            $query->where('model_id', $validated['model_id']);
        }
        if (!empty($validated['status'])) {
            $query->where('status', $validated['status']);
        }
        $paginator = $query->paginate($validated['per_page'] ?? 20, ['*'], 'page', $validated['page'] ?? 1);
        return $this->success([
            'data' => collect($paginator->items())->map(fn (AiUsage $u) => array_merge($u->toPublicArray(), [
                'user_id' => $u->user_id,
                'reserved_cents' => $u->reserved_cents,
                'request_id' => $u->request_id,
            ]))->values(),
            'total' => $paginator->total(),
            'page' => $paginator->currentPage(),
            'per_page' => $paginator->perPage(),
            'last_page' => $paginator->lastPage(),
        ]);
    }

    public function syncModels()
    {
        try {
            $result = $this->modelSync->sync();
        } catch (\Throwable $e) {
            return $this->fail([502, $e->getMessage()]);
        }
        return $this->success($result);
    }

    /** 给用户增减 AI 额度（人民币分，正增负减） */
    public function adjustQuota(Request $request)
    {
        $validated = $request->validate([
            'user_id' => 'required|integer',
            'delta_cents' => 'required|integer',
        ]);
        $user = User::find($validated['user_id']);
        if (!$user) {
            return $this->fail([404, '用户不存在']);
        }
        $this->entitlements->adjust($user, (int) $validated['delta_cents'], $request->user()?->id);
        return $this->success($this->entitlements->overview($user));
    }

    public function usageSummary(Request $request)
    {
        $monthStart = Carbon::now()->startOfMonth();
        $base = AiUsage::where('status', 'settled')->where('created_at', '>=', $monthStart);
        if ($request->input('user_id')) {
            $base->where('user_id', (int) $request->input('user_id'));
        }
        $byModel = (clone $base)
            ->selectRaw('model_id, COUNT(*) as requests, SUM(cost_cents) as cost_cents, SUM(prompt_tokens) as prompt_tokens, SUM(completion_tokens) as completion_tokens')
            ->groupBy('model_id')->orderByDesc('cost_cents')->get();
        $byUser = (clone $base)
            ->selectRaw('user_id, COUNT(*) as requests, SUM(cost_cents) as cost_cents')
            ->groupBy('user_id')->orderByDesc('cost_cents')->limit(50)->get();
        return $this->success([
            'month' => $monthStart->format('Y-m'),
            'total_cost_cents' => (int) (clone $base)->sum('cost_cents'),
            'total_requests' => (clone $base)->count(),
            'by_model' => $byModel,
            'by_user' => $byUser,
        ]);
    }
}
