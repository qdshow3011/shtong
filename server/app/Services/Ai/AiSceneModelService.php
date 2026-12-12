<?php

namespace App\Services\Ai;

use App\Models\AiModel;

/**
 * 场景 -> 模型映射：把 config('ai.scene_models') 的优先列表（模型 ID 或
 * 稳定别名）解析为目录中实际启用的模型 ID，未命中/已停用的条目直接丢弃，
 * 不向客户端暴露不存在的模型。
 */
class AiSceneModelService
{
    public const SCENARIOS = [
        'general', 'streaming', 'social', 'work', 'ai',
        'ai.chatgpt', 'ai.claude', 'ai.muse', 'ai.gemini', 'ai.general',
        'task.chat', 'task.coding', 'task.translate', 'task.longform',
        'task.writing', 'task.review',
    ];

    /** 旧平铺场景 key 兼容：后台存量覆盖仍用旧 key 时，映射到新二级类 key */
    public const LEGACY_KEYS = [
        'chatgpt' => 'ai.chatgpt',
        'claude' => 'ai.claude',
        'muse' => 'ai.muse',
        'gemini' => 'ai.gemini',
    ];

    /** @return array<string, list<string>> 场景 key => 已解析的模型 ID 列表 */
    public function resolved(): array
    {
        $mapping = config('ai.scene_models', []);
        if (is_string($mapping)) {
            $mapping = json_decode($mapping, true) ?: [];
        }
        if (!is_array($mapping)) {
            $mapping = [];
        }
        $aliases = config('ai.aliases', []);
        if (is_string($aliases)) {
            $aliases = json_decode($aliases, true) ?: [];
        }
        if (!is_array($aliases)) {
            $aliases = [];
        }
        $enabled = AiModel::where('enabled', true)->pluck('model_id')->all();
        $enabled = array_flip(array_map('strval', $enabled));
        $resolved = [];
        foreach (self::SCENARIOS as $scenario) {
            $candidates = $mapping[$scenario] ?? [];
            if (!is_array($candidates) || $candidates === []) {
                $legacy = array_search($scenario, self::LEGACY_KEYS, true);
                $candidates = $legacy !== false && is_array($mapping[$legacy] ?? null)
                    ? $mapping[$legacy]
                    : [];
            }
            $ids = [];
            foreach ($candidates as $candidate) {
                if (!is_string($candidate) || $candidate === '') {
                    continue;
                }
                $id = $aliases[$candidate] ?? $candidate;
                if (!is_string($id) || $id === '' || !isset($enabled[$id])) {
                    continue;
                }
                if (!in_array($id, $ids, true)) {
                    $ids[] = $id;
                }
            }
            $resolved[$scenario] = $ids;
        }
        return $resolved;
    }
}
