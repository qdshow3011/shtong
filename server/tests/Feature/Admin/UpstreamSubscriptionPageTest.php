<?php

namespace Tests\Feature\Admin;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UpstreamSubscriptionPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_shell_injects_upstream_subscription_into_node_management_submenu(): void
    {
        $securePath = $this->securePath();

        $this->get('/' . $securePath)
            ->assertOk()
            // 入口注入左侧“节点管理”子菜单：以 /server/manage 链接定位并克隆同级项
            ->assertSee('上游订阅导入')
            ->assertSee('data-shtong-upstream-menu', false)
            ->assertSee('a[href*="/server/manage"]', false)
            ->assertSee('/upstream-subscription', false)
            // 点击后嵌入框架右侧内容区：hash 路由 + 模板克隆进 main#content，不整页跳转
            ->assertSee('#/server/upstream-subscription', false)
            ->assertSee('shtong-upstream-template', false)
            ->assertSee('data-shtong-upstream-embed', false)
            ->assertSee("document.getElementById('content')", false)
            ->assertSee('__shtongUpstreamInit', false)
            // 不再有右下角浮动按钮入口
            ->assertDontSee('position:fixed;right:18px;bottom:18px', false)
            ->assertDontSee('border-radius:999px', false);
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
