<?php

namespace App\Services\UpstreamSubscription;

use RuntimeException;

/**
 * Fetches an upstream subscription body with SSRF protections.
 *
 * Error messages are intentionally generic and never include the URL.
 */
class UpstreamSubscriptionFetcher
{
    public function fetch(string $url, ?string $userAgent = null): string
    {
        if (!function_exists('curl_init')) {
            throw new RuntimeException('Upstream subscription fetch is unavailable.');
        }

        $timeout = max(1, (int) $this->configValue('upstream_subscription.timeout', 10));
        $maxBytes = max(1024, (int) $this->configValue('upstream_subscription.max_bytes', 2 * 1024 * 1024));
        $maxRedirects = max(0, (int) $this->configValue('upstream_subscription.max_redirects', 5));
        $agent = $userAgent ?: (string) $this->configValue(
            'upstream_subscription.user_agent',
            'shtong-upstream-importer/1.0 clash.meta'
        );

        $currentUrl = $url;
        for ($redirect = 0; $redirect <= $maxRedirects; $redirect++) {
            [$host, $port, $ips] = $this->validateAndResolve($currentUrl);
            $body = '';
            $status = 0;
            $location = null;
            $tooLarge = false;

            $ch = curl_init($currentUrl);
            if ($ch === false) {
                throw new RuntimeException('Upstream subscription fetch failed.');
            }

            $options = [
                CURLOPT_RETURNTRANSFER => false,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_CONNECTTIMEOUT => $timeout,
                CURLOPT_TIMEOUT => $timeout,
                CURLOPT_USERAGENT => $agent,
                CURLOPT_HTTPHEADER => [
                    'Accept: text/yaml, text/plain, application/octet-stream;q=0.9, */*;q=0.5',
                ],
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_HEADERFUNCTION => function ($ch, string $header) use (&$status, &$location) {
                    $length = strlen($header);
                    if (preg_match('#^HTTP/\S+\s+(\d{3})#', trim($header), $m)) {
                        $status = (int) $m[1];
                    } elseif (stripos($header, 'Location:') === 0) {
                        $location = trim(substr($header, strlen('Location:')));
                    }
                    return $length;
                },
                CURLOPT_WRITEFUNCTION => function ($ch, string $chunk) use (&$body, $maxBytes, &$tooLarge) {
                    if (strlen($body) + strlen($chunk) > $maxBytes) {
                        $tooLarge = true;
                        return 0;
                    }
                    $body .= $chunk;
                    return strlen($chunk);
                },
            ];

            // Pin DNS to a validated address to reduce DNS-rebinding risk.
            if (!filter_var($host, FILTER_VALIDATE_IP)) {
                $options[CURLOPT_RESOLVE] = [$host . ':' . $port . ':' . $ips[0]];
            }

            curl_setopt_array($ch, $options);
            $ok = curl_exec($ch);
            $errno = curl_errno($ch);
            if ($status === 0) {
                $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            }
            curl_close($ch);

            if ($tooLarge) {
                throw new RuntimeException('Upstream subscription response is too large.');
            }

            if (in_array($status, [301, 302, 303, 307, 308], true) && $location) {
                if ($redirect >= $maxRedirects) {
                    throw new RuntimeException('Upstream subscription redirected too many times.');
                }
                $currentUrl = $this->resolveRedirect($currentUrl, $location);
                continue;
            }

            if ($ok === false || $errno !== 0 || $status < 200 || $status >= 300) {
                throw new RuntimeException('Upstream subscription fetch failed.');
            }

            if (trim($body) === '') {
                throw new RuntimeException('Upstream subscription response is empty.');
            }

            return $body;
        }

        throw new RuntimeException('Upstream subscription fetch failed.');
    }

    /**
     * Validate a URL and resolve its host. Public for tests and preview checks.
     *
     * @return array{0:string,1:int,2:array<int,string>}
     */
    public function validateAndResolve(string $url): array
    {
        $parts = parse_url($url);
        if (!is_array($parts)) {
            throw new RuntimeException('Invalid upstream subscription URL.');
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if (!in_array($scheme, ['http', 'https'], true)) {
            throw new RuntimeException('Invalid upstream subscription URL.');
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new RuntimeException('Invalid upstream subscription URL.');
        }

        $host = trim((string) ($parts['host'] ?? ''), "[] \t\n\r\0\x0B");
        if ($host === '') {
            throw new RuntimeException('Invalid upstream subscription URL.');
        }

        $port = (int) ($parts['port'] ?? ($scheme === 'https' ? 443 : 80));
        if ($port < 1 || $port > 65535) {
            throw new RuntimeException('Invalid upstream subscription URL.');
        }

        $ips = $this->resolveHost($host);
        if ($ips === []) {
            throw new RuntimeException('Upstream subscription host cannot be resolved.');
        }

        if (!(bool) $this->configValue('upstream_subscription.allow_private_hosts', false)) {
            foreach ($ips as $ip) {
                if (!$this->isPublicIp($ip)) {
                    throw new RuntimeException('Upstream subscription host is not allowed.');
                }
            }
        }

        return [$host, $port, $ips];
    }

    /** @return array<int,string> */
    private function resolveHost(string $host): array
    {
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return [$host];
        }

        $ips = [];
        $records = @dns_get_record($host, DNS_A + DNS_AAAA);
        if (is_array($records)) {
            foreach ($records as $record) {
                if (!empty($record['ip'])) {
                    $ips[] = $record['ip'];
                }
                if (!empty($record['ipv6'])) {
                    $ips[] = $record['ipv6'];
                }
            }
        }

        if ($ips === []) {
            $fallback = @gethostbynamel($host);
            if (is_array($fallback)) {
                $ips = $fallback;
            }
        }

        $ips = array_values(array_unique($ips));
        usort($ips, function ($a, $b) {
            $aV4 = filter_var($a, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) ? 0 : 1;
            $bV4 = filter_var($b, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) ? 0 : 1;
            return $aV4 <=> $bV4;
        });

        return $ips;
    }

    private function isPublicIp(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return filter_var(
                $ip,
                FILTER_VALIDATE_IP,
                FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
            ) !== false;
        }

        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            return false;
        }

        $packed = inet_pton(AF_INET6, $ip);
        if ($packed === false) {
            return false;
        }

        $first = ord($packed[0]);
        $second = ord($packed[1]);

        // Loopback, unspecified, link-local, unique-local, multicast, documentation.
        if ($ip === '::1' || $ip === '::') {
            return false;
        }
        if ($first === 0xfe && ($second & 0xc0) === 0x80) {
            return false; // fe80::/10
        }
        if (($first & 0xfe) === 0xfc) {
            return false; // fc00::/7
        }
        if ($first === 0xff) {
            return false; // multicast
        }
        if ($first === 0x20 && $second === 0x01 && ord($packed[2]) === 0x0d && ord($packed[3]) === 0xb8) {
            return false; // 2001:db8::/32
        }

        return filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_IPV6 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
        ) !== false;
    }

    private function resolveRedirect(string $baseUrl, string $location): string
    {
        if (preg_match('#^https?://#i', $location)) {
            return $location;
        }

        $parts = parse_url($baseUrl);
        if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            throw new RuntimeException('Upstream subscription fetch failed.');
        }

        $authority = $parts['host'];
        if (str_contains($authority, ':') && !str_starts_with($authority, '[')) {
            $authority = '[' . $authority . ']';
        }
        if (!empty($parts['port'])) {
            $authority .= ':' . $parts['port'];
        }

        if (str_starts_with($location, '//')) {
            return $parts['scheme'] . ':' . $location;
        }

        if (str_starts_with($location, '/')) {
            return $parts['scheme'] . '://' . $authority . $location;
        }

        if (str_starts_with($location, '?')) {
            return $parts['scheme'] . '://' . $authority . ($parts['path'] ?? '/') . $location;
        }

        $path = (string) ($parts['path'] ?? '/');
        $dir = rtrim(substr($path, 0, strrpos($path, '/') + 1), '/');
        return $parts['scheme'] . '://' . $authority . $dir . '/' . $location;
    }

    private function configValue(string $key, mixed $default): mixed
    {
        if (!function_exists('config')) {
            return $default;
        }

        try {
            return config($key, $default);
        } catch (\Throwable $e) {
            return $default;
        }
    }
}
