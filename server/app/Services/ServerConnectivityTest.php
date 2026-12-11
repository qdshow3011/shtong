<?php

namespace App\Services;

use App\Models\Server;

/**
 * 服务端对单个节点的连通性探针：TCP 建连 + 按协议做 TLS 握手（如适用）。
 *
 * 只做连通性探测，不跑真实业务流量，不用节点凭据（密码/UUID/密钥一律
 * 不读、不发、不记日志）。总耗时上限 10 秒，单次只测一个节点。
 *
 * 探针结论：
 * - TCP 类协议（trojan/vless/vmess/socks/naive/http/anytls/mieru 等）：
 *   TCP 建连成功 + 需要 TLS 时握手成功 => ok；建连超时 => timeout；
 *   拒绝/解析失败/握手失败 => failed，detail 给出明确原因。
 * - UDP 类协议（hysteria/tuic 走 QUIC/UDP，无回包确认）：发送一个 UDP
 *   探测包，收到 ICMP 端口不可达 => failed；2 秒内无拒绝回应 => ok，
 *   detail 注明“仅确认端口未明确拒绝”，不夸大结论。
 */
class ServerConnectivityTest
{
    public const TOTAL_TIMEOUT_SECONDS = 10;

    private const CONNECT_TIMEOUT_SECONDS = 5;

    private const UDP_PROBE_SECONDS = 2;

    private const UDP_TYPES = [Server::TYPE_HYSTERIA, Server::TYPE_TUIC];

    private const ALWAYS_TLS_TYPES = [
        Server::TYPE_TROJAN,
        Server::TYPE_TUIC,
        Server::TYPE_ANYTLS,
        Server::TYPE_HYSTERIA,
    ];

    /**
     * @return array{status: string, delay_ms: int|null, detail: string, method: string}
     */
    public function probe(Server $server, int $timeoutSeconds = self::TOTAL_TIMEOUT_SECONDS): array
    {
        $startedAt = microtime(true);
        $deadline = $startedAt + max(1, $timeoutSeconds);
        $host = trim((string) $server->host);
        $port = (int) $server->port;

        if ($host === '' || $port < 1 || $port > 65535) {
            return $this->result('failed', null, '节点地址或端口无效', 'tcp');
        }

        $ip = $this->resolve($host);
        if ($ip === null) {
            return $this->result('failed', null, '域名解析失败：' . $host, 'tcp');
        }

        if (in_array(Server::normalizeType($server->type), self::UDP_TYPES, true)) {
            return $this->probeUdp($server, $ip, $port, $deadline);
        }

        return $this->probeTcp($server, $ip, $port, $deadline);
    }

    private function probeTcp(Server $server, string $ip, int $port, float $deadline): array
    {
        $startedAt = microtime(true);
        $connectTimeout = max(1, min(self::CONNECT_TIMEOUT_SECONDS, (int) ceil($deadline - microtime(true))));
        $errno = 0;
        $errstr = '';
        $fp = @stream_socket_client(
            "tcp://{$ip}:{$port}",
            $errno,
            $errstr,
            $connectTimeout,
            STREAM_CLIENT_CONNECT
        );
        if ($fp === false) {
            $message = trim($errstr) !== '' ? $errstr : ('连接失败（错误码 ' . $errno . '）');
            if ($errno === 110 || stripos($message, 'timed out') !== false) {
                return $this->result('timeout', null, 'TCP 连接超时（' . $connectTimeout . ' 秒）', 'tcp');
            }
            if ($errno === 111 || stripos($message, 'refused') !== false) {
                return $this->result('failed', null, '连接被拒绝', 'tcp');
            }
            return $this->result('failed', null, 'TCP 连接失败：' . $this->safeDetail($message), 'tcp');
        }

        $method = 'tcp';
        $detail = 'TCP 建连成功';
        if ($this->needsTls($server)) {
            $method = 'tcp+tls';
            $remaining = (int) max(1, ceil($deadline - microtime(true)));
            stream_set_timeout($fp, $remaining);
            $sni = $this->serverName($server);
            // 只校验“握手能否完成”，不校验证书有效性：自签证书的节点同样算通。
            stream_context_set_option($fp, ['ssl' => [
                'SNI_enabled' => true,
                'peer_name' => $sni,
                'verify_peer' => false,
                'verify_peer_name' => false,
                'allow_self_signed' => true,
            ]]);
            if (@stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT) === false) {
                fclose($fp);
                // error_get_last() 可能捡到与握手无关的陈旧错误，只采信含 SSL/TLS 字样的。
                $error = error_get_last();
                $message = (string) ($error['message'] ?? '');
                $reason = preg_match('/ssl|tls|handshake|crypto/i', $message)
                    ? $this->safeDetail($message)
                    : '对端未完成握手或超时';
                return $this->result('failed', null, 'TLS 握手失败：' . $reason, $method);
            }
            $detail = 'TCP 建连 + TLS 握手成功';
        }

        $delayMs = (int) round((microtime(true) - $startedAt) * 1000);
        fclose($fp);

        return $this->result('ok', $delayMs, $detail, $method);
    }

    private function probeUdp(Server $server, string $ip, int $port, float $deadline): array
    {
        $startedAt = microtime(true);
        $socket = @socket_create(AF_INET, SOCK_DGRAM, SOL_UDP);
        if ($socket === false) {
            return $this->result('failed', null, '无法创建 UDP 套接字', 'udp');
        }
        socket_set_option($socket, SOL_SOCKET, SO_RCVTIMEO, ['sec' => self::UDP_PROBE_SECONDS, 'usec' => 0]);
        if (@socket_connect($socket, $ip, $port) === false) {
            $code = socket_last_error($socket);
            socket_close($socket);
            return $this->result('failed', null, 'UDP 建连失败（错误码 ' . $code . '）', 'udp');
        }
        @socket_send($socket, "\x00", 1, 0);
        $buffer = '';
        $received = @socket_recv($socket, $buffer, 512, 0);
        $code = socket_last_error($socket);
        $delayMs = (int) round((microtime(true) - $startedAt) * 1000);
        socket_close($socket);
        unset($received, $deadline);
        if ($code === 111) {
            return $this->result('failed', null, 'UDP 端口拒绝（ICMP 端口不可达）', 'udp');
        }
        // QUIC/UDP 没有回包确认：无拒绝回应只能说明端口未明确关闭。
        return $this->result('ok', $delayMs, 'UDP 探测包已发出，2 秒内未收到端口不可达回应（UDP 无回包确认，仅供参考）', 'udp');
    }

    private function needsTls(Server $server): bool
    {
        $type = Server::normalizeType($server->type);
        if (in_array($type, self::ALWAYS_TLS_TYPES, true)) {
            return true;
        }
        $settings = $server->protocol_settings ?? [];
        if ((int) ($settings['tls'] ?? 0) === 1) {
            return true;
        }

        return !empty($settings['tls_settings']['server_name']);
    }

    private function serverName(Server $server): string
    {
        $settings = $server->protocol_settings ?? [];

        return (string) ($settings['tls_settings']['server_name']
            ?? $settings['reality_settings']['server_name']
            ?? $settings['server_name']
            ?? $server->host);
    }

    private function resolve(string $host): ?string
    {
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return $host;
        }
        $resolved = @gethostbyname($host);

        return ($resolved !== '' && $resolved !== $host) ? $resolved : null;
    }

    private function safeDetail(string $message): string
    {
        $message = trim(preg_replace('/\s+/', ' ', $message) ?? '');

        return mb_substr($message, 0, 120);
    }

    private function result(string $status, ?int $delayMs, string $detail, string $method): array
    {
        return [
            'status' => $status,
            'delay_ms' => $delayMs,
            'detail' => $detail,
            'method' => $method,
        ];
    }
}
