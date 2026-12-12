<?php

namespace Tests\Feature\Ai;

use App\Http\Controllers\V2\Admin\AiController as AdminAiController;
use App\Models\AiChannel;
use App\Models\AiEntitlement;
use App\Models\AiKey;
use App\Models\AiModel;
use App\Models\AiQuotaLog;
use App\Models\AiRedeemCode;
use App\Models\AiUsage;
use App\Models\Order;
use App\Models\Plan;
use App\Models\User;
use App\Services\Ai\AiEntitlementService;
use App\Services\Ai\AiGatewayService;
use App\Services\OrderService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AiRound2Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('app.key', 'base64:' . base64_encode(str_repeat('a', 32)));
        config()->set('ai.openrouter_api_key', 'test-openrouter-key');
        config()->set('ai.cny_per_credit', 7.60);
        config()->set('ai.aliases', ['besthubs/fast' => 'openai/gpt-4o-mini']);
        $this->artisan('besthubs:seed-ai-plans')->assertExitCode(0);
        $this->makeModel('openai/gpt-4o-mini', 'chat');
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
            'capabilities' => ['tools' => true],
            'enabled' => true,
        ]);
    }

    private function makeUser(array $overrides = []): User
    {
        return User::create(array_merge([
            'email' => 'ai2-' . uniqid() . '@example.com',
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

    private function makeKey(User $user): string
    {
        $plain = 'bh-sk-' . str_repeat('k', 48);
        AiKey::create([
            'user_id' => $user->id,
            'name' => 'test-app',
            'key_hash' => AiKey::hashKey($plain),
            'key_prefix' => substr($plain, 0, 12),
            'enabled' => true,
            'used_period' => date('Y-m'),
        ]);
        return $plain;
    }

    private function admin(): AdminAiController
    {
        return app(AdminAiController::class);
    }

    private function data($response): array
    {
        return json_decode($response->getContent(), true)['data'] ?? [];
    }

    // (a) 用户侧兑换码：入账超额包、写日志、标记已用；二次兑换与过期被拒
    public function test_user_redeem_credits_addon_and_marks_code_used(): void
    {
        $user = $this->makeUser();
        $this->openOrder($user, 'ai-light');
        $token = $user->createToken('fixture')->plainTextToken;

        AiRedeemCode::create([
            'code' => 'BH-AI-TESTREDEEM1', 'amount_cents' => 500,
            'status' => 'active', 'batch' => 'BTEST1',
        ]);

        $resp = $this->withToken($token)->postJson('/api/v1/user/ai/redeem', ['code' => 'BH-AI-TESTREDEEM1']);
        $resp->assertOk()->assertJsonPath('data.amount_cents', 500);
        $ent = AiEntitlement::where('user_id', $user->id)->firstOrFail();
        $this->assertSame(500, (int) $ent->addon_cents);
        $code = AiRedeemCode::where('code', 'BH-AI-TESTREDEEM1')->firstOrFail();
        $this->assertSame('redeemed', $code->status);
        $this->assertSame($user->id, (int) $code->used_by);
        $this->assertNotNull($code->used_at);
        $log = AiQuotaLog::where('user_id', $user->id)->where('reason', 'ai_redeem:BH-AI-TESTREDEEM1')->firstOrFail();
        $this->assertSame(500, (int) $log->delta_cents);

        // 二次兑换同一张码：400
        $this->withToken($token)->postJson('/api/v1/user/ai/redeem', ['code' => 'BH-AI-TESTREDEEM1'])
            ->assertStatus(400);
        // 不存在的码：404
        $this->withToken($token)->postJson('/api/v1/user/ai/redeem', ['code' => 'BH-AI-NOSUCHCODE'])
            ->assertStatus(404);
        // 过期码：400
        AiRedeemCode::create([
            'code' => 'BH-AI-EXPIRED0001', 'amount_cents' => 100,
            'status' => 'active', 'expires_at' => time() - 60,
        ]);
        $this->withToken($token)->postJson('/api/v1/user/ai/redeem', ['code' => 'BH-AI-EXPIRED0001'])
            ->assertStatus(400);
        // 未登录见 test_user_redeem_requires_login（同测试内 withToken 会持续生效，无法清空）
    }

    // (a) 未登录兑换：用户中间件抛 ApiException 403
    public function test_user_redeem_requires_login(): void
    {
        $this->postJson('/api/v1/user/ai/redeem', ['code' => 'BH-AI-X'])
            ->assertStatus(403);
    }

    // (a) 管理端兑换码列表显示兑换人邮箱
    public function test_redeem_codes_list_shows_redeemer_email(): void
    {
        $user = $this->makeUser();
        $this->openOrder($user, 'ai-light');
        $token = $user->createToken('fixture')->plainTextToken;
        AiRedeemCode::create(['code' => 'BH-AI-LISTCHECK1', 'amount_cents' => 100, 'status' => 'active']);
        $this->withToken($token)->postJson('/api/v1/user/ai/redeem', ['code' => 'BH-AI-LISTCHECK1'])->assertOk();

        $list = $this->data($this->admin()->redeemCodes(Request::create('/', 'GET', ['status' => 'redeemed'])));
        $this->assertCount(1, $list['data']);
        $this->assertSame($user->email, $list['data'][0]['used_by_email']);
        $this->assertNotNull($list['data'][0]['used_at']);
    }

    // (b) 渠道备用密钥：只存密文、接口只回把数；连通测试逐把报结果
    public function test_channel_backup_keys_never_leak_and_test_reports_each_key(): void
    {
        $primary = 'sk-primary-test-key-aaa';
        $backup1 = 'sk-backup-one-test-key-bbb';
        $backup2 = 'sk-backup-two-test-key-ccc';
        $created = $this->data($this->admin()->createChannel(Request::create('/', 'POST', [
            'name' => 'Test Channel',
            'provider' => 'openrouter',
            'base_url' => 'https://chan.example/v1',
            'api_key' => $primary,
            'backup_keys' => [$backup1, $backup2],
        ])));
        $this->assertSame(2, $created['backup_keys_count']);
        $this->assertTrue($created['key_configured']);
        $this->assertStringNotContainsString($primary, json_encode($created));
        $this->assertStringNotContainsString($backup1, json_encode($created));
        $this->assertStringNotContainsString($backup2, json_encode($created));

        $channel = AiChannel::findOrFail($created['id']);
        $this->assertSame(2, count($channel->plainBackupKeys()));
        $this->assertSame([$primary, $backup1, $backup2], $channel->plainKeysInOrder());

        Http::fake([
            'chan.example/*' => Http::sequence()
                ->push(['error' => ['message' => 'bad key']], 401)
                ->push(['data' => ['key' => ['usage' => 1]]], 200)
                ->push(['data' => []], 200),
        ]);
        $result = $this->data($this->admin()->testChannel(Request::create('/', 'POST', ['id' => $channel->id])));
        $this->assertSame(3, $result['tested_keys']);
        $this->assertTrue($result['ok']);
        $this->assertSame('主密钥', $result['keys'][0]['label']);
        $this->assertFalse($result['keys'][0]['key_valid']);
        $this->assertSame('备用密钥1', $result['keys'][1]['label']);
        $this->assertTrue($result['keys'][1]['ok']);
        $this->assertTrue($result['keys'][1]['key_valid']);
        $this->assertStringNotContainsString($primary, json_encode($result));
        $this->assertStringNotContainsString($backup1, json_encode($result));

        // 清除备用密钥后把数为 0
        $updated = $this->data($this->admin()->updateChannel(Request::create('/', 'POST', [
            'id' => $channel->id, 'clear_backup_keys' => true,
        ])));
        $this->assertSame(0, $updated['backup_keys_count']);
        $this->assertTrue($updated['key_configured']);
    }

    // (b) 网关故障转移：主密钥 401 后用备用密钥成功
    public function test_gateway_failover_uses_backup_key_when_primary_401(): void
    {
        $user = $this->makeUser();
        $this->openOrder($user, 'ai-light');
        $plain = $this->makeKey($user);

        $channel = new AiChannel([
            'name' => 'Failover Channel', 'provider' => 'openrouter',
            'base_url' => 'https://chan.example/v1', 'enabled' => true, 'is_default' => true, 'sort' => 0,
        ]);
        $channel->setPlainKey('sk-failover-primary');
        $channel->setPlainBackupKeys(['sk-failover-backup']);
        $channel->save();
        AiModel::where('model_id', 'openai/gpt-4o-mini')->update(['channel_id' => $channel->id]);

        // 候选密钥按序为两把（只断言把数，不比较密钥值）
        $candidates = app(AiGatewayService::class)->upstreamCandidates(AiModel::where('model_id', 'openai/gpt-4o-mini')->first());
        $this->assertSame('https://chan.example/v1', $candidates['base_url']);
        $this->assertCount(2, $candidates['keys']);

        Http::fake([
            'chan.example/*' => Http::sequence()
                ->push(['error' => ['message' => 'invalid key']], 401)
                ->push([
                    'id' => 'gen-failover',
                    'choices' => [['message' => ['role' => 'assistant', 'content' => 'ok']]],
                    'usage' => ['prompt_tokens' => 10, 'completion_tokens' => 5],
                ], 200),
        ]);
        $this->withHeaders(['Authorization' => 'Bearer ' . $plain])
            ->postJson('/v1/chat/completions', [
                'model' => 'openai/gpt-4o-mini',
                'messages' => [['role' => 'user', 'content' => 'hi']],
                'max_tokens' => 10,
            ])->assertOk()->assertJsonPath('choices.0.message.content', 'ok');

        Http::assertSentCount(2);
        $usage = AiUsage::where('user_id', $user->id)->firstOrFail();
        $this->assertSame('settled', $usage->status);
    }

    // (c) 模型计费倍率：按 token 单价自算时乘倍率结算
    public function test_model_multiplier_scales_settled_cost(): void
    {
        $user = $this->makeUser();
        $this->openOrder($user, 'ai-light');
        $plain = $this->makeKey($user);
        AiModel::where('model_id', 'openai/gpt-4o-mini')->update([
            'prompt_multiplier' => 2, 'completion_multiplier' => 2,
        ]);

        Http::fake([
            'openrouter.ai/*' => Http::response([
                'id' => 'gen-mult',
                'choices' => [['message' => ['role' => 'assistant', 'content' => 'ok']]],
                // 无 cost 字段：按单价自算。100000*1.5e-7 + 50000*6e-7 = 0.045 credits
                // 倍率 2 -> 0.09 * 7.60 * 100 = 68.4 -> 69 分；倍率 1 则为 35 分
                'usage' => ['prompt_tokens' => 100000, 'completion_tokens' => 50000],
            ], 200),
        ]);
        $this->withHeaders(['Authorization' => 'Bearer ' . $plain])
            ->postJson('/v1/chat/completions', [
                'model' => 'openai/gpt-4o-mini',
                'messages' => [['role' => 'user', 'content' => 'hi']],
                'max_tokens' => 10,
            ])->assertOk();
        $usage = AiUsage::where('user_id', $user->id)->firstOrFail();
        $this->assertSame(69, (int) $usage->cost_cents);

        // 管理端模型接口返回倍率
        $list = $this->data($this->admin()->models());
        $this->assertSame(2.0, (float) $list['models'][0]['prompt_multiplier']);
        $this->assertSame(2.0, (float) $list['models'][0]['completion_multiplier']);
    }

    // (d) 权益停用拦截网关、重置清零已用并写审计
    public function test_entitlement_toggle_blocks_gateway_and_reset_zeroes_usage(): void
    {
        $user = $this->makeUser();
        $this->openOrder($user, 'ai-light');
        $plain = $this->makeKey($user);
        AiEntitlement::where('user_id', $user->id)->update(['used_cents' => 500]);

        $disabled = $this->data($this->admin()->toggleEntitlement(Request::create('/', 'POST', [
            'user_id' => $user->id, 'enabled' => false,
        ])));
        $this->assertFalse($disabled['active']);
        $this->assertSame('disabled', $disabled['status']);
        $this->assertTrue(AiQuotaLog::where('user_id', $user->id)->where('reason', 'admin_disable_ai')->exists());

        Http::fake(['openrouter.ai/*' => Http::response([], 200)]);
        $this->withHeaders(['Authorization' => 'Bearer ' . $plain])
            ->postJson('/v1/chat/completions', [
                'model' => 'openai/gpt-4o-mini',
                'messages' => [['role' => 'user', 'content' => 'hi']],
                'max_tokens' => 10,
            ])->assertStatus(402);
        Http::assertNothingSent();

        $enabled = $this->data($this->admin()->toggleEntitlement(Request::create('/', 'POST', [
            'user_id' => $user->id, 'enabled' => true,
        ])));
        $this->assertTrue($enabled['active']);

        $reset = $this->data($this->admin()->resetEntitlementUsage(Request::create('/', 'POST', [
            'user_id' => $user->id,
        ])));
        $this->assertSame(0, (int) $reset['used_cny_cents']);
        $this->assertSame(0, (int) AiEntitlement::where('user_id', $user->id)->value('used_cents'));
        $this->assertTrue(AiQuotaLog::where('user_id', $user->id)->where('reason', 'admin_reset_usage:500')->exists());
    }

    // (e) 虚拟密钥本月用量统计（只计本月已结算）
    public function test_admin_keys_monthly_stats(): void
    {
        $user = $this->makeUser();
        $this->openOrder($user, 'ai-light');
        $plain = $this->makeKey($user);
        $key = AiKey::where('user_id', $user->id)->firstOrFail();

        AiUsage::create([
            'user_id' => $user->id, 'ai_key_id' => $key->id, 'model_id' => 'openai/gpt-4o-mini',
            'endpoint' => 'chat', 'prompt_tokens' => 10, 'completion_tokens' => 5,
            'cost_cents' => 10, 'status' => 'settled',
        ]);
        AiUsage::create([
            'user_id' => $user->id, 'ai_key_id' => $key->id, 'model_id' => 'openai/gpt-4o-mini',
            'endpoint' => 'chat', 'prompt_tokens' => 20, 'completion_tokens' => 5,
            'cost_cents' => 20, 'status' => 'settled',
        ]);
        AiUsage::create([
            'user_id' => $user->id, 'ai_key_id' => $key->id, 'model_id' => 'openai/gpt-4o-mini',
            'endpoint' => 'chat', 'prompt_tokens' => 99, 'completion_tokens' => 99,
            'cost_cents' => 999, 'status' => 'settled',
            'created_at' => Carbon::now()->subMonth()->startOfMonth(),
            'updated_at' => Carbon::now()->subMonth()->startOfMonth(),
        ]);

        $list = $this->data($this->admin()->adminKeys(Request::create('/', 'GET', ['user_id' => $user->id])));
        $this->assertCount(1, $list['data']);
        $this->assertSame(2, (int) $list['data'][0]['month_requests']);
        $this->assertSame(30, (int) $list['data'][0]['month_cost_cents']);
        $this->assertStringNotContainsString($plain, json_encode($list['data'][0]));
    }
}
