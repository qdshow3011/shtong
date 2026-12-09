<?php

namespace App\Services\UpstreamSubscription;

use App\Models\Server;
use RuntimeException;
use Symfony\Component\Yaml\Yaml;

/**
 * Parses upstream subscription bodies into normalized panel node arrays.
 *
 * Normalized node shape:
 * name/type/host/port/server_port/protocol_settings/credential/fingerprint
 *
 * Credentials stay in memory here and are encrypted by the importer before
 * storage. Preview responses must use sanitize() output only.
 */
class UpstreamNodeParser
{
    /** @return array{nodes: array<int,array>, skipped: array<int,array>} */
    public function parse(string $body): array
    {
        $body = trim($body);
        if ($body === '') {
            throw new RuntimeException('Upstream subscription response is empty.');
        }

        $rawNodes = $this->extractRawNodes($body);
        $maxNodes = max(1, (int) $this->configValue('upstream_subscription.max_nodes', 500));

        $nodes = [];
        $skipped = [];
        $seen = [];

        foreach ($rawNodes as $index => $raw) {
            if (count($nodes) >= $maxNodes) {
                $skipped[] = $this->skip($index, $raw, 'node limit exceeded');
                continue;
            }

            try {
                $node = is_array($raw)
                    ? $this->normalizeArrayNode($raw)
                    : $this->normalizeUriNode((string) $raw);
            } catch (\Throwable $e) {
                $skipped[] = $this->skip($index, $raw, $this->safeReason($e->getMessage()));
                continue;
            }

            if (isset($seen[$node['fingerprint']])) {
                $skipped[] = [
                    'index' => $index,
                    'name' => $node['name'],
                    'type' => $node['type'],
                    'reason' => 'duplicate node in subscription',
                ];
                continue;
            }

            $seen[$node['fingerprint']] = true;
            $nodes[] = $node;
        }

        return ['nodes' => $nodes, 'skipped' => $skipped];
    }

    public static function sanitize(array $node, string $action, ?int $existingId = null): array
    {
        return [
            'name' => $node['name'],
            'type' => $node['type'],
            'host' => $node['host'],
            'port' => (int) $node['port'],
            'action' => $action,
            'existing_id' => $existingId,
            'fingerprint' => substr((string) $node['fingerprint'], 0, 12),
        ];
    }

    /** @return array<int,mixed> */
    private function extractRawNodes(string $body): array
    {
        if (str_contains($body, 'proxies:')) {
            try {
                $parsed = Yaml::parse($body);
            } catch (\Throwable $e) {
                throw new RuntimeException('Upstream subscription YAML cannot be parsed.');
            }

            if (is_array($parsed) && isset($parsed['proxies']) && is_array($parsed['proxies'])) {
                return array_values($parsed['proxies']);
            }
        }

        $lines = $this->uriLines($body);
        if ($lines !== []) {
            return $lines;
        }

        $decoded = $this->decodeBase64($body);
        if ($decoded !== null) {
            if (str_contains($decoded, 'proxies:')) {
                return $this->extractRawNodes($decoded);
            }
            $lines = $this->uriLines($decoded);
            if ($lines !== []) {
                return $lines;
            }
        }

        throw new RuntimeException('Upstream subscription format is not supported.');
    }

    /** @return array<int,string> */
    private function uriLines(string $body): array
    {
        $lines = preg_split('/\R/', trim($body)) ?: [];
        $result = [];
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line !== '' && preg_match('#^[a-z][a-z0-9+.-]*://#i', $line)) {
                $result[] = $line;
            }
        }
        return $result;
    }

    private function decodeBase64(string $body): ?string
    {
        $compact = preg_replace('/\s+/', '', trim($body));
        if ($compact === '' || !preg_match('#^[A-Za-z0-9+/=_-]+$#', $compact)) {
            return null;
        }

        $normalized = strtr($compact, '-_', '+/');
        $remainder = strlen($normalized) % 4;
        if ($remainder) {
            $normalized .= str_repeat('=', 4 - $remainder);
        }

        $decoded = base64_decode($normalized, true);
        return $decoded === false ? null : $decoded;
    }

    private function normalizeArrayNode(array $raw): array
    {
        $type = $this->normalizeType((string) ($raw['type'] ?? ''));
        $name = trim((string) ($raw['name'] ?? ''));
        $host = trim((string) ($raw['server'] ?? $raw['host'] ?? ''));
        $port = $raw['port'] ?? null;

        if ($name === '') {
            $name = $type . '-' . $host . '-' . $port;
        }

        $credential = [
            'password' => $this->stringOrNull($raw['password'] ?? $raw['auth'] ?? $raw['auth-str'] ?? $raw['token'] ?? null),
            'uuid' => $this->stringOrNull($raw['uuid'] ?? null),
            'username' => $this->stringOrNull($raw['username'] ?? null),
        ];

        $settings = match ($type) {
            Server::TYPE_SHADOWSOCKS => $this->shadowsocksSettings($raw),
            Server::TYPE_VMESS => $this->vmessSettings($raw),
            Server::TYPE_VLESS => $this->vlessSettings($raw),
            Server::TYPE_TROJAN => $this->trojanSettings($raw),
            Server::TYPE_HYSTERIA => $this->hysteriaSettings($raw),
            Server::TYPE_TUIC => $this->tuicSettings($raw, $credential),
            Server::TYPE_ANYTLS => $this->anytlsSettings($raw),
            Server::TYPE_SOCKS, Server::TYPE_HTTP => $this->socksHttpSettings($raw),
            default => throw new RuntimeException('unsupported node type'),
        };

        return $this->makeNode($name, $type, $host, $port, $settings, $credential);
    }

    private function normalizeUriNode(string $uri): array
    {
        $scheme = strtolower((string) parse_url($uri, PHP_URL_SCHEME));

        return match ($scheme) {
            'ss' => $this->parseShadowsocksUri($uri),
            'vmess' => $this->parseVmessUri($uri),
            'vless' => $this->parseVlessUri($uri),
            'trojan' => $this->parseTrojanUri($uri),
            'hysteria', 'hysteria2', 'hy2' => $this->parseHysteriaUri($uri, $scheme),
            'tuic' => $this->parseTuicUri($uri),
            'anytls' => $this->parseAnytlsUri($uri),
            'socks', 'socks5', 'http', 'https' => $this->parseSocksHttpUri($uri, $scheme),
            default => throw new RuntimeException('unsupported node type'),
        };
    }

    private function makeNode(
        string $name,
        string $type,
        string $host,
        mixed $port,
        array $settings,
        array $credential
    ): array {
        $host = trim($host, "[] \t\n\r\0\x0B");
        $portString = trim((string) $port);
        $serverPort = (int) explode('-', $portString)[0];

        if ($host === '' || $serverPort < 1 || $serverPort > 65535) {
            throw new RuntimeException('missing host or port');
        }

        $credential = array_filter($credential, fn ($value) => $value !== null && $value !== '');
        if ($credential === []) {
            throw new RuntimeException('missing credential');
        }

        $fingerprint = hash('sha256', json_encode([
            $type,
            strtolower($host),
            $portString,
            $credential,
        ], JSON_UNESCAPED_SLASHES));

        return [
            'name' => mb_substr($name, 0, 255),
            'type' => $type,
            'host' => $host,
            'port' => $portString,
            'server_port' => $serverPort,
            'protocol_settings' => $settings,
            'credential' => $credential,
            'fingerprint' => $fingerprint,
        ];
    }

    private function normalizeType(string $type): string
    {
        $type = strtolower(trim($type));
        $type = match ($type) {
            'ss' => Server::TYPE_SHADOWSOCKS,
            'socks5' => Server::TYPE_SOCKS,
            'hy2', 'hysteria2' => Server::TYPE_HYSTERIA,
            default => Server::normalizeType($type) ?? $type,
        };

        if (!in_array($type, Server::VALID_TYPES, true)) {
            throw new RuntimeException('unsupported node type');
        }

        return $type;
    }

    private function shadowsocksSettings(array $raw): array
    {
        $cipher = $this->stringOrNull($raw['cipher'] ?? null);
        if (!$cipher) {
            throw new RuntimeException('missing shadowsocks cipher');
        }

        $plugin = $this->stringOrNull($raw['plugin'] ?? null);
        $pluginOpts = $raw['plugin-opts'] ?? $raw['plugin_opts'] ?? null;
        $settings = [
            'cipher' => $cipher,
            'obfs' => $this->stringOrNull($raw['obfs'] ?? null),
            'obfs_settings' => is_array($raw['obfs_settings'] ?? null) ? $raw['obfs_settings'] : null,
            'plugin' => $plugin,
            'plugin_opts' => $this->stringifyPluginOpts($pluginOpts),
        ];

        if (in_array($plugin, ['obfs', 'obfs-local'], true) && is_array($pluginOpts)) {
            $settings['obfs'] = $this->stringOrNull($pluginOpts['mode'] ?? $pluginOpts['obfs'] ?? 'http');
            $settings['obfs_settings'] = [
                'host' => $this->stringOrNull($pluginOpts['host'] ?? $pluginOpts['obfs-host'] ?? null),
                'path' => $this->stringOrNull($pluginOpts['path'] ?? null),
            ];
            $settings['plugin'] = null;
            $settings['plugin_opts'] = null;
        }

        return $settings;
    }

    private function vmessSettings(array $raw): array
    {
        if (!empty($raw['alterId']) && (int) $raw['alterId'] !== 0) {
            throw new RuntimeException('vmess alterId is not supported');
        }

        return [
            'tls' => $this->boolInt($raw['tls'] ?? false),
            'network' => $this->network($raw),
            'network_settings' => $this->networkSettings($raw),
            'tls_settings' => $this->tlsSettings($raw),
            'multiplex' => $this->multiplexSettings($raw),
            'utls' => $this->utlsSettings($raw),
        ];
    }

    private function vlessSettings(array $raw): array
    {
        $reality = is_array($raw['reality-opts'] ?? null) ? $raw['reality-opts'] : [];
        $isReality = $reality !== [] || !empty($raw['reality']);
        $encryption = $this->stringOrNull($raw['encryption'] ?? null);

        return [
            'tls' => $isReality ? 2 : $this->boolInt($raw['tls'] ?? false),
            'network' => $this->network($raw),
            'network_settings' => $this->networkSettings($raw),
            'flow' => $this->stringOrNull($raw['flow'] ?? null),
            'encryption' => [
                'enabled' => $encryption !== null && $encryption !== 'none',
                'encryption' => $encryption,
                'decryption' => null,
            ],
            'tls_settings' => $this->tlsSettings($raw),
            'reality_settings' => [
                'server_name' => $this->stringOrNull($raw['servername'] ?? $raw['sni'] ?? null),
                'server_port' => null,
                'public_key' => $this->stringOrNull($reality['public-key'] ?? $raw['pbk'] ?? null),
                'private_key' => null,
                'short_id' => $this->stringOrNull($reality['short-id'] ?? $raw['sid'] ?? null),
                'allow_insecure' => $this->boolValue($raw['skip-cert-verify'] ?? false),
            ],
            'multiplex' => $this->multiplexSettings($raw),
            'utls' => $this->utlsSettings($raw),
        ];
    }

    private function trojanSettings(array $raw): array
    {
        $reality = is_array($raw['reality-opts'] ?? null) ? $raw['reality-opts'] : [];
        $isReality = $reality !== [] || !empty($raw['reality']);

        return [
            'tls' => $isReality ? 2 : 1,
            'network' => $this->network($raw),
            'network_settings' => $this->networkSettings($raw),
            'server_name' => $this->stringOrNull($raw['sni'] ?? $raw['servername'] ?? null),
            'allow_insecure' => $this->boolValue($raw['skip-cert-verify'] ?? false),
            'tls_settings' => $this->tlsSettings($raw),
            'reality_settings' => [
                'server_name' => $this->stringOrNull($raw['sni'] ?? $raw['servername'] ?? null),
                'server_port' => null,
                'public_key' => $this->stringOrNull($reality['public-key'] ?? $raw['pbk'] ?? null),
                'private_key' => null,
                'short_id' => $this->stringOrNull($reality['short-id'] ?? $raw['sid'] ?? null),
                'allow_insecure' => $this->boolValue($raw['skip-cert-verify'] ?? false),
            ],
            'multiplex' => $this->multiplexSettings($raw),
            'utls' => $this->utlsSettings($raw),
        ];
    }

    private function hysteriaSettings(array $raw): array
    {
        $rawType = strtolower((string) ($raw['type'] ?? ''));
        $version = (int) ($raw['version'] ?? (in_array($rawType, ['hysteria2', 'hy2'], true) ? 2 : 1));
        if (!in_array($version, [1, 2], true)) {
            $version = 2;
        }

        $obfsPassword = $this->stringOrNull($raw['obfs-password'] ?? null);
        $obfsType = $this->stringOrNull(is_string($raw['obfs'] ?? null) ? $raw['obfs'] : null);
        if (is_array($raw['obfs'] ?? null)) {
            $obfsPassword = $obfsPassword ?: $this->stringOrNull($raw['obfs']['password'] ?? null);
            $obfsType = $obfsType ?: $this->stringOrNull($raw['obfs']['type'] ?? null);
        }

        return [
            'version' => $version,
            'bandwidth' => [
                'up' => $this->intOrNull($raw['up'] ?? $raw['up_mbps'] ?? null),
                'down' => $this->intOrNull($raw['down'] ?? $raw['down_mbps'] ?? null),
            ],
            'obfs' => [
                'open' => $obfsPassword !== null || $obfsType !== null,
                'type' => $obfsType ?: 'salamander',
                'password' => $obfsPassword,
            ],
            'tls' => [
                'server_name' => $this->stringOrNull($raw['sni'] ?? $raw['servername'] ?? null),
                'allow_insecure' => $this->boolValue($raw['skip-cert-verify'] ?? $raw['insecure'] ?? false),
            ],
            'hop_interval' => $this->intOrNull($raw['hop-interval'] ?? $raw['hop_interval'] ?? null),
        ];
    }

    private function tuicSettings(array $raw, array $credential): array
    {
        $version = (int) ($raw['version'] ?? (!empty($raw['token']) ? 4 : 5));
        if (!in_array($version, [4, 5], true)) {
            $version = 5;
        }

        $alpn = $raw['alpn'] ?? ['h3'];
        if (is_string($alpn)) {
            $alpn = array_values(array_filter(array_map('trim', explode(',', $alpn))));
        }

        return [
            'version' => $version,
            'congestion_control' => $this->stringOrNull(
                $raw['congestion-controller'] ?? $raw['congestion_control'] ?? 'cubic'
            ),
            'alpn' => is_array($alpn) && $alpn !== [] ? array_values($alpn) : ['h3'],
            'udp_relay_mode' => $this->stringOrNull($raw['udp-relay-mode'] ?? $raw['udp_relay_mode'] ?? 'native'),
            'tls' => [
                'server_name' => $this->stringOrNull($raw['sni'] ?? $raw['servername'] ?? null),
                'allow_insecure' => $this->boolValue($raw['skip-cert-verify'] ?? $raw['allow_insecure'] ?? false),
            ],
        ];
    }

    private function anytlsSettings(array $raw): array
    {
        $padding = $raw['padding-scheme'] ?? $raw['padding_scheme'] ?? null;
        return [
            'padding_scheme' => is_array($padding) ? array_values($padding) : null,
            'tls' => [
                'server_name' => $this->stringOrNull($raw['sni'] ?? $raw['servername'] ?? null),
                'allow_insecure' => $this->boolValue($raw['skip-cert-verify'] ?? false),
            ],
        ];
    }

    private function socksHttpSettings(array $raw): array
    {
        return [
            'tls' => $this->boolInt($raw['tls'] ?? false),
            'tls_settings' => $this->tlsSettings($raw),
        ];
    }

    private function parseShadowsocksUri(string $uri): array
    {
        $name = $this->fragmentName($uri, 'shadowsocks');
        $withoutFragment = explode('#', $uri, 2)[0];
        $query = [];
        if (str_contains($withoutFragment, '?')) {
            [$withoutFragment, $queryString] = explode('?', $withoutFragment, 2);
            parse_str($queryString, $query);
        }

        $rest = substr($withoutFragment, strlen('ss://'));
        $cipher = null;
        $password = null;
        $host = null;
        $port = null;

        if (str_contains($rest, '@')) {
            [$userinfo, $hostPort] = explode('@', $rest, 2);
            $decoded = $this->decodeBase64(urldecode($userinfo));
            if ($decoded !== null && str_contains($decoded, ':')) {
                [$cipher, $password] = explode(':', $decoded, 2);
            } else {
                $parts = explode(':', urldecode($userinfo), 2);
                $cipher = $parts[0] ?? null;
                $password = $parts[1] ?? null;
            }
            [$host, $port] = $this->splitHostPort($hostPort);
        } else {
            $decoded = $this->decodeBase64(urldecode($rest));
            if ($decoded === null || !preg_match('/^([^:]+):(.+)@(.+):(\d+)$/', $decoded, $m)) {
                throw new RuntimeException('invalid shadowsocks uri');
            }
            [, $cipher, $password, $host, $port] = $m;
        }

        $raw = [
            'name' => $name,
            'type' => 'ss',
            'server' => $host,
            'port' => $port,
            'cipher' => $cipher,
            'password' => $password,
        ];

        if (!empty($query['plugin'])) {
            $plugin = urldecode((string) $query['plugin']);
            $semi = strpos($plugin, ';');
            if ($semi !== false) {
                $raw['plugin'] = substr($plugin, 0, $semi);
                $raw['plugin_opts'] = substr($plugin, $semi + 1);
            } else {
                $raw['plugin'] = $plugin;
            }
        }

        return $this->normalizeArrayNode($raw);
    }

    private function parseVmessUri(string $uri): array
    {
        $payload = explode('#', substr($uri, strlen('vmess://')), 2)[0];
        $decoded = $this->decodeBase64(urldecode($payload));
        $data = $decoded !== null ? json_decode($decoded, true) : null;
        if (!is_array($data)) {
            throw new RuntimeException('invalid vmess uri');
        }

        $network = (string) ($data['net'] ?? 'tcp');
        $raw = [
            'name' => $data['ps'] ?? $this->fragmentName($uri, 'vmess'),
            'type' => 'vmess',
            'server' => $data['add'] ?? null,
            'port' => $data['port'] ?? null,
            'uuid' => $data['id'] ?? null,
            'alterId' => $data['aid'] ?? 0,
            'tls' => ($data['tls'] ?? '') === 'tls',
            'network' => $network,
            'servername' => $data['sni'] ?? null,
            'skip-cert-verify' => $this->boolValue($data['allowInsecure'] ?? false),
        ];

        if ($network === 'ws') {
            $raw['ws-opts'] = [
                'path' => $data['path'] ?? '/',
                'headers' => ['Host' => $data['host'] ?? null],
            ];
        } elseif ($network === 'grpc') {
            $raw['grpc-opts'] = ['grpc-service-name' => $data['path'] ?? null];
        } elseif ($network === 'h2') {
            $raw['h2-opts'] = ['path' => $data['path'] ?? '/', 'host' => $data['host'] ?? null];
        }

        return $this->normalizeArrayNode($raw);
    }

    private function parseVlessUri(string $uri): array
    {
        $parts = $this->uriParts($uri);
        $query = $parts['query'];
        $security = strtolower((string) ($query['security'] ?? ''));

        $raw = [
            'name' => $parts['name'],
            'type' => 'vless',
            'server' => $parts['host'],
            'port' => $parts['port'],
            'uuid' => $parts['user'],
            'tls' => in_array($security, ['tls', 'reality'], true),
            'reality' => $security === 'reality',
            'network' => $query['type'] ?? 'tcp',
            'flow' => $query['flow'] ?? null,
            'encryption' => $query['encryption'] ?? 'none',
            'servername' => $query['sni'] ?? null,
            'skip-cert-verify' => $this->boolValue($query['allowInsecure'] ?? false),
            'pbk' => $query['pbk'] ?? null,
            'sid' => $query['sid'] ?? null,
            'client-fingerprint' => $query['fp'] ?? null,
        ];
        $this->applyUriNetwork($raw, $query);

        return $this->normalizeArrayNode($raw);
    }

    private function parseTrojanUri(string $uri): array
    {
        $parts = $this->uriParts($uri);
        $query = $parts['query'];
        $security = strtolower((string) ($query['security'] ?? 'tls'));

        $raw = [
            'name' => $parts['name'],
            'type' => 'trojan',
            'server' => $parts['host'],
            'port' => $parts['port'],
            'password' => $parts['user'],
            'reality' => $security === 'reality',
            'network' => $query['type'] ?? 'tcp',
            'sni' => $query['sni'] ?? null,
            'skip-cert-verify' => $this->boolValue($query['allowInsecure'] ?? false),
            'pbk' => $query['pbk'] ?? null,
            'sid' => $query['sid'] ?? null,
            'client-fingerprint' => $query['fp'] ?? null,
        ];
        $this->applyUriNetwork($raw, $query);

        return $this->normalizeArrayNode($raw);
    }

    private function parseHysteriaUri(string $uri, string $scheme): array
    {
        $parts = $this->uriParts($uri);
        $query = $parts['query'];

        return $this->normalizeArrayNode([
            'name' => $parts['name'],
            'type' => $scheme,
            'version' => $scheme === 'hysteria' ? 1 : 2,
            'server' => $parts['host'],
            'port' => $parts['port'],
            'password' => $parts['user'] ?: ($query['auth'] ?? null),
            'sni' => $query['sni'] ?? null,
            'skip-cert-verify' => $this->boolValue($query['insecure'] ?? false),
            'obfs' => $query['obfs'] ?? null,
            'obfs-password' => $query['obfs-password'] ?? null,
            'up' => $query['up'] ?? null,
            'down' => $query['down'] ?? null,
        ]);
    }

    private function parseTuicUri(string $uri): array
    {
        $parts = $this->uriParts($uri);
        $query = $parts['query'];

        return $this->normalizeArrayNode([
            'name' => $parts['name'],
            'type' => 'tuic',
            'server' => $parts['host'],
            'port' => $parts['port'],
            'uuid' => $parts['user'],
            'password' => $parts['pass'],
            'token' => $query['token'] ?? null,
            'congestion-controller' => $query['congestion_control'] ?? $query['congestion-controller'] ?? 'cubic',
            'alpn' => $query['alpn'] ?? 'h3',
            'udp-relay-mode' => $query['udp_relay_mode'] ?? $query['udp-relay-mode'] ?? 'native',
            'sni' => $query['sni'] ?? null,
            'skip-cert-verify' => $this->boolValue($query['allow_insecure'] ?? $query['allowInsecure'] ?? false),
        ]);
    }

    private function parseAnytlsUri(string $uri): array
    {
        $parts = $this->uriParts($uri);
        $query = $parts['query'];

        return $this->normalizeArrayNode([
            'name' => $parts['name'],
            'type' => 'anytls',
            'server' => $parts['host'],
            'port' => $parts['port'],
            'password' => $parts['user'],
            'sni' => $query['sni'] ?? null,
            'skip-cert-verify' => $this->boolValue($query['insecure'] ?? $query['allowInsecure'] ?? false),
        ]);
    }

    private function parseSocksHttpUri(string $uri, string $scheme): array
    {
        $parts = $this->uriParts($uri);
        $type = str_starts_with($scheme, 'socks') ? 'socks' : 'http';

        return $this->normalizeArrayNode([
            'name' => $parts['name'],
            'type' => $type,
            'server' => $parts['host'],
            'port' => $parts['port'],
            'username' => $parts['user'],
            'password' => $parts['pass'] ?? $parts['user'],
            'tls' => $scheme === 'https',
        ]);
    }

    private function uriParts(string $uri): array
    {
        $parts = parse_url($uri);
        if (!is_array($parts) || empty($parts['host']) || empty($parts['port'])) {
            throw new RuntimeException('invalid node uri');
        }

        $query = [];
        if (!empty($parts['query'])) {
            parse_str($parts['query'], $query);
        }

        return [
            'name' => isset($parts['fragment']) ? urldecode($parts['fragment']) : 'node',
            'host' => trim((string) $parts['host'], '[]'),
            'port' => (int) $parts['port'],
            'user' => isset($parts['user']) ? urldecode((string) $parts['user']) : null,
            'pass' => isset($parts['pass']) ? urldecode((string) $parts['pass']) : null,
            'query' => $query,
        ];
    }

    private function applyUriNetwork(array &$raw, array $query): void
    {
        $network = (string) ($raw['network'] ?? 'tcp');
        if ($network === 'ws' || $network === 'httpupgrade') {
            $raw['ws-opts'] = [
                'path' => $query['path'] ?? '/',
                'headers' => ['Host' => $query['host'] ?? null],
            ];
        } elseif ($network === 'grpc') {
            $raw['grpc-opts'] = ['grpc-service-name' => $query['serviceName'] ?? $query['path'] ?? null];
        } elseif ($network === 'h2') {
            $raw['h2-opts'] = ['path' => $query['path'] ?? '/', 'host' => $query['host'] ?? null];
        } elseif ($network === 'xhttp') {
            $raw['xhttp-opts'] = [
                'path' => $query['path'] ?? '/',
                'host' => $query['host'] ?? null,
                'mode' => $query['mode'] ?? null,
            ];
        }
    }

    private function network(array $raw): string
    {
        $network = strtolower((string) ($raw['network'] ?? 'tcp'));
        return $network === '' ? 'tcp' : $network;
    }

    private function networkSettings(array $raw): ?array
    {
        if (is_array($raw['network_settings'] ?? null)) {
            return $raw['network_settings'];
        }

        $network = $this->network($raw);
        return match ($network) {
            'ws', 'httpupgrade' => array_filter([
                'path' => data_get($raw, 'ws-opts.path', '/'),
                'headers' => array_filter([
                    'Host' => data_get($raw, 'ws-opts.headers.Host'),
                ]),
                'host' => data_get($raw, 'ws-opts.headers.Host'),
            ], fn ($value) => $value !== null && $value !== []),
            'grpc' => array_filter([
                'serviceName' => data_get($raw, 'grpc-opts.grpc-service-name'),
            ], fn ($value) => $value !== null),
            'h2' => array_filter([
                'path' => data_get($raw, 'h2-opts.path', '/'),
                'host' => data_get($raw, 'h2-opts.host'),
            ], fn ($value) => $value !== null),
            'xhttp' => array_filter([
                'path' => data_get($raw, 'xhttp-opts.path', '/'),
                'host' => data_get($raw, 'xhttp-opts.host'),
                'mode' => data_get($raw, 'xhttp-opts.mode'),
            ], fn ($value) => $value !== null),
            'tcp', 'http' => $this->tcpNetworkSettings($raw),
            default => null,
        };
    }

    private function tcpNetworkSettings(array $raw): ?array
    {
        $httpOpts = $raw['http-opts'] ?? null;
        if (!is_array($httpOpts)) {
            return null;
        }

        return [
            'header' => [
                'type' => 'http',
                'request' => [
                    'headers' => $httpOpts['headers'] ?? null,
                    'path' => $httpOpts['path'] ?? ['/'],
                ],
            ],
        ];
    }

    private function tlsSettings(array $raw): array
    {
        return [
            'server_name' => $this->stringOrNull($raw['servername'] ?? $raw['sni'] ?? null),
            'allow_insecure' => $this->boolValue($raw['skip-cert-verify'] ?? $raw['allowInsecure'] ?? false),
            'ech' => is_array($raw['ech-opts'] ?? null) ? [
                'enabled' => true,
                'config' => $this->stringOrNull($raw['ech-opts']['config'] ?? null),
                'query_server_name' => $this->stringOrNull($raw['ech-opts']['query-server-name'] ?? null),
                'key' => null,
            ] : null,
        ];
    }

    private function multiplexSettings(array $raw): ?array
    {
        $mux = $raw['smux'] ?? $raw['multiplex'] ?? null;
        if (!is_array($mux)) {
            return null;
        }

        return [
            'enabled' => $this->boolValue($mux['enabled'] ?? false),
            'protocol' => $this->stringOrNull($mux['protocol'] ?? 'yamux'),
            'max_connections' => $this->intOrNull($mux['max-connections'] ?? $mux['max_connections'] ?? null),
            'padding' => $this->boolValue($mux['padding'] ?? false),
            'brutal' => [
                'enabled' => $this->boolValue(data_get($mux, 'brutal-opts.enabled', false)),
                'up_mbps' => $this->intOrNull(data_get($mux, 'brutal-opts.up')),
                'down_mbps' => $this->intOrNull(data_get($mux, 'brutal-opts.down')),
            ],
        ];
    }

    private function utlsSettings(array $raw): ?array
    {
        $fingerprint = $this->stringOrNull($raw['client-fingerprint'] ?? null);
        if (!$fingerprint) {
            return null;
        }

        return ['enabled' => true, 'fingerprint' => $fingerprint];
    }

    private function splitHostPort(string $hostPort): array
    {
        $hostPort = trim($hostPort, '/');
        if (str_starts_with($hostPort, '[')) {
            $end = strpos($hostPort, ']');
            if ($end === false || !str_starts_with(substr($hostPort, $end + 1), ':')) {
                throw new RuntimeException('invalid host or port');
            }
            return [substr($hostPort, 1, $end - 1), (int) substr($hostPort, $end + 2)];
        }

        $pos = strrpos($hostPort, ':');
        if ($pos === false) {
            throw new RuntimeException('invalid host or port');
        }

        return [substr($hostPort, 0, $pos), (int) substr($hostPort, $pos + 1)];
    }

    private function fragmentName(string $uri, string $fallback): string
    {
        $fragment = parse_url($uri, PHP_URL_FRAGMENT);
        return $fragment ? urldecode((string) $fragment) : $fallback;
    }

    private function skip(int $index, mixed $raw, string $reason): array
    {
        return [
            'index' => $index,
            'name' => is_array($raw) ? $this->stringOrNull($raw['name'] ?? null) : null,
            'type' => is_array($raw) ? $this->stringOrNull($raw['type'] ?? null) : null,
            'reason' => $reason,
        ];
    }

    private function safeReason(string $reason): string
    {
        $allowed = [
            'unsupported node type',
            'missing host or port',
            'missing credential',
            'missing shadowsocks cipher',
            'vmess alterId is not supported',
            'invalid shadowsocks uri',
            'invalid vmess uri',
            'invalid node uri',
            'invalid host or port',
        ];

        return in_array($reason, $allowed, true) ? $reason : 'invalid node';
    }

    private function stringifyPluginOpts(mixed $opts): ?string
    {
        if ($opts === null || $opts === '') {
            return null;
        }
        if (is_string($opts)) {
            return $opts;
        }
        if (!is_array($opts)) {
            return null;
        }

        $pairs = [];
        foreach ($opts as $key => $value) {
            if ($value === true) {
                $pairs[] = $key;
            } elseif ($value !== null && $value !== false && !is_array($value)) {
                $pairs[] = $key . '=' . $value;
            }
        }

        return $pairs === [] ? null : implode(';', $pairs);
    }

    private function stringOrNull(mixed $value): ?string
    {
        if ($value === null || is_array($value) || is_object($value)) {
            return null;
        }
        $value = trim((string) $value);
        return $value === '' ? null : $value;
    }

    private function intOrNull(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_string($value) && preg_match('/\d+/', $value, $m)) {
            return (int) $m[0];
        }
        return is_numeric($value) ? (int) $value : null;
    }

    private function boolValue(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if (is_numeric($value)) {
            return (int) $value !== 0;
        }
        return in_array(strtolower((string) $value), ['true', 'yes', 'on', '1'], true);
    }

    private function boolInt(mixed $value): int
    {
        return $this->boolValue($value) ? 1 : 0;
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
