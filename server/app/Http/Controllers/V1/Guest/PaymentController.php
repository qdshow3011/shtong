<?php

namespace App\Http\Controllers\V1\Guest;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\OrderService;
use App\Services\PaymentService;
use App\Services\BalanceService;
use App\Models\RechargeOrder;
use Illuminate\Support\Facades\Schema;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use App\Services\Plugin\HookManager;

class PaymentController extends Controller
{
    public function notify($method, $uuid, Request $request)
    {
        HookManager::call('payment.notify.before', [$method, $uuid, $request]);
        try {
            $paymentService = new PaymentService($method, null, $uuid);
            $verify = $paymentService->notify($request->input(), [
                'raw_body' => $request->getContent(),
                'headers' => [
                    'wechatpay-timestamp' => $request->header('Wechatpay-Timestamp'),
                    'wechatpay-nonce' => $request->header('Wechatpay-Nonce'),
                    'wechatpay-signature' => $request->header('Wechatpay-Signature'),
                    'wechatpay-serial' => $request->header('Wechatpay-Serial'),
                ],
            ]);
            if (!$verify) {
                Log::warning('payment notify verify failed', ['method' => $method,
                    'out_trade_no' => $request->input('out_trade_no'), 'trade_no' => $request->input('trade_no')]);
                HookManager::call('payment.notify.failed', [$method, $uuid, $request]);
                return $this->fail([422, 'verify error']);
            }
            HookManager::call('payment.notify.verified', $verify);
            if (!$this->handle($verify['trade_no'], $verify['callback_no'])) {
                Log::warning('payment notify handle failed', ['method' => $method, 'trade_no' => $verify['trade_no']]);
                return $this->fail([400, 'handle error']);
            }
            return (isset($verify['custom_result']) ? $verify['custom_result'] : 'success');
        } catch (\Exception $e) {
            Log::error($e);
            return $this->fail([500, 'fail']);
        }
    }

    private function handle($tradeNo, $callbackNo)
    {
        if (Schema::hasTable('v2_recharge_order')
            && RechargeOrder::where('trade_no', $tradeNo)->exists()) {
            return BalanceService::creditRecharge($tradeNo, $callbackNo);
        }
        $order = Order::where('trade_no', $tradeNo)->first();
        if (!$order) {
            return $this->fail([400202, 'order is not found']);
        }
        if ($order->status !== Order::STATUS_PENDING)
            return true;
        $orderService = new OrderService($order);
        if (!$orderService->paid($callbackNo)) {
            return false;
        }

        HookManager::call('payment.notify.success', $order);
        return true;
    }
}
