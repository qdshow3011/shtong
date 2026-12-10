<?php

namespace App\Console\Commands;

use App\Models\Plan;
use App\Models\ServerGroup;
use Illuminate\Console\Command;

/**
 * 幂等创建/更新 BestHubs 套餐：VPN单项3档、AI单项3档、组合3档、AI超额包3档、流量超额包3档。
 * 价格按设计稿（人民币元，prices 以元存储）；流量超额包设计稿未定价，暂按 15/25/99 元。
 */
class SeedAiPlans extends Command
{
    protected $signature = 'besthubs:seed-ai-plans';

    protected $description = '创建/更新 VPN单项、AI单项、组合及超额包套餐（幂等）';

    public function handle(): int
    {
        $groupId = ServerGroup::query()->orderBy('id')->value('id');
        if (!$groupId) {
            $group = new ServerGroup();
            $group->name = 'BestHubs';
            $group->save();
            $groupId = $group->id;
        }

        $plans = [
            // VPN 单项：月费 / 流量GB / 设备数
            ['sku' => 'vpn-light', 'name' => 'VPN轻量版', 'product_type' => 'vpn', 'price' => 29, 'period' => 'monthly', 'transfer_enable' => 100, 'device_limit' => 2, 'group_id' => $groupId],
            ['sku' => 'vpn-standard', 'name' => 'VPN标准版', 'product_type' => 'vpn', 'price' => 59, 'period' => 'monthly', 'transfer_enable' => 300, 'device_limit' => 4, 'group_id' => $groupId],
            ['sku' => 'vpn-pro', 'name' => 'VPN专业版', 'product_type' => 'vpn', 'price' => 119, 'period' => 'monthly', 'transfer_enable' => 1024, 'device_limit' => 8, 'group_id' => $groupId],
            // AI 单项：月费 / AI额度分 / 密钥数
            ['sku' => 'ai-light', 'name' => 'AI轻量版', 'product_type' => 'ai', 'price' => 39, 'period' => 'monthly', 'ai_quota_cents' => 3000, 'ai_key_limit' => 2, 'ai_concurrency' => 2, 'ai_rpm' => 20],
            ['sku' => 'ai-standard', 'name' => 'AI标准版', 'product_type' => 'ai', 'price' => 99, 'period' => 'monthly', 'ai_quota_cents' => 8000, 'ai_key_limit' => 5, 'ai_concurrency' => 5, 'ai_rpm' => 60],
            ['sku' => 'ai-pro', 'name' => 'AI专业版', 'product_type' => 'ai', 'price' => 299, 'period' => 'monthly', 'ai_quota_cents' => 25000, 'ai_key_limit' => 10, 'ai_concurrency' => 10, 'ai_rpm' => 120],
            // 组合
            ['sku' => 'combo-light', 'name' => '组合轻量版', 'product_type' => 'combo', 'price' => 59, 'period' => 'monthly', 'transfer_enable' => 100, 'device_limit' => 2, 'group_id' => $groupId, 'ai_quota_cents' => 3000, 'ai_key_limit' => 2, 'ai_concurrency' => 2, 'ai_rpm' => 20],
            ['sku' => 'combo-standard', 'name' => '组合标准版', 'product_type' => 'combo', 'price' => 139, 'period' => 'monthly', 'transfer_enable' => 300, 'device_limit' => 4, 'group_id' => $groupId, 'ai_quota_cents' => 8000, 'ai_key_limit' => 5, 'ai_concurrency' => 5, 'ai_rpm' => 60],
            ['sku' => 'combo-pro', 'name' => '组合专业版', 'product_type' => 'combo', 'price' => 379, 'period' => 'monthly', 'transfer_enable' => 1024, 'device_limit' => 8, 'group_id' => $groupId, 'ai_quota_cents' => 25000, 'ai_key_limit' => 10, 'ai_concurrency' => 10, 'ai_rpm' => 120],
            // AI 超额包（一次性，额度保留到次月底）
            ['sku' => 'ai-addon-20', 'name' => 'AI超额包20元', 'product_type' => 'ai_addon', 'price' => 20, 'period' => 'onetime', 'ai_quota_cents' => 2000],
            ['sku' => 'ai-addon-50', 'name' => 'AI超额包50元', 'product_type' => 'ai_addon', 'price' => 50, 'period' => 'onetime', 'ai_quota_cents' => 5000],
            ['sku' => 'ai-addon-100', 'name' => 'AI超额包100元', 'product_type' => 'ai_addon', 'price' => 100, 'period' => 'onetime', 'ai_quota_cents' => 10000],
            // 流量超额包（一次性）
            ['sku' => 'traffic-addon-50', 'name' => '流量超额包50GB', 'product_type' => 'traffic_addon', 'price' => 15, 'period' => 'onetime', 'addon_traffic_gb' => 50],
            ['sku' => 'traffic-addon-100', 'name' => '流量超额包100GB', 'product_type' => 'traffic_addon', 'price' => 25, 'period' => 'onetime', 'addon_traffic_gb' => 100],
            ['sku' => 'traffic-addon-500', 'name' => '流量超额包500GB', 'product_type' => 'traffic_addon', 'price' => 99, 'period' => 'onetime', 'addon_traffic_gb' => 500],
        ];

        $sort = 0;
        foreach ($plans as $def) {
            $plan = Plan::where('sku', $def['sku'])->first() ?? new Plan();
            $plan->fill([
                'sku' => $def['sku'],
                'name' => $def['name'],
                'product_type' => $def['product_type'],
                'group_id' => $def['group_id'] ?? $groupId, // v2_plan.group_id 非空；AI/超额包开通时不写用户 group
                'transfer_enable' => $def['transfer_enable'] ?? 0,
                'device_limit' => $def['device_limit'] ?? null,
                'ai_quota_cents' => $def['ai_quota_cents'] ?? 0,
                'ai_key_limit' => $def['ai_key_limit'] ?? null,
                'ai_concurrency' => $def['ai_concurrency'] ?? null,
                'ai_rpm' => $def['ai_rpm'] ?? null,
                'addon_traffic_gb' => $def['addon_traffic_gb'] ?? 0,
                'prices' => [$def['period'] => $def['price']],
                'show' => true,
                'sell' => true,
                'renew' => true,
                'sort' => $sort++,
                'content' => $def['name'],
            ]);
            $plan->save();
            $this->info("套餐已就绪：{$def['name']}（{$def['sku']}）");
        }
        return self::SUCCESS;
    }
}
