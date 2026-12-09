<?php

namespace Tests\Unit\Services\UpstreamSubscription;

use App\Services\UpstreamSubscription\UpstreamNodeParser;
use App\Services\UpstreamSubscription\UpstreamSubscriptionFetcher;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class UpstreamNodeParserTest extends TestCase
{
    public function test_parses_clash_yaml_and_sanitizes_preview(): void
    {
        $yaml = <<<'YAML'
proxies:
  - name: Example SS
    type: ss
    server: ss.example.com
    port: 8388
    cipher: aes-128-gcm
    password: fixture-ss-password
  - name: Example VLESS
    type: vless
    server: vless.example.com
    port: 443
    uuid: 11111111-1111-4111-8111-111111111111
    tls: true
    servername: vless.example.com
    network: ws
    ws-opts:
      path: /ws
      headers:
        Host: vless.example.com
  - name: Unsupported
    type: wireguard
    server: wg.example.com
    port: 51820
    private-key: fixture-private-key
YAML;

        $result = (new UpstreamNodeParser())->parse($yaml);

        $this->assertCount(2, $result['nodes']);
        $this->assertCount(1, $result['skipped']);
        $this->assertSame('shadowsocks', $result['nodes'][0]['type']);
        $this->assertSame('vless', $result['nodes'][1]['type']);
        $this->assertSame('/ws', $result['nodes'][1]['protocol_settings']['network_settings']['path']);

        $preview = UpstreamNodeParser::sanitize($result['nodes'][0], 'create');
        $encoded = json_encode($preview);
        $this->assertStringNotContainsString('fixture-ss-password', $encoded);
        $this->assertArrayNotHasKey('credential', $preview);
    }

    public function test_parses_base64_and_plain_uri_lists(): void
    {
        $ssUserinfo = rtrim(strtr(base64_encode('aes-128-gcm:fixture-password'), '+/', '-_'), '=');
        $uris = implode("\n", [
            'ss://' . $ssUserinfo . '@ss.example.com:8388#SS%20Node',
            'trojan://fixture-trojan-password@trojan.example.com:443?sni=trojan.example.com#Trojan%20Node',
            'hysteria2://fixture-hy2-password@hy2.example.com:443?sni=hy2.example.com&obfs=salamander&obfs-password=fixture-obfs#HY2%20Node',
            'tuic://22222222-2222-4222-8222-222222222222:fixture-tuic-password@tuic.example.com:443?sni=tuic.example.com#TUIC%20Node',
            'anytls://fixture-anytls-password@anytls.example.com:443?sni=anytls.example.com#AnyTLS%20Node',
        ]);

        $parser = new UpstreamNodeParser();
        $plain = $parser->parse($uris);
        $base64 = $parser->parse(base64_encode($uris));

        $this->assertCount(5, $plain['nodes']);
        $this->assertCount(5, $base64['nodes']);
        $this->assertSame(
            ['shadowsocks', 'trojan', 'hysteria', 'tuic', 'anytls'],
            array_column($plain['nodes'], 'type')
        );
        $this->assertSame('22222222-2222-4222-8222-222222222222', $plain['nodes'][3]['credential']['uuid']);
    }

    public function test_parses_vmess_uri(): void
    {
        $payload = base64_encode(json_encode([
            'v' => '2',
            'ps' => 'VMess Node',
            'add' => 'vmess.example.com',
            'port' => '443',
            'id' => '33333333-3333-4333-8333-333333333333',
            'aid' => '0',
            'net' => 'ws',
            'host' => 'vmess.example.com',
            'path' => '/vmess',
            'tls' => 'tls',
            'sni' => 'vmess.example.com',
        ]));

        $result = (new UpstreamNodeParser())->parse('vmess://' . $payload);

        $this->assertCount(1, $result['nodes']);
        $this->assertSame('vmess', $result['nodes'][0]['type']);
        $this->assertSame(1, $result['nodes'][0]['protocol_settings']['tls']);
        $this->assertSame('/vmess', $result['nodes'][0]['protocol_settings']['network_settings']['path']);
    }

    public function test_fetcher_rejects_private_hosts(): void
    {
        $this->expectException(RuntimeException::class);
        (new UpstreamSubscriptionFetcher())->validateAndResolve('http://127.0.0.1/subscription');
    }
}
