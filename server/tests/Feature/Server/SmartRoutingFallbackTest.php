<?php

namespace Tests\Feature\Server;

use Symfony\Component\Yaml\Yaml;
use Tests\TestCase;

// 回归：智能分流（规则模式）不得把境外域名误判为直连。
// 旧兜底 `- GEOIP,CN,DIRECT` 会让 mihomo（fake-ip 模式）对每个未命中
// 域名规则的域名做一次真实 DNS 解析（走国内 DNS），解析结果一旦是
// CN IP（国内 CDN 节点/污染应答），域名就被判为 CN 而走 DIRECT，境外
// 网站因此打不开或绕过代理（2026-12-11 用户反馈）。
// 新兜底：国内按域名判定（GEOSITE,CN），GEOIP 只对 IP 字面量生效
// （no-resolve），未命中的域名一律走代理（MATCH）。
class SmartRoutingFallbackTest extends TestCase
{
    /** @return string[] */
    private function templateRules(): array
    {
        $config = Yaml::parseFile(base_path('resources/rules/default.clash.yaml'));

        return array_values(array_filter(
            $config['rules'] ?? [],
            fn ($rule) => is_string($rule)
        ));
    }

    private function firstDomainRule(string $domain, array $rules): ?string
    {
        $domain = strtolower($domain);
        foreach ($rules as $rule) {
            $parts = explode(',', $rule);
            $type = trim($parts[0] ?? '');
            if ($type === 'DOMAIN' && strtolower(trim($parts[1] ?? '')) === $domain) {
                return $rule;
            }
            if ($type === 'DOMAIN-SUFFIX') {
                $suffix = strtolower(trim($parts[1] ?? ''));
                if ($domain === $suffix || str_ends_with($domain, '.' . $suffix)) {
                    return $rule;
                }
            }
            if ($type === 'DOMAIN-KEYWORD' && str_contains($domain, strtolower(trim($parts[1] ?? '')))) {
                return $rule;
            }
        }

        return null;
    }

    public function test_fallback_uses_geosite_cn_and_no_resolve_geoip(): void
    {
        $rules = $this->templateRules();
        $tail = array_slice($rules, -3);

        $this->assertSame(
            ['GEOSITE,CN,DIRECT', 'GEOIP,CN,DIRECT,no-resolve', 'MATCH,$app_name'],
            $tail,
            '兜底必须是 GEOSITE,CN,DIRECT → GEOIP,CN,DIRECT,no-resolve → MATCH,代理组'
        );
        foreach ($rules as $rule) {
            $this->assertNotSame('GEOIP,CN,DIRECT', $rule, '不得保留无 no-resolve 的 GEOIP,CN,DIRECT');
        }
    }

    public function test_foreign_domains_never_match_direct_domain_rule(): void
    {
        $rules = $this->templateRules();
        // 境外常用站：无域名规则时应落到 MATCH 走代理，绝不能命中 DIRECT。
        // apple.com / microsoft.com 例外：国内可直连，模板有意 DIRECT。
        $foreign = [
            'google.com', 'github.com', 'youtube.com', 'x.com', 'wikipedia.org',
            'chatgpt.com', 'cloudflare.com', 'docker.com', 'huggingface.co',
            'perplexity.ai', 'cursor.com', 'openrouter.ai', 'vercel.app',
            'netlify.app', 'npmjs.com', 'pypi.org', 'kaggle.com', 'arxiv.org',
            'duckduckgo.com', 'proton.me', 'signal.org', 'adobe.com',
            'onedrive.com', 'outlook.com', 'bing.com', 'azure.com',
            'cloudfront.net', 'fastly.net', 'jsdelivr.net', 'unpkg.com',
            'notion.so', 'discord.com', 'medium.com', 'reddit.com',
        ];
        foreach ($foreign as $domain) {
            $rule = $this->firstDomainRule($domain, $rules);
            $this->assertTrue(
                $rule === null || !str_ends_with($rule, ',DIRECT'),
                "{$domain} 不应命中 DIRECT 规则，实际：{$rule}"
            );
        }
    }

    public function test_domestic_domains_still_direct(): void
    {
        $rules = $this->templateRules();
        $domestic = [
            'baidu.com', 'qq.com', 'taobao.com', 'bilibili.com', 'zhihu.com',
            'jd.com', 'weibo.com', 'douyin.com', '163.com', 'example.cn',
        ];
        foreach ($domestic as $domain) {
            $rule = $this->firstDomainRule($domain, $rules);
            $this->assertNotNull($rule, "{$domain} 应有 DIRECT 域名规则");
            $this->assertTrue(str_ends_with($rule, ',DIRECT'), "{$domain} 应直连，实际：{$rule}");
        }
    }
}
