<?php

namespace Tests\Feature\Server;

use App\Http\Controllers\V2\Admin\Server\ManageController;
use App\Models\Server;
use App\Models\ServerGroup;
use App\Models\ServerLatencyLatest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

class ManageLatencyFieldsTest extends TestCase
{
    use RefreshDatabase;

    private ServerGroup $group;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('app.key', 'base64:' . base64_encode(str_repeat('a', 32)));
        // getAllServers() appends cache-backed accessors (last_check_at etc.);
        // no Redis is available locally, so use the array cache store.
        config()->set('cache.default', 'array');
        $this->group = ServerGroup::forceCreate(['name' => 'fixture-group']);
    }

    private function makeServer(array $overrides = []): Server
    {
        return Server::create(array_merge([
            'type' => 'trojan',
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
            'sort' => 10,
            'protocol_settings' => [],
        ], $overrides));
    }

    private function makeLatest(int $serverId, array $overrides = []): ServerLatencyLatest
    {
        return ServerLatencyLatest::forceCreate(array_merge([
            'server_id' => $serverId,
            'delay_ms' => 123,
            'status' => 'ok',
            'tested_at' => 1796800000,
            'consecutive_failures' => 0,
            'last_reported_by' => null,
            'auto_removed_at' => null,
            'auto_removed_reason' => null,
            'removed_group_ids' => null,
        ], $overrides));
    }

    private function nodes(): array
    {
        $response = (new ManageController)->getNodes(Request::create('/', 'GET'));
        return json_decode($response->getContent(), true)['data'] ?? [];
    }

    private function byId(array $nodes, int $id): array
    {
        foreach ($nodes as $node) {
            if ((int) $node['id'] === $id) {
                return $node;
            }
        }
        $this->fail("server {$id} missing from getNodes response");
    }

    public function test_get_nodes_includes_latency_fields_for_tested_servers(): void
    {
        $server = $this->makeServer(['name' => 'Tested Node']);
        $this->makeLatest($server->id, ['delay_ms' => 123, 'status' => 'ok', 'tested_at' => 1796800000]);

        $node = $this->byId($this->nodes(), $server->id);

        $this->assertSame(123, $node['latency_delay_ms']);
        $this->assertSame('ok', $node['latency_status']);
        $this->assertSame(1796800000, $node['latency_tested_at']);
        $this->assertSame(0, $node['latency_consecutive_failures']);
        $this->assertNull($node['latency_auto_removed_at']);
    }

    public function test_get_nodes_marks_untested_servers_as_never(): void
    {
        $server = $this->makeServer(['name' => 'Never Tested Node']);

        $node = $this->byId($this->nodes(), $server->id);

        $this->assertNull($node['latency_delay_ms']);
        $this->assertSame('never', $node['latency_status']);
        $this->assertNull($node['latency_tested_at']);
        $this->assertSame(0, $node['latency_consecutive_failures']);
        $this->assertNull($node['latency_auto_removed_at']);
    }

    public function test_get_nodes_includes_failure_streak_and_auto_removed_info(): void
    {
        $server = $this->makeServer(['name' => 'Dead Node']);
        $this->makeLatest($server->id, [
            'delay_ms' => null,
            'status' => 'timeout',
            'tested_at' => 1796800100,
            'consecutive_failures' => 3,
            'auto_removed_at' => 1796800200,
            'auto_removed_reason' => '连续 3 次延迟测试失败',
        ]);

        $node = $this->byId($this->nodes(), $server->id);

        $this->assertNull($node['latency_delay_ms']);
        $this->assertSame('timeout', $node['latency_status']);
        $this->assertSame(1796800100, $node['latency_tested_at']);
        $this->assertSame(3, $node['latency_consecutive_failures']);
        $this->assertSame(1796800200, $node['latency_auto_removed_at']);
    }

    public function test_get_nodes_keeps_existing_fields(): void
    {
        $server = $this->makeServer(['name' => 'Plain Node']);

        $node = $this->byId($this->nodes(), $server->id);

        $this->assertSame('Plain Node', $node['name']);
        $this->assertArrayHasKey('groups', $node);
        $this->assertArrayHasKey('parent', $node);
    }
}
