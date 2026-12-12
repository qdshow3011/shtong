<?php
namespace App\Services;
use App\Models\Payment;
use App\Models\RechargeOrder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
class BalanceService {
    /** 充值到账，幂等：重复回调不重复入账。四处同事务写入：充值单状态/支付时间、用户余额、余额流水。 */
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
            Log::info('recharge credited', ['trade_no' => $tradeNo, 'amount' => (int)$order->amount]);
            return true;
        });
    }
    /**
     * 主动向易支付网关查单补记：异步通知丢失时，用户打开充值页/轮询即查单，
     * 网关确认已支付且金额一致才写库入账（幂等）。
     */
    public static function syncFromGateway(RechargeOrder $order): bool {
        if ((int)$order->status !== RechargeOrder::STATUS_PENDING) return (int)$order->status === RechargeOrder::STATUS_PAID;
        $payment = Payment::find($order->payment_id);
        if (!$payment || strcasecmp((string)$payment->payment, 'EPay') !== 0) return false;
        $cfg = is_string($payment->config) ? json_decode($payment->config, true) : $payment->config;
        if (!is_array($cfg) || empty($cfg['url']) || empty($cfg['pid']) || empty($cfg['key'])) return false;
        try {
            $resp = Http::timeout(8)->get(rtrim($cfg['url'], '/') . '/api.php', [
                'act' => 'order', 'pid' => $cfg['pid'], 'key' => $cfg['key'],
                'out_trade_no' => $order->trade_no,
            ]);
            $data = $resp->json();
            if (!is_array($data) || (int)($data['code'] ?? 0) !== 1) return false;
            if ((int)($data['status'] ?? 0) !== 1) return false;
            $paidCents = (int)round(((float)($data['money'] ?? 0)) * 100);
            if ($paidCents !== (int)$order->amount) {
                Log::warning('recharge sync amount mismatch', ['trade_no' => $order->trade_no, 'expected' => (int)$order->amount, 'gateway' => $paidCents]);
                return false;
            }
            return self::creditRecharge($order->trade_no, $data['trade_no'] ?? null);
        } catch (\Throwable $e) {
            Log::warning('recharge sync query failed', ['trade_no' => $order->trade_no, 'error' => $e->getMessage()]);
            return false;
        }
    }
    /** 同步用户最近待支付充值单（打开充值页/轮询时调用） */
    public static function syncPendingForUser(int $userId, int $limit = 5): void {
        RechargeOrder::where('user_id', $userId)->where('status', RechargeOrder::STATUS_PENDING)
            ->orderByDesc('id')->limit($limit)->get()
            ->each(fn($o) => self::syncFromGateway($o));
    }
}
