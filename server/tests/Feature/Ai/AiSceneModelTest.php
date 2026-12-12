<?php

namespace Tests\Feature\Ai;

use App\Http\Controllers\V2\Admin\AiController;
use App\Models\AiModel;
use App\Services\Ai\AiSceneModelService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

class AiSceneModelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('app.key', 'base64:' . base64_encode(str_repeat('a', 32)));
        config()->set('ai.aliases', [
            'besthubs/fast' => 'openai/gpt-6-luna',
            'besthubs/balanced' => 'anthropic/claude-sonnet-5.5',
            'besthubs/coding' => 'anthropic/claude-sonnet-5.5',
            'besthubs/flagship' => 'openai/gpt-6.2-sol',
        ]);
        foreach ([
            ['openai/gpt-6.2-sol', true],
            ['openai/gpt-6-luna', true],
            ['anthropic/claude-sonnet-5.5', true],
            ['anthropic/claude-opus-5.5', false],
            ['google/gemini-4-neon', true],
        ] as [$id, $enabled]) {
            AiModel::create([
                'model_id' => $id,
                'name' => $id,
                'provider' => strstr($id, '/', true),
                'kind' => 'chat',
                'enabled' => $enabled,
                'sort' => 0,
            ]);
        }
    }

    public function test_resolved_expands_aliases_and_drops_unknown_or_disabled(): void
    {
        config()->set('ai.scene_models', [
            'ai.chatgpt' => ['openai/gpt-6.2-sol', 'openai/gpt-5-missing', 'besthubs/flagship'],
            'ai.claude' => ['anthropic/claude-opus-5.5', 'besthubs/balanced'],
            'ai.gemini' => ['google/gemini-4-neon'],
            'work' => ['besthubs/coding'],
            'task.coding' => ['besthubs/coding'],
        ]);
        $resolved = app(AiSceneModelService::class)->resolved();
        $this->assertSame(['openai/gpt-6.2-sol'], $resolved['ai.chatgpt']);
        $this->assertSame(['anthropic/claude-sonnet-5.5'], $resolved['ai.claude']);
        $this->assertSame(['google/gemini-4-neon'], $resolved['ai.gemini']);
        $this->assertSame(['anthropic/claude-sonnet-5.5'], $resolved['work']);
        $this->assertSame(['anthropic/claude-sonnet-5.5'], $resolved['task.coding']);
        $this->assertSame([], $resolved['streaming']);
        $this->assertCount(count(AiSceneModelService::SCENARIOS), $resolved);
    }

    public function test_resolved_falls_back_to_legacy_flat_keys(): void
    {
        config()->set('ai.scene_models', [
            'chatgpt' => ['openai/gpt-6.2-sol'],
            'gemini' => ['google/gemini-4-neon'],
        ]);
        $resolved = app(AiSceneModelService::class)->resolved();
        $this->assertSame(['openai/gpt-6.2-sol'], $resolved['ai.chatgpt']);
        $this->assertSame(['google/gemini-4-neon'], $resolved['ai.gemini']);
        $this->assertSame([], $resolved['ai.claude']);
    }

    public function test_save_config_persists_scene_models_as_decoded_array(): void
    {
        $controller = app(AiController::class);
        $response = $controller->saveConfig(Request::create('/', 'POST', [
            'scene_models' => [
                'ai.chatgpt' => ['openai/gpt-6.2-sol'],
                'chatgpt' => ['openai/gpt-6-luna'],
                'bogus-scenario' => ['openai/gpt-6-luna'],
            ],
        ]));
        $data = json_decode($response->getContent(), true)['data'] ?? [];
        $this->assertSame(['openai/gpt-6.2-sol'], $data['scene_models']['ai.chatgpt']);
        $this->assertArrayNotHasKey('chatgpt', $data['scene_models']);
        $this->assertArrayNotHasKey('bogus-scenario', $data['scene_models']);
        $this->assertSame(['openai/gpt-6.2-sol'], app(AiSceneModelService::class)->resolved()['ai.chatgpt']);
    }
}
