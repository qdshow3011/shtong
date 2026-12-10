<?php

namespace App\Http\Controllers\V2\Admin;

use App\Http\Controllers\Controller;
use App\Models\AiUsage;
use App\Models\User;
use App\Services\Ai\AiEntitlementService;
use App\Services\Ai\AiModelSyncService;
use Carbon\Carbon;
use Illuminate\Http\Request;

class AiController extends Controller
{
    public function __construct(
        private AiEntitlementService $entitlements,
        private AiModelSyncService $modelSync,
    ) {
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
