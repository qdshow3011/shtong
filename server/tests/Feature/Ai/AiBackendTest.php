<?php

namespace Tests\Feature\Ai;

use App\Models\AiEntitlement;
use App\Models\AiKey;
use App\Models\AiModel;
use App\Models\AiUsage;
use App\Models\Order;
use App\Models\Plan;
use App\Models\User;
use App\Services\Ai\AiEntitlementService;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AiBackendTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('app.key', 'base64:' . base64_encode(str_repeat('a', 32)));
        config()->set('ai.openrouter_api_key', 'test-openrouter-key');
        config()->set('ai.cny_per_credit', 7.60);
        config()->set('ai.aliases', ['besthubs/fast' => 'openai/gpt-4o-mini', 'besthubs/balanced' => 'anthropic/claude-sonnet-4', 'besthubs/coding' => 'anthropic/claude-sonnet-4', 'besthubs/flagship' => 'openai/gpt-4o-mini']);
        $this->artisan('besthubs:seed-ai-plans')->assertExitCode(0);
        // 幂等：重复执行不产生重复套餐
        $this->artisan('besthubs:seed-ai-plans')->assertExitCode(0);
        $this->assertSame(15, Plan::whereNotNull('sku')->count());
        $this->makeModel('openai/gpt-4o-mini', 'chat');
        $this->makeModel('anthropic/claude-sonnet-4', 'chat');
        $this->makeModel('openai/text-embedding-3-small', 'embedding');
    }

    private function makeModel(string $id, string $kind): AiModel
    {
        return AiModel::create([
            'model_id' => $id,
            'name' => $id,
            'provider' => strstr($id, '/', true),
            'kind' => $kind,
            'context_length' => 128000,
            'prompt_price' => '0.00000015',
            'completion_price' => '0.0000006',
            'capabilities' => ['tools' => true, 'streaming' => $kind === 'chat'],
            'endpoints' => $kind === 'chat' ? ['chat/completions', 'responses', 'messages'] : ['embeddings'],
            'enabled' => true,
        ]);
    }

    private function makeUser(array $overrides = []): User
    {
        return User::create(array_merge([
            'email' => 'ai-' . uniqid() . '@example.com',
            'password' => 'fixture-password-hash',
            'uuid' => '44444444-4444-4444-8444-' . str_pad((string) random_int(0, 999999999999), 12, '0', STR_PAD_LEFT),
            'token' => str_repeat('t', 32),
            'balance' => 0,
        ], $overrides));
    }

    private function openOrder(User $user, string $sku, string $period = 'monthly'): Order
    {
        $plan = Plan::where('sku', $sku)->firstOrFail();
        $order = Order::create([
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'period' => $period,
            'trade_no' => 'T' . uniqid(),
            'total_amount' => (int) ($plan->prices[$period] * 100),
            'type' => Order::TYPE_NEW_PURCHASE,
            'status' => Order::STATUS_PROCESSING,
        ]);
        (new OrderService($order))->open();
        return $order->refresh();
    }

    public function test_seed_plan_values(): void
    {
        $vpn = Plan::where('sku', 'vpn-light')->firstOrFail();
        $this->assertSame('vpn', $vpn->product_type);
        $this->assertSame(100, (int) $vpn->transfer_enable);
        $this->assertSame(2, (int) $vpn->device_limit);
        $this->assertEquals(29, $vpn->prices['monthly']);

        $ai = Plan::where('sku', 'ai-standard')->firstOrFail();
        $this->assertSame(8000, (int) $ai->ai_quota_cents);
        $this->assertSame(5, (int) $ai->ai_key_limit);

        $combo = Plan::where('sku', 'combo-pro')->firstOrFail();
        $this->assertSame(1024, (int) $combo->transfer_enable);
        $this->assertSame(25000, (int) $combo->ai_quota_cents);
        $this->assertTrue((bool) $combo->show && (bool) $combo->sell);
    }

    public function test_ai_plan_does_not_overwrite_vpn_and_vpn_does_not_clear_ai(): void
    {
        $user = $this->makeUser();
        $this->openOrder($user, 'vpn-light');
        $user->refresh();
        $vpnPlanId = $user->plan_id;
        $transfer = $user->transfer_enable;
        $expiredAt = $user->expired_at;
        $this->assertSame(100 * 1073741824, (int) $transfer);

        $this->openOrder($user, 'ai-light');
        $user->refresh();
        $this->assertSame($vpnPlanId, $user->plan_id);
        $this->assertSame($transfer, $user->transfer_enable);
        $this->assertSame($expiredAt, $user->expired_at);
        $ent = AiEntitlement::where('user_id', $user->id)->firstOrFail();
        $this->assertSame(3000, (int) $ent->quota_cents);

        // 再买 VPN 单项，AI 权益保留
        $this->openOrder($user, 'vpn-standard');
        $ent->refresh();
        $this->assertSame(3000, (int) $ent->quota_cents);
        $this->assertGreaterThan(time(), $ent->period_end);
    }

    public function test_combo_grants_both_and_addons_only_touch_own_pool(): void
    {
        $user = $this->makeUser();
        $this->openOrder($user, 'combo-standard');
        $user->refresh();
        $this->assertSame(300 * 1073741824, (int) $user->transfer_enable);
        $this->assertSame(4, (int) $user->device_limit);
        $ent = AiEntitlement::where('user_id', $user->id)->firstOrFail();
        $this->assertSame(8000, (int) $ent->quota_cents);

        $transferBefore = $user->transfer_enable;
        $this->openOrder($user, 'ai-addon-20', 'onetime');
        $user->refresh();
        $ent->refresh();
        $this->assertSame($transferBefore, $user->transfer_enable);
        $this->assertSame(2000, (int) $ent->addon_cents);

        $this->openOrder($user, 'traffic-addon-50', 'onetime');
        $user->refresh();
        $ent->refresh();
        $this->assertSame($transferBefore + 50 * 1073741824, (int) $user->transfer_enable);
        $this->assertSame(2000, (int) $ent->addon_cents);
    }

    public function test_key_creation_hashes_and_disable_blocks_gateway(): void
    {
        $user = $this->makeUser();
        $this->openOrder($user, 'ai-light');
        $token = $user->createToken('fixture')->plainTextToken;

        $response = $this->withToken($token)->postJson('/api/v1/user/ai/keys', [
            'name' => 'Cursor',
            'sub_quota_cents' => 1000,
        ])->assertOk();
        $plain = $response->json('data.api_key');
        $this->assertStringStartsWith('bh-sk-', $plain);
        $key = AiKey::where('user_id', $user->id)->firstOrFail();
        $this->assertSame(hash('sha256', $plain), $key->key_hash);
        $this->assertStringNotContainsString($plain, json_encode($key->toPublicArray()));

        $this->withHeaders(['Authorization' => 'Bearer ' . $plain])
            ->getJson('/v1/models')->assertOk()->assertJsonPath('object', 'list');

        $this->withToken($token)->postJson("/api/v1/user/ai/keys/{$key->id}/disable")->assertOk();
        $this->withHeaders(['Authorization' => 'Bearer ' . $plain])
            ->getJson('/v1/models')->assertStatus(401);

        $this->withToken($token)->postJson("/api/v1/user/ai/keys/{$key->id}/enable")->assertOk();
        $this->withHeaders(['x-api-key' => $plain])
            ->getJson('/v1/models')->assertOk();

        $this->withToken($token)->postJson("/api/v1/user/ai/keys/{$key->id}/delete")->assertOk();
        $this->assertSame(0, AiKey::where('user_id', $user->id)->count());
    }

    private function makeKey(User $user, array $overrides = []): string
    {
        $plain = 'bh-sk-' . str_repeat('k', 48);
        AiKey::create(array_merge([
            'user_id' => $user->id,
            'name' => 'test-app',
            'key_hash' => AiKey::hashKey($plain),
            'key_prefix' => substr($plain, 0, 12),
            'enabled' => true,
            'used_period' => date('Y-m'),
        ], $overrides));
        return $plain;
    }

    public function test_chat_completions_settles_rmb_cost(): void
    {
        $user = $this->makeUser();
        $this->openOrder($user, 'ai-light'); // 3000 分
        $plain = $this->makeKey($user);
        Http::fake([
            'openrouter.ai/api/v1/chat/completions' => Http::response([
                'id' => 'gen-1',
                'choices' => [['message' => ['role' => 'assistant', 'content' => 'hi']]],
                'usage' => ['prompt_tokens' => 100, 'completion_tokens' => 50, 'cost' => 0.01],
            ], 200),
        ]);
        $this->withHeaders(['Authorization' => 'Bearer ' . $plain])
            ->postJson('/v1/chat/completions', [
                'model' => 'besthubs/fast',
                'messages' => [['role' => 'user', 'content' => 'hello']],
                'max_tokens' => 100,
            ])->assertOk()->assertJsonPath('choices.0.message.content', 'hi');

        // 0.01 credit * 7.60 元 * 100 = 7.6 分 -> 8 分
        $usage = AiUsage::where('user_id', $user->id)->firstOrFail();
        $this->assertSame('settled', $usage->status);
        $this->assertSame(8, (int) $usage->cost_cents);
        $this->assertSame(100, (int) $usage->prompt_tokens);
        $ent = AiEntitlement::where('user_id', $user->id)->firstOrFail();
        $this->assertSame(8, (int) $ent->used_cents);
        $this->assertSame(0, (int) $ent->reserved_cents);
    }

    public function test_responses_messages_embeddings_forward_and_settle(): void
    {
        $user = $this->makeUser();
        $this->openOrder($user, 'ai-pro');
        $plain = $this->makeKey($user);
        Http::fake([
            'openrouter.ai/api/v1/responses' => Http::response([
                'id' => 'resp-1', 'output' => [],
                'usage' => ['input_tokens' => 10, 'output_tokens' => 5, 'cost' => 0.002],
            ], 200),
            'openrouter.ai/api/v1/messages' => Http::response([
                'id' => 'msg-1', 'content' => [['type' => 'text', 'text' => 'hi']],
                'usage' => ['input_tokens' => 10, 'output_tokens' => 5, 'cost' => 0.003],
            ], 200),
            'openrouter.ai/api/v1/embeddings' => Http::response([
                'data' => [['embedding' => [0.1, 0.2]]],
                'usage' => ['prompt_tokens' => 8, 'cost' => 0.0001],
            ], 200),
        ]);
        $headers = ['Authorization' => 'Bearer ' . $plain];
        $this->withHeaders($headers)->postJson('/v1/responses', [
            'model' => 'openai/gpt-4o-mini', 'input' => 'hi', 'max_output_tokens' => 50,
        ])->assertOk();
        $this->withHeaders($headers)->postJson('/v1/messages', [
            'model' => 'anthropic/claude-sonnet-4', 'max_tokens' => 50,
            'messages' => [['role' => 'user', 'content' => 'hi']],
        ])->assertOk();
        $this->withHeaders($headers)->postJson('/v1/embeddings', [
            'model' => 'openai/text-embedding-3-small', 'input' => 'hi',
        ])->assertOk();

        $this->assertSame(3, AiUsage::where('user_id', $user->id)->where('status', 'settled')->count());
        $ent = AiEntitlement::where('user_id', $user->id)->firstOrFail();
        $this->assertSame(0, (int) $ent->reserved_cents);
        $this->assertGreaterThan(0, (int) $ent->used_cents);
    }

    public function test_upstream_failure_releases_reservation(): void
    {
        $user = $this->makeUser();
        $this->openOrder($user, 'ai-light');
        $plain = $this->makeKey($user);
        Http::fake([
            'openrouter.ai/*' => Http::response(['error' => ['message' => 'boom']], 500),
        ]);
        $this->withHeaders(['Authorization' => 'Bearer ' . $plain])
            ->postJson('/v1/chat/completions', [
                'model' => 'openai/gpt-4o-mini',
                'messages' => [['role' => 'user', 'content' => 'hello']],
                'max_tokens' => 100,
            ])->assertStatus(500);
        $ent = AiEntitlement::where('user_id', $user->id)->firstOrFail();
        $this->assertSame(0, (int) $ent->used_cents);
        $this->assertSame(0, (int) $ent->reserved_cents);
        $this->assertSame('failed', AiUsage::where('user_id', $user->id)->firstOrFail()->status);
    }

    public function test_insufficient_quota_returns_402(): void
    {
        $user = $this->makeUser();
        $plan = Plan::where('sku', 'ai-light')->firstOrFail();
        app(AiEntitlementService::class)->grantPlan($user, $plan, 1);
        AiEntitlement::where('user_id', $user->id)->update(['quota_cents' => 1, 'used_cents' => 1]);
        $plain = $this->makeKey($user);
        Http::fake(['openrouter.ai/*' => Http::response([], 200)]);
        $this->withHeaders(['Authorization' => 'Bearer ' . $plain])
            ->postJson('/v1/chat/completions', [
                'model' => 'openai/gpt-4o-mini',
                'messages' => [['role' => 'user', 'content' => 'hello']],
                'max_tokens' => 100,
            ])->assertStatus(402);
        Http::assertNothingSent();
    }

    public function test_streaming_settles_from_final_usage(): void
    {
        $user = $this->makeUser();
        $this->openOrder($user, 'ai-light');
        $plain = $this->makeKey($user);
        $sse = "data: {\"id\":\"gen-s\",\"choices\":[{\"delta\":{\"content\":\"hi\"}}]}\n\n"
            . "data: {\"id\":\"gen-s\",\"choices\":[],\"usage\":{\"prompt_tokens\":20,\"completion_tokens\":10,\"cost\":0.005}}\n\n"
            . "data: [DONE]\n\n";
        Http::fake([
            'openrouter.ai/api/v1/chat/completions' => Http::response($sse, 200, ['Content-Type' => 'text/event-stream']),
        ]);
        $response = $this->withHeaders(['Authorization' => 'Bearer ' . $plain])
            ->postJson('/v1/chat/completions', [
                'model' => 'openai/gpt-4o-mini',
                'messages' => [['role' => 'user', 'content' => 'hello']],
                'max_tokens' => 100,
                'stream' => true,
            ]);
        $response->assertOk();
        $this->assertStringContainsString('[DONE]', $response->streamedContent());
        $usage = AiUsage::where('user_id', $user->id)->firstOrFail();
        $this->assertSame('settled', $usage->status);
        // 0.005 * 7.60 * 100 = 3.8 -> 4 分
        $this->assertSame(4, (int) $usage->cost_cents);
        $this->assertSame(20, (int) $usage->prompt_tokens);
    }

    public function test_unconfigured_upstream_returns_503(): void
    {
        config()->set('ai.openrouter_api_key', null);
        $user = $this->makeUser();
        $this->openOrder($user, 'ai-light');
        $plain = $this->makeKey($user);
        $this->withHeaders(['Authorization' => 'Bearer ' . $plain])
            ->postJson('/v1/chat/completions', [
                'model' => 'openai/gpt-4o-mini',
                'messages' => [['role' => 'user', 'content' => 'hello']],
            ])->assertStatus(503);
    }

    public function test_overview_and_builtin_chat(): void
    {
        $user = $this->makeUser();
        $this->openOrder($user, 'combo-light');
        $token = $user->createToken('fixture')->plainTextToken;
        $this->withToken($token)->getJson('/api/v1/user/ai/overview')
            ->assertOk()
            ->assertJsonPath('data.entitlement.quota_cents', 3000)
            ->assertJsonPath('data.entitlement.available_cents', 3000)
            ->assertJsonPath('data.ai_base_url', config('ai.base_url'))
            ->assertJsonPath('data.models.0.prompt_price', '0.00000015')
            ->assertJsonPath('data.models.0.completion_price', '0.0000006');

        Http::fake([
            'openrouter.ai/*' => Http::response([
                'id' => 'gen-2',
                'choices' => [['message' => ['role' => 'assistant', 'content' => 'ok']]],
                'usage' => ['prompt_tokens' => 5, 'completion_tokens' => 5, 'cost' => 0.001],
            ], 200),
        ]);
        $this->withToken($token)->postJson('/api/v1/user/ai/chat', [
            'model' => 'openai/gpt-4o-mini',
            'messages' => [['role' => 'user', 'content' => 'hi']],
            'max_tokens' => 50,
        ])->assertOk()->assertJsonPath('choices.0.message.content', 'ok');
    }
}
