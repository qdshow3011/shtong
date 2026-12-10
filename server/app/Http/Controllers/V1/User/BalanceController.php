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

    // 扫码类支付（type=0，如支付宝当面付）附带二维码 SVG（base64），网页端直接展示；
    // data 保持原二维码链接不变，客户端不受影响。
    private function payResponse(array $result, string $tradeNo) {
        $payload = ['type' => $result['type'], 'data' => $result['data'], 'trade_no' => $tradeNo];
        if ((int)$result['type'] === 0 && is_string($result['data']) && $result['data'] !== '') {
            try {
                $renderer = new \BaconQrCode\Renderer\ImageRenderer(
                    new \BaconQrCode\Renderer\RendererStyle\RendererStyle(440),
                    new \BaconQrCode\Renderer\Image\SvgImageBackEnd()
                );
                $svg = (new \BaconQrCode\Writer($renderer))->writeString($result['data']);
                $payload['qr_svg'] = base64_encode($svg);
            } catch (\Throwable $e) {
                // 二维码生成失败不阻断支付，网页端回退展示链接文本
            }
        }
        return response($payload);
    }
    public function info(Request $request) {
        $user = User::findOrFail($request->user()->id);
        $page = max(1, (int)$request->input('page', 1));
        $perPage = min(50, max(1, (int)$request->input('per_page', 50)));
        $query = BalanceLog::where('user_id', $user->id);
        $total = (clone $query)->count();
        $logs = $query->orderByDesc('id')->forPage($page, $perPage)->get()
            ->map(fn($l) => [
                'id' => $l->id, 'amount' => (int)$l->amount, 'balance_after' => (int)$l->balance_after,
                'type' => $l->type, 'trade_no' => $l->trade_no, 'remark' => $l->remark,
                'created_at' => $l->created_at ? (is_numeric($l->created_at) ? (int)$l->created_at : $l->created_at->timestamp) : null,
            ]);
        $stats = [
            'total_recharge' => (int)BalanceLog::where('user_id', $user->id)->where('type', 'recharge')->where('amount', '>', 0)->sum('amount'),
            'total_spend' => (int)abs(BalanceLog::where('user_id', $user->id)->where('amount', '<', 0)->sum('amount')),
        ];
        return $this->success(['balance' => (int)$user->balance, 'logs' => $logs, 'logs_total' => $total,
            'page' => $page, 'per_page' => $perPage, 'stats' => $stats]);
    }
    public function rechargeOrders(Request $request) {
        $page = max(1, (int)$request->input('page', 1));
        $perPage = min(50, max(1, (int)$request->input('per_page', 10)));
        $query = RechargeOrder::where('user_id', $request->user()->id);
        $total = (clone $query)->count();
        $payments = Payment::pluck('name', 'id');
        $orders = $query->orderByDesc('id')->forPage($page, $perPage)->get()->map(fn($o) => [
            'trade_no' => $o->trade_no, 'amount' => (int)$o->amount, 'status' => (int)$o->status,
            'payment_id' => $o->payment_id, 'payment_name' => $payments[$o->payment_id] ?? null,
            'paid_at' => $o->paid_at ? (int)$o->paid_at : null,
            'created_at' => $o->created_at ? (is_numeric($o->created_at) ? (int)$o->created_at : $o->created_at->timestamp) : null,
        ]);
        return $this->success(['orders' => $orders, 'total' => $total, 'page' => $page, 'per_page' => $perPage]);
    }
    public function continueRecharge(Request $request) {
        $order = RechargeOrder::where('trade_no', $request->input('trade_no'))
            ->where('user_id', $request->user()->id)->first();
        if (!$order) return $this->fail([400, __('Order does not exist')]);
        if ((int)$order->status !== RechargeOrder::STATUS_PENDING) return $this->fail([400, '该充值单已处理，不能继续支付']);
        $method = (int)$request->input('method', $order->payment_id);
        $payment = Payment::find($method);
        if (!$payment || !$payment->enable) return $this->fail([400, __('Payment method is not available')]);
        if ($order->payment_id !== $payment->id) { $order->payment_id = $payment->id; $order->save(); }
        $service = new PaymentService($payment->payment, $payment->id);
        $result = $service->pay(['trade_no' => $order->trade_no, 'total_amount' => $order->amount,
            'user_id' => $order->user_id, 'stripe_token' => null]);
        return $this->payResponse($result, $order->trade_no);
    }
    public function cancelRecharge(Request $request) {
        $order = RechargeOrder::where('trade_no', $request->input('trade_no'))
            ->where('user_id', $request->user()->id)->first();
        if (!$order) return $this->fail([400, __('Order does not exist')]);
        if ((int)$order->status !== RechargeOrder::STATUS_PENDING) return $this->fail([400, '该充值单已处理，不能取消']);
        $order->status = RechargeOrder::STATUS_CANCELLED;
        $order->save();
        return $this->success(true);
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
        return $this->payResponse($result, $order->trade_no);
    }
    public function check(Request $request) {
        $order = RechargeOrder::where('trade_no', $request->input('trade_no'))
            ->where('user_id', $request->user()->id)->first();
        if (!$order) return $this->fail([400, __('Order does not exist')]);
        return $this->success($order->status);
    }
}
