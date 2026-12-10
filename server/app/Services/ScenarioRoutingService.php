<?php

namespace App\Services;

/**
 * Scenario routing for overseas apps.
 *
 * AI services are unavailable from Hong Kong / Macao / mainland exits, so
 * their proxy groups only ever contain nodes whose region is known and not
 * excluded. Unknown-region nodes stay out of AI groups on purpose: guessing
 * wrong would silently route ChatGPT/Claude/Gemini through a blocked exit.
 */
class ScenarioRoutingService
{
    public const AI_EXCLUDED_REGIONS = ['HK', 'MO', 'CN'];

    public const AI_PREFERRED_REGIONS = [
        'US', 'JP', 'SG', 'TW', 'KR', 'GB', 'DE', 'FR', 'NL', 'CA', 'AU',
    ];

    /** Region code => keywords recognised in region field, tags and names. */
    private const REGION_KEYWORDS = [
        'HK' => ['HK', 'Hong Kong', 'HongKong', '香港'],
        'MO' => ['MO', 'Macao', 'Macau', '澳门', '澳門'],
        'CN' => ['CN', 'China', '中国', '中國', '大陆', '大陸', '内地', '內地'],
        'TW' => ['TW', 'Taiwan', 'Taipei', '台湾', '臺灣', '台北'],
        'JP' => ['JP', 'Japan', 'Tokyo', 'Osaka', '日本', '东京', '東京', '大阪'],
        'KR' => ['KR', 'Korea', 'Seoul', '韩国', '韓國', '首尔', '首爾'],
        'SG' => ['SG', 'Singapore', '新加坡', '狮城', '獅城'],
        'US' => ['US', 'USA', 'United States', 'America', '美国', '美國', '洛杉矶', '洛杉磯', '硅谷', '矽谷', '西雅图', '西雅圖', '纽约', '紐約', '圣何塞', '聖何塞', '达拉斯', '達拉斯'],
        'CA' => ['CA', 'Canada', 'Toronto', '加拿大', '多伦多', '多倫多'],
        'GB' => ['GB', 'UK', 'United Kingdom', 'Britain', 'London', '英国', '英國', '伦敦', '倫敦'],
        'DE' => ['DE', 'Germany', 'Frankfurt', '德国', '德國', '法兰克福', '法蘭克福'],
        'FR' => ['FR', 'France', 'Paris', '法国', '法國', '巴黎'],
        'NL' => ['NL', 'Netherlands', 'Amsterdam', '荷兰', '荷蘭', '阿姆斯特丹'],
        'AU' => ['AU', 'Australia', 'Sydney', '澳大利亚', '澳大利亞', '悉尼'],
        'IN' => ['IN', 'India', 'Mumbai', '印度', '孟买', '孟買'],
        'TH' => ['TH', 'Thailand', 'Bangkok', '泰国', '泰國', '曼谷'],
        'VN' => ['VN', 'Vietnam', '越南'],
        'PH' => ['PH', 'Philippines', 'Manila', '菲律宾', '菲律賓', '马尼拉', '馬尼拉'],
        'MY' => ['MY', 'Malaysia', 'Kuala Lumpur', '马来西亚', '馬來西亞', '吉隆坡'],
        'ID' => ['ID', 'Indonesia', 'Jakarta', '印度尼西亚', '印度尼西亞', '雅加达', '雅加達'],
        'RU' => ['RU', 'Russia', 'Moscow', '俄罗斯', '俄羅斯', '莫斯科'],
        'TR' => ['TR', 'Turkey', 'Istanbul', '土耳其', '伊斯坦布尔', '伊斯坦布爾'],
        'BR' => ['BR', 'Brazil', '巴西'],
        'AE' => ['AE', 'UAE', 'Dubai', '阿联酋', '阿聯酋', '迪拜'],
    ];

    /**
     * Scenario definitions shared by subscription generation and bootstrap.
     * `group` is the Clash proxy-group name; `domains` route to it.
     */
    public static function definitions(): array
    {
        $chatgpt = ['chatgpt.com', 'openai.com', 'oaistatic.com', 'oaiusercontent.com'];
        $claude = ['claude.ai', 'claude.com', 'anthropic.com'];
        $muse = ['meta.ai', 'ai.meta.com'];
        $gemini = ['gemini.google.com', 'generativelanguage.googleapis.com', 'aistudio.google.com'];
        return [
            ['key' => 'general', 'group' => null, 'ai' => false, 'domains' => []],
            ['key' => 'ai', 'group' => 'AI应用', 'ai' => true,
                'domains' => array_merge($chatgpt, $claude, $muse, $gemini)],
            ['key' => 'chatgpt', 'group' => 'ChatGPT', 'ai' => true, 'domains' => $chatgpt],
            ['key' => 'claude', 'group' => 'Claude', 'ai' => true, 'domains' => $claude],
            ['key' => 'muse', 'group' => 'Muse', 'ai' => true, 'domains' => $muse],
            ['key' => 'gemini', 'group' => 'Gemini', 'ai' => true, 'domains' => $gemini],
            ['key' => 'streaming', 'group' => '流媒体', 'ai' => false, 'domains' => [
                'youtube.com', 'youtu.be', 'googlevideo.com', 'ytimg.com',
                'netflix.com', 'nflxvideo.net', 'spotify.com', 'twitch.tv',
                'disneyplus.com', 'hbomax.com', 'primevideo.com', 'vimeo.com',
            ]],
            ['key' => 'social', 'group' => '社交通讯', 'ai' => false, 'domains' => [
                'x.com', 'twitter.com', 'twimg.com', 'facebook.com', 'fbcdn.net',
                'instagram.com', 'telegram.org', 'whatsapp.com', 'discord.com',
                'discord.gg', 'reddit.com', 'redd.it',
            ]],
            ['key' => 'work', 'group' => '开发办公', 'ai' => false, 'domains' => [
                'github.com', 'githubusercontent.com', 'gitlab.com',
                'stackoverflow.com', 'notion.so', 'slack.com', 'zoom.us',
                'figma.com',
            ]],
        ];
    }

    public static function bootstrapMetadata(): array
    {
        return array_map(fn (array $d) => [
            'key' => $d['key'],
            'group' => $d['group'],
            'ai' => $d['ai'],
            'excluded_regions' => $d['ai'] ? self::AI_EXCLUDED_REGIONS : ['CN'],
            'preferred_regions' => $d['ai'] ? self::AI_PREFERRED_REGIONS : [],
        ], self::definitions());
    }

    /** Normalised region code from field, then tags, then name; null if unknown. */
    public static function regionCode(?string $region, ?array $tags, string $name): ?string
    {
        if ($region !== null && trim($region) !== '') {
            $code = self::matchRegion(trim($region));
            if ($code !== null) {
                return $code;
            }
        }
        foreach ($tags ?? [] as $tag) {
            if (is_string($tag)
                && preg_match('/^(?:region|地区|地區)\s*[:：]\s*(.+)$/iu', trim($tag), $m)) {
                $code = self::matchRegion(trim($m[1]));
                if ($code !== null) {
                    return $code;
                }
            }
        }
        $haystacks = array_merge(array_filter($tags ?? [], 'is_string'), [$name]);
        foreach ($haystacks as $haystack) {
            $code = self::flagRegion($haystack);
            if ($code !== null) {
                return $code;
            }
        }
        // Excluded regions win over any other mention so an AI group never
        // picks up a Hong Kong / Macao / mainland exit by a stray keyword.
        foreach (array_keys(self::REGION_KEYWORDS) as $code) {
            foreach ($haystacks as $haystack) {
                if (self::matchesCode($code, $haystack)) {
                    return $code;
                }
            }
        }
        return null;
    }

    public static function eligible(?string $regionCode, bool $ai): bool
    {
        if ($ai) {
            return $regionCode !== null
                && !in_array($regionCode, self::AI_EXCLUDED_REGIONS, true);
        }
        return $regionCode !== 'CN';
    }

    /**
     * Adds hidden scenario groups (eligible nodes only) and prepends their
     * domain rules to a Clash/ClashMeta config. Existing template groups and
     * rules keep working; a group with no eligible node holds REJECT so AI
     * traffic fails closed instead of leaking through a blocked exit.
     */
    public static function applyToClashConfig(array $config, array $servers): array
    {
        $proxyNames = [];
        foreach ($config['proxies'] ?? [] as $proxy) {
            if (is_array($proxy) && !empty($proxy['name'])) {
                $proxyNames[(string) $proxy['name']] = true;
            }
        }
        $regionByName = [];
        foreach ($servers as $server) {
            if (!is_array($server) || empty($server['name'])) {
                continue;
            }
            $tags = is_array($server['tags'] ?? null) ? $server['tags'] : [];
            $regionByName[(string) $server['name']] = self::regionCode(
                isset($server['region']) ? (string) $server['region'] : null,
                $tags,
                (string) $server['name']
            );
        }

        $scenarioGroups = [];
        $scenarioRules = [];
        foreach (self::definitions() as $definition) {
            if ($definition['group'] === null) {
                continue;
            }
            $members = [];
            foreach (array_keys($proxyNames) as $name) {
                if (self::eligible($regionByName[$name] ?? null, (bool) $definition['ai'])) {
                    $members[] = $name;
                }
            }
            $scenarioGroups[] = [
                'name' => $definition['group'],
                'type' => 'select',
                'hidden' => true,
                'proxies' => $members ?: ['REJECT'],
            ];
            foreach ($definition['domains'] as $domain) {
                $scenarioRules[] = "DOMAIN-SUFFIX,{$domain},{$definition['group']}";
            }
        }

        $groupNames = array_column($scenarioGroups, 'name');
        $groups = array_values(array_filter(
            is_array($config['proxy-groups'] ?? null) ? $config['proxy-groups'] : [],
            fn ($group) => !is_array($group)
                || !in_array($group['name'] ?? null, $groupNames, true)
        ));
        $config['proxy-groups'] = array_merge($groups, $scenarioGroups);

        $rules = array_values(array_filter(
            is_array($config['rules'] ?? null) ? $config['rules'] : [],
            function ($rule) use ($groupNames) {
                if (!is_string($rule)) {
                    return true;
                }
                foreach ($groupNames as $groupName) {
                    if (str_ends_with($rule, ',' . $groupName)) {
                        return false;
                    }
                }
                return true;
            }
        ));
        $config['rules'] = array_merge($scenarioRules, $rules);
        return $config;
    }

    private static function matchRegion(string $value): ?string
    {
        $flag = self::flagRegion($value);
        if ($flag !== null) {
            return $flag;
        }
        foreach (array_keys(self::REGION_KEYWORDS) as $code) {
            if (self::matchesCode($code, $value)) {
                return $code;
            }
        }
        return null;
    }

    private static function matchesCode(string $code, string $haystack): bool
    {
        foreach (self::REGION_KEYWORDS[$code] as $keyword) {
            if (preg_match('/^[A-Z]{2,3}$/', $keyword)) {
                if (preg_match('/(?<![A-Za-z])' . $keyword . '(?![A-Za-z])/', $haystack)) {
                    return true;
                }
            } elseif (mb_stripos($haystack, $keyword) !== false) {
                return true;
            }
        }
        return false;
    }

    /** Regional-indicator flag emoji, e.g. the Hong Kong flag, to its code. */
    private static function flagRegion(string $value): ?string
    {
        if (!preg_match_all('/[\x{1F1E6}-\x{1F1FF}]/u', $value, $matches)) {
            return null;
        }
        $letters = $matches[0];
        if (count($letters) < 2) {
            return null;
        }
        $code = '';
        foreach (array_slice($letters, 0, 2) as $letter) {
            $code .= chr(ord('A') + mb_ord($letter) - 0x1F1E6);
        }
        return isset(self::REGION_KEYWORDS[$code]) ? $code : null;
    }
}
