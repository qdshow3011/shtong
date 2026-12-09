<?php

namespace Tests\Feature\Admin;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UpstreamSubscriptionPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_shell_links_to_upstream_subscription_page(): void
    {
        $securePath = $this->securePath();

        $this->get('/' . $securePath)
            ->assertOk()
            ->assertSee('上游订阅导入')
            ->assertSee('/' . $securePath . '/upstream-subscription', false);
    }

    public function test_upstream_subscription_page_is_visible_and_uses_password_input(): void
    {
        $securePath = $this->securePath();

        $this->get('/' . $securePath . '/upstream-subscription')
            ->assertOk()
            ->assertSee('上游订阅导入')
            ->assertSee('粘贴订阅链接')
            ->assertSee('type="password"', false)
            ->assertSee('autocomplete="off"', false)
            ->assertSee('XBOARD_ACCESS_TOKEN', false)
            ->assertSee('本页不会自动跳转')
            ->assertDontSee('redirectToLogin', false)
            ->assertDontSee('setTimeout(redirectToLogin', false);
    }

    public function test_upstream_subscription_api_still_requires_admin_auth(): void
    {
        $securePath = $this->securePath();

        $this->postJson('/api/v2/' . $securePath . '/server/upstream-subscription/preview', [
            'url' => 'https://upstream.example.com/subscribe',
        ])->assertForbidden();
    }

    private function securePath(): string
    {
        return admin_setting('secure_path', admin_setting('frontend_admin_path', hash('crc32b', config('app.key'))));
    }
}
