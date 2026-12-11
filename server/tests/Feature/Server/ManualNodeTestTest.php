<?php

namespace Tests\Feature\Server;

use App\Http\Controllers\V2\Admin\Server\LatencyController;
use App\Models\Server;
use App\Models\ServerGroup;
use App\Models\ServerLatencyLatest;
use App\Models\ServerLatencyReport;
use App\Models\User;
use App\Services\ServerConnectivityTest;
use App\Services\ServerLatencyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

class ManualNodeTestTest extends TestCase
{
    use RefreshDatabase;

    private ServerGroup $group;

    /** @var resource[] */
    private array $servers = [];

    private string $tmpDir;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('app.key', 'base64:' . base64_encode(str_repeat('a', 32)));
        config()->set('cache.default', 'array');
        $this->group = ServerGroup::forceCreate(['name' => 'fixture-group']);
        $this->tmpDir = sys_get_temp_dir() . '/mg-manual-test-' . uniqid();
        mkdir($this->tmpDir);
    }

    protected function tearDown(): void
    {
        foreach ($this->servers as $server) {
            @fclose($server);
        }
        foreach (glob($this->tmpDir . '/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->tmpDir);
        parent::tearDown();
    }

    private function makeServer(array $overrides = []): Server
    {
        return Server::create(array_merge([
            'type' => 'trojan',
            'name' => 'Fixture Node',
            'rate' => 1,
            'host' => '127.0.0.1',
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

    /** Start a listening plain-TCP socket on 127.0.0.1, return its port. */
    private function listenTcp(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr, STREAM_SERVER_BIND | STREAM_SERVER_LISTEN);
        $this->assertNotFalse($socket, $errstr);
        $this->servers[] = $socket;
        $name = stream_socket_get_name($socket, false);

        return (int) substr(strrchr($name, ':'), 1);
    }

    private function probe(): ServerConnectivityTest
    {
        return app(ServerConnectivityTest::class);
    }

    public function test_probe_plain_tcp_ok(): void
    {
        $port = $this->listenTcp();
        $server = $this->makeServer(['type' => 'socks', 'port' => (string) $port, 'server_port' => $port]);

        $result = $this->probe()->probe($server);

        $this->assertSame('ok', $result['status']);
        $this->assertSame('tcp', $result['method']);
        $this->assertIsInt($result['delay_ms']);
        $this->assertGreaterThanOrEqual(0, $result['delay_ms']);
    }

    public function test_probe_tcp_refused_is_failed_with_reason(): void
    {
        $port = $this->listenTcp();
        // Close the listener: the port is now refused.
        $socket = array_pop($this->servers);
        fclose($socket);

        $server = $this->makeServer(['type' => 'socks', 'port' => (string) $port, 'server_port' => $port]);

        $result = $this->probe()->probe($server);

        $this->assertSame('failed', $result['status']);
        $this->assertNull($result['delay_ms']);
        $this->assertStringContainsString('拒绝', $result['detail']);
    }

    public function test_probe_dns_failure_is_failed_with_reason(): void
    {
        // 'a..b' is syntactically unresolvable, so the test does not depend
        // on the sandbox resolver (which answers every name).
        $server = $this->makeServer(['type' => 'socks', 'host' => 'a..b', 'port' => '443']);

        $result = $this->probe()->probe($server);

        $this->assertSame('failed', $result['status']);
        $this->assertStringContainsString('解析失败', $result['detail']);
    }

    public function test_probe_tls_handshake_ok_against_local_tls_server(): void
    {
        $cert = $this->tmpDir . '/cert.pem';
        $key = $this->tmpDir . '/key.pem';
        exec('openssl req -x509 -newkey rsa:2048 -keyout ' . escapeshellarg($key)
            . ' -out ' . escapeshellarg($cert) . ' -days 1 -nodes -subj "/CN=127.0.0.1" 2>/dev/null', $out, $code);
        $this->assertSame(0, $code, 'openssl self-signed cert generation failed');

        $context = stream_context_create(['ssl' => [
            'local_cert' => $cert,
            'local_pk' => $key,
            'allow_self_signed' => true,
            'verify_peer' => false,
        ]]);
        $listener = stream_socket_server('tls://127.0.0.1:0', $errno, $errstr,
            STREAM_SERVER_BIND | STREAM_SERVER_LISTEN, $context);
        $this->assertNotFalse($listener, $errstr);
        $this->servers[] = $listener;
        $name = stream_socket_get_name($listener, false);
        $port = (int) substr(strrchr($name, ':'), 1);

        $pid = pcntl_fork();
        $this->assertNotSame(-1, $pid);
        if ($pid === 0) {
            // Child: accept one connection and complete the handshake.
            $conn = @stream_socket_accept($listener, 5);
            if ($conn) {
                @stream_socket_enable_crypto($conn, true, STREAM_CRYPTO_METHOD_TLS_SERVER);
                sleep(1);
                fclose($conn);
            }
            exit(0);
        }

        try {
            $server = $this->makeServer(['type' => 'trojan', 'port' => (string) $port, 'server_port' => $port]);
            $result = $this->probe()->probe($server);
        } finally {
            pcntl_waitpid($pid, $status);
        }

        $this->assertSame('ok', $result['status']);
        $this->assertSame('tcp+tls', $result['method']);
        $this->assertIsInt($result['delay_ms']);
    }

    public function test_probe_tls_handshake_fails_against_plain_tcp_server(): void
    {
        $port = $this->listenTcp();
        $server = $this->makeServer(['type' => 'trojan', 'port' => (string) $port, 'server_port' => $port]);

        $started = microtime(true);
        $result = $this->probe()->probe($server, 3);
        $elapsed = microtime(true) - $started;

        $this->assertSame('failed', $result['status']);
        $this->assertStringContainsString('TLS', $result['detail']);
        $this->assertLessThan(6, $elapsed, 'probe must respect the time cap');
    }

    public function test_manual_success_resets_streak_and_stores_manual_source(): void
    {
        $server = $this->makeServer();
        ServerLatencyLatest::forceCreate([
            'server_id' => $server->id,
            'delay_ms' => null,
            'status' => 'timeout',
            'tested_at' => time() - 100,
            'consecutive_failures' => 2,
            'last_reported_by' => null,
            'auto_removed_at' => null,
            'auto_removed_reason' => null,
            'removed_group_ids' => null,
        ]);

        $stored = app(ServerLatencyService::class)->recordManual($server, [
            'status' => 'ok',
            'delay_ms' => 88,
            'detail' => 'TCP 建连 + TLS 握手成功',
            'method' => 'tcp+tls',
        ], 0);

        $this->assertSame('ok', $stored['status']);
        $this->assertSame('manual', $stored['source']);
        $this->assertFalse($stored['auto_removed']);
        $this->assertSame(0, $stored['consecutive_failures']);

        $report = ServerLatencyReport::where('server_id', $server->id)->first();
        $this->assertNotNull($report);
        $this->assertSame('manual', $report->source);
        $this->assertSame('TCP 建连 + TLS 握手成功', $report->detail);
        $this->assertSame('manual', ServerLatencyLatest::find($server->id)->source);
    }

    public function test_manual_failure_is_stored_but_does_not_advance_streak(): void
    {
        $server = $this->makeServer();
        ServerLatencyLatest::forceCreate([
            'server_id' => $server->id,
            'delay_ms' => null,
            'status' => 'timeout',
            'tested_at' => time() - 100,
            'consecutive_failures' => 2,
            'last_reported_by' => null,
            'auto_removed_at' => null,
            'auto_removed_reason' => null,
            'removed_group_ids' => null,
        ]);

        $stored = app(ServerLatencyService::class)->recordManual($server, [
            'status' => 'failed',
            'delay_ms' => null,
            'detail' => '连接被拒绝',
            'method' => 'tcp',
        ], 0);

        $this->assertSame('failed', $stored['status']);
        $this->assertSame(2, $stored['consecutive_failures']);
        $this->assertFalse($stored['auto_removed']);
        // Group membership untouched: a lone manual failure never auto-removes.
        $this->assertSame([(string) $this->group->id], $server->refresh()->group_ids);
        $this->assertSame(1, ServerLatencyReport::where('server_id', $server->id)->count());
        $this->assertSame('连接被拒绝', ServerLatencyReport::where('server_id', $server->id)->first()->detail);
    }

    public function test_history_filters_by_source_and_status(): void
    {
        $server = $this->makeServer();
        $service = app(ServerLatencyService::class);
        $service->recordManual($server, ['status' => 'failed', 'delay_ms' => null, 'detail' => '连接被拒绝', 'method' => 'tcp'], 0);
        $service->recordManual($server, ['status' => 'ok', 'delay_ms' => 42, 'detail' => 'TCP 建连 + TLS 握手成功', 'method' => 'tcp+tls'], 0);

        $controller = app(LatencyController::class);
        $all = $this->data($controller->history(Request::create('/', 'GET')));
        $this->assertSame(2, $all['total']);

        $manual = $this->data($controller->history(Request::create('/', 'GET', ['source' => 'manual'])));
        $this->assertSame(2, $manual['total']);

        $client = $this->data($controller->history(Request::create('/', 'GET', ['source' => 'client'])));
        $this->assertSame(0, $client['total']);

        $failed = $this->data($controller->history(Request::create('/', 'GET', ['status' => 'failed'])));
        $this->assertSame(1, $failed['total']);
        $this->assertSame('连接被拒绝', $failed['data'][0]['detail']);
        $this->assertSame('manual', $failed['data'][0]['source']);

        $bad = $controller->history(Request::create('/', 'GET', ['source' => 'nope']));
        $this->assertSame('fail', json_decode($bad->getContent(), true)['status']);
    }

    private function testUrl(): string
    {
        // The admin prefix is computed from the app key at boot time, so
        // read the registered route instead of recomputing it.
        $route = collect(\Illuminate\Support\Facades\Route::getRoutes())
            ->first(fn ($r) => str_ends_with($r->uri(), 'server/latency/test'));
        $this->assertNotNull($route, 'manual test route is not registered');

        return '/' . $route->uri();
    }

    public function test_manual_test_endpoint_requires_admin_auth(): void
    {
        $server = $this->makeServer();
        $this->postJson($this->testUrl(), ['server_id' => $server->id])
            ->assertForbidden();
        $this->assertSame(0, ServerLatencyReport::count());
    }

    public function test_manual_test_endpoint_stores_result_for_admin(): void
    {
        $port = $this->listenTcp();
        $server = $this->makeServer(['type' => 'socks', 'port' => (string) $port, 'server_port' => $port]);
        $admin = $this->makeAdmin();

        $this->withToken($admin->createToken('fixture')->plainTextToken)
            ->postJson($this->testUrl(), ['server_id' => $server->id])
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.status', 'ok')
            ->assertJsonPath('data.source', 'manual');

        $this->assertSame(1, ServerLatencyReport::where('server_id', $server->id)->count());
        $this->assertSame('manual', ServerLatencyReport::where('server_id', $server->id)->first()->source);
    }

    private function makeAdmin(): User
    {
        return User::create([
            'email' => 'admin-' . uniqid() . '@example.com',
            'password' => 'fixture-password-hash',
            'uuid' => '55555555-5555-5555-8555-' . str_pad((string) random_int(0, 999999999999), 12, '0', STR_PAD_LEFT),
            'token' => str_repeat('a', 32),
            'group_id' => $this->group->id,
            'transfer_enable' => 107374182400,
            'u' => 0,
            'd' => 0,
            'expired_at' => time() + 86400,
            'balance' => 0,
            'is_admin' => 1,
        ]);
    }

    private function data($response): array
    {
        return json_decode($response->getContent(), true)['data'] ?? [];
    }
}
