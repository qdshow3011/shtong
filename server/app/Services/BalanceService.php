<?php
namespace App\Services;
use App\Models\RechargeOrder;
use Illuminate\Support\Facades\DB;
class BalanceService {
    /** 充值到账，幂等：重复回调不重复入账 */
    public static function creditRecharge(string $tradeNo, ?string $callbackNo = null): bool {
        return DB::transaction(function () use ($tradeNo, $callbackNo) {
            $order = RechargeOrder::where('trade_no', $tradeNo)->lockForUpdate()->first();
            if (!$order) return false;
            if ((int)$order->status === RechargeOrder::STATUS_PAID) return true;
            if ((int)$order->status !== RechargeOrder::STATUS_PENDING) return false;
            $order->status = RechargeOrder::STATUS_PAID;
            $order->paid_at = time();
            $order->callback_no = $callbackNo;
            if (!$order->save()) return false;
            $ok = app(UserService::class)->addBalance($order->user_id, (int)$order->amount, 'recharge', $order->trade_no, '余额充值');
            if (!$ok) throw new \RuntimeException('余额入账失败');
            return true;
        });
    }
}
