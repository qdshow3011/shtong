<?php

namespace Tests\Feature\User;

use App\Models\Plan;
use App\Models\Server;
use App\Models\ServerGroup;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClientSubscribeHeadersTest extends TestCase
{
    use RefreshDatabase;

    private ServerGroup $group;
    private Plan $plan;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('app.key', 'base64:' . base64_encode(str_repeat('a', 32)));
        $this->group = ServerGroup::forceCreate(['name' => 'fixture-group']);
        $this->plan = Plan::create([
            'group_id' => $this->group->id,
            'transfer_enable' => 100,
            'name' => 'Fixture Plan',
            'show' => true,
        ]);
    }

    public function test_clash_subscription_is_not_cached_and_suggests_hourly_refresh(): void
    {
        $user = User::create([
            'email' => 'fixture@example.com',
            'password' => 'fixture-password-hash',
            'uuid' => '44444444-4444-4444-8444-444444444444',
            'token' => str_repeat('a', 32),
            'group_id' => $this->group->id,
            'plan_id' => $this->plan->id,
            'transfer_enable' => 107374182400,
            'u' => 100,
            'd' => 200,
            'expired_at' => time() + 86400,
            'device_limit' => 2,
        ]);
        Server::create([
            'type' => 'vless',
            'name' => 'Fixture Node',
            'rate' => 1,
            'host' => 'fixture-host.example.com',
            'port' => '443',
            'server_port' => 443,
            'group_ids' => [(string) $this->group->id],
            'route_ids' => [],
            'tags' => [],
            'show' => true,
            'enabled' => true,
            'maintenance' => false,
            'sort' => 10,
            'protocol_settings' => ['password' => 'fixture-protocol-password', 'network' => 'tcp'],
        ]);

        $response = $this->get('/s/' . $user->token, ['User-Agent' => 'ClashMeta']);

        $response->assertOk();
        $this->assertStringContainsString(
            'no-store',
            $response->headers->get('cache-control')
        );
        $response->assertHeader('profile-update-interval', '1');
        $this->assertStringContainsString('Fixture Node', $response->getContent());
    }
}
