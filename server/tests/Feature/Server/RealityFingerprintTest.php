<?php

namespace Tests\Feature\Server;

use App\Protocols\ClashMeta;
use App\Protocols\General;
use App\Utils\Helper;
use Tests\TestCase;

// 回归：REALITY 节点即使面板 utls 未开启，下发的配置也必须带指纹。
// 否则 mihomo 握手直接报错 "REALITY is based on uTLS, please set a client-fingerprint"
//（大阪-01 节点 176，2026-12-11）。
class RealityFingerprintTest extends TestCase
{
    private function realityServer(array $utls = ['enabled' => false, 'fingerprint' => 'chrome']): array
    {
        return [
            'name' => '大阪-01',
            'host' => '140.83.49.209',
            'port' => 443,
            'protocol_settings' => [
                'tls' => 2,
                'flow' => null,
                'network' => 'tcp',
                'utls' => $utls,
                'reality_settings' => [
                    'server_name' => 'www.google.com',
                    'public_key' => 'UWiCzonXc7OMaukR9tDao9By3r1ktC8HT_0-8Kgwnn0',
                    'short_id' => '2d5434785826bff0',
                    'allow_insecure' => false,
                ],
            ],
        ];
    }

    public function test_clashmeta_vless_reality_emits_fingerprint_when_utls_disabled(): void
    {
        $proxy = ClashMeta::buildVless('test-uuid', $this->realityServer());
        $this->assertSame('chrome', $proxy['client-fingerprint'] ?? null);
        $this->assertSame('www.google.com', $proxy['servername']);
        $this->assertArrayHasKey('reality-opts', $proxy);
    }

    public function test_clashmeta_vless_reality_defaults_to_chrome_when_utls_missing(): void
    {
        $server = $this->realityServer();
        unset($server['protocol_settings']['utls']);
        $proxy = ClashMeta::buildVless('test-uuid', $server);
        $this->assertSame('chrome', $proxy['client-fingerprint'] ?? null);
    }

    public function test_clashmeta_trojan_reality_emits_fingerprint_when_utls_disabled(): void
    {
        $proxy = ClashMeta::buildTrojan('test-password', $this->realityServer());
        $this->assertSame('chrome', $proxy['client-fingerprint'] ?? null);
    }

    public function test_clashmeta_tls_node_without_utls_still_has_no_fingerprint(): void
    {
        // 非 Reality 的普通 TLS 节点不强制：保持旧行为，不多发指纹。
        $server = $this->realityServer();
        $server['protocol_settings']['tls'] = 1;
        $server['protocol_settings']['tls_settings'] = ['server_name' => 'example.com', 'allow_insecure' => false];
        $proxy = ClashMeta::buildVless('test-uuid', $server);
        $this->assertArrayNotHasKey('client-fingerprint', $proxy);
    }

    public function test_general_vless_uri_reality_includes_fp(): void
    {
        $link = General::buildVless('test-uuid', $this->realityServer());
        $this->assertStringContainsString('fp=chrome', $link);
        $this->assertStringContainsString('security=reality', $link);
    }

    public function test_helper_reality_fingerprint_defaults_and_random(): void
    {
        $this->assertSame('chrome', Helper::getRealityFingerprint(null));
        $this->assertSame('firefox', Helper::getRealityFingerprint(['enabled' => false, 'fingerprint' => 'firefox']));
        $this->assertContains(
            Helper::getRealityFingerprint(['enabled' => false, 'fingerprint' => 'random']),
            ['chrome', 'firefox', 'safari', 'ios', 'edge', 'qq']
        );
    }
}
