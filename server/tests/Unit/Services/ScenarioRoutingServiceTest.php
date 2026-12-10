<?php

namespace Tests\Unit\Services;

use App\Services\ScenarioRoutingService;
use PHPUnit\Framework\TestCase;

class ScenarioRoutingServiceTest extends TestCase
{
    public function test_region_code_recognises_field_tags_names_and_flags(): void
    {
        $this->assertSame('HK', ScenarioRoutingService::regionCode('香港', [], 'Node'));
        $this->assertSame('MO', ScenarioRoutingService::regionCode(null, ['region:澳门'], 'Node'));
        $this->assertSame('US', ScenarioRoutingService::regionCode(null, [], '🇺🇸 Los Angeles 01'));
        $this->assertSame('JP', ScenarioRoutingService::regionCode(null, [], 'JP Tokyo'));
        $this->assertSame('CN', ScenarioRoutingService::regionCode(null, [], '中国大陆 01'));
        $this->assertNull(ScenarioRoutingService::regionCode(null, [], 'BUSINESS Node'));
        $this->assertNull(ScenarioRoutingService::regionCode(null, [], 'Node 1'));
    }

    public function test_ai_eligibility_excludes_hong_kong_macao_mainland_and_unknown(): void
    {
        foreach (['HK', 'MO', 'CN', null] as $code) {
            $this->assertFalse(ScenarioRoutingService::eligible($code, true));
        }
        foreach (['US', 'JP', 'SG', 'TW', 'KR', 'DE', 'GB'] as $code) {
            $this->assertTrue(ScenarioRoutingService::eligible($code, true));
        }
        $this->assertTrue(ScenarioRoutingService::eligible('HK', false));
        $this->assertFalse(ScenarioRoutingService::eligible('CN', false));
    }

    public function test_clash_config_ai_group_never_contains_blocked_exits(): void
    {
        $servers = [
            ['name' => '香港 01', 'region' => 'HK', 'tags' => []],
            ['name' => '澳门 01', 'region' => null, 'tags' => []],
            ['name' => '美国 01', 'region' => null, 'tags' => []],
            ['name' => 'Mystery 01', 'region' => null, 'tags' => []],
        ];
        $config = ScenarioRoutingService::applyToClashConfig([
            'proxies' => array_map(fn ($s) => ['name' => $s['name']], $servers),
            'proxy-groups' => [['name' => 'BestHubs', 'type' => 'select', 'proxies' => ['香港 01']]],
            'rules' => ['MATCH,BestHubs'],
        ], $servers);
        $groups = [];
        foreach ($config['proxy-groups'] as $group) {
            $groups[$group['name']] = $group;
        }
        $this->assertSame(['美国 01'], $groups['AI应用']['proxies']);
        $this->assertSame(['美国 01'], $groups['ChatGPT']['proxies']);
        $this->assertContains('香港 01', $groups['流媒体']['proxies']);
        $this->assertContains('DOMAIN-SUFFIX,chatgpt.com,ChatGPT', $config['rules']);
        $this->assertContains('DOMAIN-SUFFIX,claude.ai,Claude', $config['rules']);
        $this->assertContains('DOMAIN-SUFFIX,gemini.google.com,Gemini', $config['rules']);
        // Scenario rules precede the catch-all.
        $this->assertLessThan(
            array_search('MATCH,BestHubs', $config['rules']),
            array_search('DOMAIN-SUFFIX,chatgpt.com,ChatGPT', $config['rules'])
        );
    }

    public function test_ai_group_fails_closed_without_eligible_nodes(): void
    {
        $servers = [['name' => '香港 01', 'region' => 'HK', 'tags' => []]];
        $config = ScenarioRoutingService::applyToClashConfig([
            'proxies' => [['name' => '香港 01']],
            'proxy-groups' => [],
            'rules' => [],
        ], $servers);
        foreach ($config['proxy-groups'] as $group) {
            if ($group['name'] === 'AI应用') {
                $this->assertSame(['REJECT'], $group['proxies']);
            }
        }
    }
}
