<?php

namespace Tests\Feature\UpstreamSubscription;

use App\Models\Server;
use App\Models\ServerGroup;
use App\Models\UpstreamSubscription;
use App\Services\ServerService;
use App\Models\User;
use App\Services\UpstreamSubscription\UpstreamNodeParser;
use App\Services\UpstreamSubscription\UpstreamSubscriptionImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UpstreamSubscriptionImporterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('app.key', 'base64:' . base64_encode(str_repeat('a', 32)));
    }

    public function test_import_dedupes_updates_and_does_not_delete_missing_by_default(): void
    {
        $group = ServerGroup::create(['name' => 'fixture-group']);
        $source = $this->makeSource($group->id);
        $parser = new UpstreamNodeParser();
        $importer = app(UpstreamSubscriptionImporter::class);

        $first = $parser->parse($this->yaml('Fixture Node', 'fixture-password'));
        $result = $importer->importParsed($source, $first);
        $this->assertSame(1, $result['created']);
        $this->assertSame(0, $result['updated']);

        $server = Server::firstOrFail();
        $server->update(['show' => false, 'rate' => 3, 'sort' => 99]);

        $second = $parser->parse($this->yaml('Fixture Node Renamed', 'fixture-password'));
        $result = $importer->importParsed($source, $second);
        $this->assertSame(0, $result['created']);
        $this->assertSame(1, $result['updated']);
        $this->assertSame(1, Server::count());

        $server->refresh();
        $this->assertSame('Fixture Node Renamed', $server->name);
        $this->assertFalse((bool) $server->show);
        $this->assertSame(3.0, (float) $server->rate);
        $this->assertSame(99, (int) $server->sort);
        $this->assertStringNotContainsString('fixture-password', (string) $server->upstream_credential);
        $this->assertArrayNotHasKey('upstream_credential', $server->toArray());

        $empty = ['nodes' => [], 'skipped' => []];
        $result = $importer->importParsed($source, $empty);
        $this->assertSame(0, $result['disabled']);
        $this->assertSame(1, Server::count());
        $this->assertFalse((bool) $server->fresh()->show);

        $server->update(['show' => true, 'enabled' => true]);
        $result = $importer->importParsed($source, $empty, disableMissing: true);
        $this->assertSame(1, $result['disabled']);
        $this->assertFalse((bool) $server->fresh()->enabled);
        $this->assertFalse((bool) $server->fresh()->show);
    }

    public function test_source_url_is_encrypted_and_not_serialized(): void
    {
        $group = ServerGroup::create(['name' => 'fixture-group']);
        $source = $this->makeSource($group->id);

        $this->assertStringNotContainsString('fixture-token', (string) $source->url_encrypted);
        $this->assertStringNotContainsString('fixture-token', json_encode($source->toArray()));
        $this->assertSame('https://upstream.example.com/…', $source->url_hint);
    }

    public function test_available_servers_use_upstream_credential(): void
    {
        $group = ServerGroup::create(['name' => 'fixture-group']);
        $source = $this->makeSource($group->id);
        $parsed = (new UpstreamNodeParser())->parse($this->yaml('Fixture Node', 'fixture-password'));
        app(UpstreamSubscriptionImporter::class)->importParsed($source, $parsed);

        $user = User::create([
            'email' => 'fixture@example.com',
            'password' => 'fixture-password-hash',
            'uuid' => '44444444-4444-4444-8444-444444444444',
            'group_id' => $group->id,
            'token' => str_repeat('t', 32),
            'transfer_enable' => 1024,
        ]);

        $servers = ServerService::getAvailableServers($user);
        $this->assertCount(1, $servers);
        $this->assertSame('fixture-password', $servers[0]['password']);
        $this->assertArrayNotHasKey('upstream_credential', $servers[0]);
    }

    private function makeSource(int $groupId): UpstreamSubscription
    {
        $source = new UpstreamSubscription([
            'name' => 'Fixture upstream',
            'group_ids' => [$groupId],
            'route_ids' => [],
            'tags' => ['upstream'],
            'rate' => 1,
            'show' => true,
            'enabled' => true,
        ]);
        $source->setUrl('https://upstream.example.com/subscribe?token=fixture-token');
        $source->save();

        return $source;
    }

    private function yaml(string $name, string $password): string
    {
        return <<<YAML
proxies:
  - name: {$name}
    type: ss
    server: ss.example.com
    port: 8388
    cipher: aes-128-gcm
    password: {$password}
YAML;
    }
}
