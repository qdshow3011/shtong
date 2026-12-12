<?php

namespace App\Http\Middleware;

use App\Models\AdminAuditLog;
use Closure;

class RequestLog
{
    /**
     * Keys whose values must never be written to the audit log in plaintext.
     * Matched case-insensitively, recursively through nested arrays.
     * Covers credentials, key material and URLs that embed secrets
     * (e.g. upstream subscription links, 2FA backup keys).
     */
    private const SENSITIVE_KEYS = [
        'password', 'passwd', 'pwd', 'token', 'access_token', 'refresh_token',
        'auth_data', 'authorization', 'secret', 'app_secret', 'client_secret',
        'key', 'api_key', 'private_key', 'public_key', 'backup_keys',
        'backup_key', 'credential', 'credentials', 'url', 'subscribe_url',
        'subscription_url', 'sign', 'signature',
    ];

    /** Substrings that mark a key as sensitive wherever they appear. */
    private const SENSITIVE_SUBSTRINGS = [
        'password', 'passwd', 'secret', 'token', 'authorization',
        'credential', 'private_key', 'backup_key', 'api_key',
    ];

    /** Key suffixes that mark a key as sensitive (e.g. alipay_public_key). */
    private const SENSITIVE_SUFFIXES = ['_key', '_keys', '_url', '_secret', '_token'];

    public function handle($request, Closure $next)
    {
        if ($request->method() !== 'POST') {
            return $next($request);
        }

        $response = $next($request);

        try {
            $admin = $request->user();
            if (!$admin || !$admin->is_admin) {
                return $response;
            }

            $action = $this->resolveAction($request->path());
            $data = self::redact($request->all());

            AdminAuditLog::insert([
                'admin_id' => $admin->id,
                'action' => $action,
                'method' => $request->method(),
                // Path only: the query string can carry tokens/URLs.
                'uri' => '/' . ltrim($request->path(), '/'),
                'request_data' => json_encode($data, JSON_UNESCAPED_UNICODE),
                'ip' => $request->getClientIp(),
                'created_at' => time(),
                'updated_at' => time(),
            ]);
        } catch (\Throwable $e) {
            \Log::warning('Audit log write failed: ' . $e->getMessage());
        }

        return $response;
    }

    /**
     * Recursively replace sensitive values with '[redacted]', keeping the
     * key names and all non-sensitive fields for auditability.
     */
    public static function redact($data)
    {
        if (!is_array($data)) {
            return $data;
        }
        $out = [];
        foreach ($data as $key => $value) {
            if (is_string($key) && self::isSensitiveKey($key)) {
                $out[$key] = '[redacted]';
            } elseif (is_array($value)) {
                $out[$key] = self::redact($value);
            } else {
                $out[$key] = $value;
            }
        }
        return $out;
    }

    private static function isSensitiveKey(string $key): bool
    {
        $k = strtolower($key);
        if (in_array($k, self::SENSITIVE_KEYS, true)) {
            return true;
        }
        foreach (self::SENSITIVE_SUBSTRINGS as $needle) {
            if (str_contains($k, $needle)) {
                return true;
            }
        }
        foreach (self::SENSITIVE_SUFFIXES as $suffix) {
            if (str_ends_with($k, $suffix)) {
                return true;
            }
        }
        return false;
    }

    private function resolveAction(string $path): string
    {
        // api/v2/{secure_path}/user/update → user.update
        $path = preg_replace('#^api/v[12]/[^/]+/#', '', $path);
        // gift-card/create-template → gift_card.create_template
        $path = str_replace('-', '_', $path);
        // user/update → user.update, server/manage/sort → server_manage.sort
        $segments = explode('/', $path);
        $method = array_pop($segments);
        $resource = implode('_', $segments);

        return $resource . '.' . $method;
    }
}
