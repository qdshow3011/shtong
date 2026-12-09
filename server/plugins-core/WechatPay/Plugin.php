<?php

namespace Plugin\WechatPay;

use App\Contracts\PaymentInterface;
use App\Exceptions\ApiException;
use App\Models\Order;
use App\Services\Plugin\AbstractPlugin;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Plugin\WechatPay\library\WechatPayCrypto;

require_once __DIR__ . '/library/WechatPayCrypto.php';

class Plugin extends AbstractPlugin implements PaymentInterface
{
    private const REQUIRED_CONFIG = [
        'mch_id',
        'app_id',
        'api_v3_key',
        'merchant_cert_serial',
        'merchant_private_key',
        'wechatpay_public_key_id',
        'wechatpay_public_key',
    ];

    public function boot(): void
    {
        $this->filter('available_payment_methods', function ($methods) {
            if ($this->getConfig('enabled', true)) {
                $methods['WechatPay'] = [
                    'name' => $this->getConfig('display_name', '微信支付'),
                    'icon' => $this->getConfig('icon', '💚'),
                    'plugin_code' => $this->getPluginCode(),
                    'type' => 'plugin',
                ];
            }
            return $methods;
        });
    }

    public function form(): array
    {
        return [
            'mch_id' => [
                'label' => '微信支付商户号',
                'type' => 'string',
                'required' => true,
                'description' => '微信支付商户平台的商户号（mchid）',
            ],
            'app_id' => [
                'label' => '应用 AppID',
                'type' => 'string',
                'required' => true,
                'description' => '与商户号绑定的公众号/小程序/应用 AppID',
            ],
            'api_v3_key' => [
                'label' => 'APIv3 密钥',
                'type' => 'string',
                'required' => true,
                'description' => '32 位 APIv3 密钥，只填后台，不要外泄',
            ],
            'merchant_cert_serial' => [
                'label' => '商户证书序列号',
                'type' => 'string',
                'required' => true,
                'description' => '商户 API 证书序列号（serial_no）',
            ],
            'merchant_private_key' => [
                'label' => '商户 API 私钥',
                'type' => 'text',
                'required' => true,
                'description' => 'apiclient_key.pem 完整内容或私钥正文，只填后台，不要外泄',
            ],
            'wechatpay_public_key_id' => [
                'label' => '微信支付公钥 ID',
                'type' => 'string',
                'required' => true,
                'description' => '微信支付公钥模式的公钥 ID（PUB_KEY_ID_ 开头）；平台证书模式填证书序列号',
            ],
            'wechatpay_public_key' => [
                'label' => '微信支付公钥',
                'type' => 'text',
                'required' => true,
                'description' => '微信支付公钥 PEM 完整内容或公钥正文；平台证书模式可填平台证书 PEM',
            ],
            'product_name' => [
                'label' => '自定义商品名称',
                'type' => 'string',
                'description' => '将会体现在微信支付账单中',
            ],
        ];
    }

    public function pay($order): array
    {
        $config = $this->validatedConfig();
        $amount = (int) ($order['total_amount'] ?? 0);
        $outTradeNo = (string) ($order['trade_no'] ?? '');
        if ($amount <= 0 || $outTradeNo === '' || strlen($outTradeNo) > 32 || empty($order['notify_url'])) {
            throw new ApiException('微信支付订单参数无效');
        }

        $description = trim((string) ($config['product_name'] ?? ''));
        if ($description === '') {
            $description = admin_setting('app_name', 'BestHubs') . ' - 订阅';
        }
        $description = mb_strcut($description, 0, 127, 'UTF-8');

        $payload = [
            'appid' => $config['app_id'],
            'mchid' => $config['mch_id'],
            'description' => $description,
            'out_trade_no' => $outTradeNo,
            'notify_url' => $order['notify_url'],
            'amount' => [
                'total' => $amount,
                'currency' => 'CNY',
            ],
        ];
        $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $path = '/v3/pay/transactions/native';
        $authorization = WechatPayCrypto::buildAuthorization(
            $config['mch_id'],
            $config['merchant_cert_serial'],
            $config['merchant_private_key'],
            'POST',
            $path,
            $body
        );
        if ($authorization === null) {
            throw new ApiException('微信支付商户私钥无效');
        }

        try {
            $response = Http::timeout(15)
                ->acceptJson()
                ->withHeaders([
                    'Authorization' => $authorization,
                    'Content-Type' => 'application/json',
                    'User-Agent' => 'BestHubs WechatPay',
                ])
                ->withBody($body, 'application/json')
                ->post('https://api.mch.weixin.qq.com' . $path);
        } catch (\Throwable $e) {
            Log::warning('WechatPay native request failed', ['error' => $e->getMessage()]);
            throw new ApiException('微信支付下单失败，请稍后重试');
        }

        $result = $response->json();
        if (!$response->successful() || empty($result['code_url'])) {
            Log::warning('WechatPay native rejected', [
                'status' => $response->status(),
                'code' => $result['code'] ?? null,
            ]);
            throw new ApiException('微信支付下单失败：' . ($result['message'] ?? '请检查商户配置'));
        }

        return [
            'type' => 0,
            'data' => $result['code_url'],
        ];
    }

    public function notify($params, $context = null): array|bool
    {
        try {
            $config = $this->validatedConfig();
        } catch (\Throwable $e) {
            return false;
        }

        $rawBody = is_array($context) ? (string) ($context['raw_body'] ?? '') : '';
        $headers = is_array($context) && is_array($context['headers'] ?? null) ? $context['headers'] : [];
        $timestamp = (string) ($headers['wechatpay-timestamp'] ?? '');
        $nonce = (string) ($headers['wechatpay-nonce'] ?? '');
        $signature = (string) ($headers['wechatpay-signature'] ?? '');
        $serial = (string) ($headers['wechatpay-serial'] ?? '');

        if ($serial !== $config['wechatpay_public_key_id']) {
            return false;
        }
        if (!WechatPayCrypto::verifyCallbackSignature(
            $timestamp,
            $nonce,
            $rawBody,
            $signature,
            $config['wechatpay_public_key']
        )) {
            return false;
        }

        $payload = json_decode($rawBody, true);
        if (!is_array($payload)
            || ($payload['event_type'] ?? '') !== 'TRANSACTION.SUCCESS'
            || !is_array($payload['resource'] ?? null)) {
            return false;
        }

        $transaction = WechatPayCrypto::decryptResource($payload['resource'], $config['api_v3_key']);
        if ($transaction === null) {
            return false;
        }

        $expectedAmount = null;
        try {
            $order = Order::where('trade_no', $transaction['out_trade_no'] ?? '')->first();
            if (!$order) {
                return false;
            }
            $expectedAmount = (int) $order->total_amount + (int) ($order->handling_amount ?? 0);
        } catch (\Throwable $e) {
            Log::warning('WechatPay notify order lookup failed');
            return false;
        }

        if (!WechatPayCrypto::validateTransaction($transaction, $config, $expectedAmount)) {
            return false;
        }

        return [
            'trade_no' => $transaction['out_trade_no'],
            'callback_no' => $transaction['transaction_id'],
            'custom_result' => [
                'code' => 'SUCCESS',
                'message' => '成功',
            ],
        ];
    }

    private function validatedConfig(): array
    {
        $config = [];
        foreach (self::REQUIRED_CONFIG as $key) {
            $value = trim((string) $this->getConfig($key, ''));
            if ($value === '') {
                throw new ApiException('微信支付未配置完整');
            }
            $config[$key] = $value;
        }
        if (strlen($config['api_v3_key']) !== 32) {
            throw new ApiException('微信支付 APIv3 密钥须为 32 位');
        }
        $config['product_name'] = trim((string) $this->getConfig('product_name', ''));
        return $config;
    }
}
