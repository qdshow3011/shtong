<?php
namespace App\Http\Controllers\V2\Admin;
use App\Http\Controllers\Controller;
use App\Models\BalanceLog;
use App\Models\RechargeOrder;
use App\Models\User;
use App\Services\UserService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
class BalanceController extends Controller {
    public function users(Request $request) {
        $q = trim((string)$request->input('keyword', ''));
        $users = User::query()
            ->when($q !== '', fn($w) => $w->where('email', 'like', "%$q%")->orWhere('id', $q))
            ->orderByDesc('balance')->limit(50)
            ->get(['id','email','balance','commission_balance','plan_id','expired_at']);
        return $this->success($users);
    }
    public function adjust(Request $request) {
        $request->validate([
            'user_id' => 'required|integer',
            'amount' => 'required|integer|not_in:0',
            'remark' => 'nullable|string|max:255',
        ]);
        $ok = DB::transaction(fn() => app(UserService::class)->addBalance(
            (int)$request->input('user_id'), (int)$request->input('amount'),
            'admin_adjust', null, $request->input('remark') ?: '管理员手动调整余额'));
        if (!$ok) return $this->fail([400, '调整失败：用户不存在或余额不足']);
        $user = User::find($request->input('user_id'));
        return $this->success(['user_id' => $user->id, 'balance' => (int)$user->balance]);
    }
    public function rechargeOrders(Request $request) {
        $rows = RechargeOrder::query()
            ->when($request->input('user_id'), fn($w) => $w->where('user_id', $request->input('user_id')))
            ->when($request->input('status') !== null && $request->input('status') !== '', fn($w) => $w->where('status', $request->input('status')))
            ->orderByDesc('id')->limit(100)->get();
        $emails = User::whereIn('id', $rows->pluck('user_id'))->pluck('email', 'id');
        return $this->success($rows->map(fn($r) => [
            'id' => $r->id, 'user_id' => $r->user_id, 'email' => $emails[$r->user_id] ?? null,
            'trade_no' => $r->trade_no, 'amount' => (int)$r->amount, 'payment_id' => $r->payment_id,
            'status' => (int)$r->status, 'paid_at' => $r->paid_at,
            'created_at' => is_numeric($r->created_at) ? (int)$r->created_at : optional($r->created_at)->timestamp,
        ]));
    }
    public function logs(Request $request) {
        $rows = BalanceLog::query()
            ->when($request->input('user_id'), fn($w) => $w->where('user_id', $request->input('user_id')))
            ->when($request->input('type'), fn($w) => $w->where('type', $request->input('type')))
            ->orderByDesc('id')->limit(100)->get();
        $emails = User::whereIn('id', $rows->pluck('user_id'))->pluck('email', 'id');
        return $this->success($rows->map(fn($l) => [
            'id' => $l->id, 'user_id' => $l->user_id, 'email' => $emails[$l->user_id] ?? null,
            'amount' => (int)$l->amount, 'balance_after' => (int)$l->balance_after, 'type' => $l->type,
            'trade_no' => $l->trade_no, 'remark' => $l->remark,
            'created_at' => is_numeric($l->created_at) ? (int)$l->created_at : optional($l->created_at)->timestamp,
        ]));
    }
}
