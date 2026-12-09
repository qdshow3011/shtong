<?php

namespace Plugin\WechatPay\library;

class WechatPayCrypto
{
    public static function normalizePrivateKey(string $key): string
    {
        $key = trim($key);
        if (str_contains($key, '-----BEGIN')) {
            return $key;
        }
        $body = preg_replace('/\s+/', '', $key);
        return "-----BEGIN PRIVATE KEY-----\n" . chunk_split($body, 64, "\n") . "-----END PRIVATE KEY-----";
    }

    public static function normalizePublicKey(string $key): string
    {
        $key = trim($key);
        if (str_contains($key, '-----BEGIN')) {
            return $key;
        }
        $body = preg_replace('/\s+/', '', $key);
        return "-----BEGIN PUBLIC KEY-----\n" . chunk_split($body, 64, "\n") . "-----END PUBLIC KEY-----";
    }

    public static function buildRequestMessage(string $method, string $urlPath, int $timestamp, string $nonce, string $body): string
    {
        return strtoupper($method) . "\n" . $urlPath . "\n" . $timestamp . "\n" . $nonce . "\n" . $body . "\n";
    }

    public static function sign(string $message, string $privateKey): ?string
    {
        $key = openssl_pkey_get_private(self::normalizePrivateKey($privateKey));
        if ($key === false) {
            return null;
        }
        $signature = '';
        $ok = openssl_sign($message, $signature, $key, OPENSSL_ALGO_SHA256);
        return $ok ? base64_encode($signature) : null;
    }

    public static function buildAuthorization(
        string $mchId,
        string $serialNo,
        string $privateKey,
        string $method,
        string $urlPath,
        string $body,
        ?int $timestamp = null,
        ?string $nonce = null
    ): ?string {
        $timestamp = $timestamp ?? time();
        $nonce = $nonce ?? bin2hex(random_bytes(16));
        $signature = self::sign(
            self::buildRequestMessage($method, $urlPath, $timestamp, $nonce, $body),
            $privateKey
        );
        if ($signature === null) {
            return null;
        }
        return sprintf(
            'WECHATPAY2-SHA256-RSA2048 mchid="%s",nonce_str="%s",timestamp="%d",serial_no="%s",signature="%s"',
            $mchId,
            $nonce,
            $timestamp,
            $serialNo,
            $signature
        );
    }

    public static function verifyCallbackSignature(
        string $timestamp,
        string $nonce,
        string $rawBody,
        string $signature,
        string $publicKey,
        ?int $now = null,
        int $toleranceSeconds = 300
    ): bool {
        if (!ctype_digit($timestamp) || $nonce === '' || $rawBody === '' || $signature === '') {
            return false;
        }
        $now = $now ?? time();
        if (abs($now - (int) $timestamp) > $toleranceSeconds) {
            return false;
        }
        $decoded = base64_decode($signature, true);
        if ($decoded === false) {
            return false;
        }
        $key = openssl_pkey_get_public(self::normalizePublicKey($publicKey));
        if ($key === false) {
            return false;
        }
        $message = $timestamp . "\n" . $nonce . "\n" . $rawBody . "\n";
        return openssl_verify($message, $decoded, $key, OPENSSL_ALGO_SHA256) === 1;
    }

    public static function decryptResource(array $resource, string $apiV3Key): ?array
    {
        if (($resource['algorithm'] ?? '') !== 'AEAD_AES_256_GCM') {
            return null;
        }
        $ciphertext = base64_decode((string) ($resource['ciphertext'] ?? ''), true);
        $nonce = (string) ($resource['nonce'] ?? '');
        $associatedData = (string) ($resource['associated_data'] ?? '');
        if ($ciphertext === false || strlen($ciphertext) <= 16 || $nonce === '' || strlen($apiV3Key) !== 32) {
            return null;
        }
        $tag = substr($ciphertext, -16);
        $data = substr($ciphertext, 0, -16);
        $plain = openssl_decrypt($data, 'aes-256-gcm', $apiV3Key, OPENSSL_RAW_DATA, $nonce, $tag, $associatedData);
        if ($plain === false) {
            return null;
        }
        $decoded = json_decode($plain, true);
        return is_array($decoded) ? $decoded : null;
    }

    public static function validateTransaction(array $transaction, array $config, ?int $expectedAmount): bool
    {
        if (($transaction['trade_state'] ?? '') !== 'SUCCESS') {
            return false;
        }
        if (($transaction['appid'] ?? '') !== ($config['app_id'] ?? null)) {
            return false;
        }
        if (($transaction['mchid'] ?? '') !== ($config['mch_id'] ?? null)) {
            return false;
        }
        if (empty($transaction['out_trade_no']) || empty($transaction['transaction_id'])) {
            return false;
        }
        $amount = $transaction['amount']['total'] ?? null;
        if (!is_int($amount) || $amount <= 0) {
            return false;
        }
        if ($expectedAmount !== null && $amount !== $expectedAmount) {
            return false;
        }
        $currency = $transaction['amount']['currency'] ?? 'CNY';
        return $currency === 'CNY';
    }
}
