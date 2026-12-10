<?php
namespace App\Http\Controllers\V1\User;
use App\Http\Controllers\Controller;
use App\Models\BalanceLog;
use App\Models\Payment;
use App\Models\RechargeOrder;
use App\Models\User;
use App\Services\PaymentService;
use App\Utils\Helper;
use Illuminate\Http\Request;
class BalanceController extends Controller {
    public function info(Request $request) {
        $user = User::findOrFail($request->user()->id);
        $logs = BalanceLog::where('user_id', $user->id)->orderByDesc('id')->limit(50)->get()
            ->map(fn($l) => [
                'id' => $l->id, 'amount' => (int)$l->amount, 'balance_after' => (int)$l->balance_after,
                'type' => $l->type, 'trade_no' => $l->trade_no, 'remark' => $l->remark,
                'created_at' => $l->created_at ? (is_numeric($l->created_at) ? (int)$l->created_at : $l->created_at->timestamp) : null,
            ]);
        return $this->success(['balance' => (int)$user->balance, 'logs' => $logs]);
    }
    public function recharge(Request $request) {
        $request->validate([
            'amount' => 'required|integer|min:100|max:10000000',
            'method' => 'required|integer',
        ]);
        $payment = Payment::find($request->input('method'));
        if (!$payment || !$payment->enable) return $this->fail([400, __('Payment method is not available')]);
        $order = RechargeOrder::create([
            'user_id' => $request->user()->id,
            'trade_no' => Helper::generateOrderNo(),
            'amount' => (int)$request->input('amount'),
            'payment_id' => $payment->id,
            'status' => RechargeOrder::STATUS_PENDING,
        ]);
        $service = new PaymentService($payment->payment, $payment->id);
        $result = $service->pay([
            'trade_no' => $order->trade_no,
            'total_amount' => $order->amount,
            'user_id' => $order->user_id,
            'stripe_token' => null,
        ]);
        return response(['type' => $result['type'], 'data' => $result['data'], 'trade_no' => $order->trade_no]);
    }
    public function check(Request $request) {
        $order = RechargeOrder::where('trade_no', $request->input('trade_no'))
            ->where('user_id', $request->user()->id)->first();
        if (!$order) return $this->fail([400, __('Order does not exist')]);
        return $this->success($order->status);
    }
}
