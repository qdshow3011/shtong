<?php

namespace App\Services\UpstreamSubscription;

use App\Models\Server;
use App\Models\UpstreamSubscription;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class UpstreamSubscriptionImporter
{
    public function __construct(
        private UpstreamSubscriptionFetcher $fetcher,
        private UpstreamNodeParser $parser,
    ) {
    }

    public function previewUrl(string $url, ?string $userAgent = null, ?UpstreamSubscription $source = null): array
    {
        $parsed = $this->parser->parse($this->fetcher->fetch($url, $userAgent));
        return $this->previewParsed($parsed, $source);
    }

    public function previewSource(UpstreamSubscription $source): array
    {
        return $this->previewUrl($source->getUrl(), $source->user_agent, $source);
    }

    public function previewParsed(array $parsed, ?UpstreamSubscription $source = null): array
    {
        $existing = $source
            ? Server::where('upstream_subscription_id', $source->id)
                ->get(['id', 'upstream_fingerprint'])
                ->keyBy('upstream_fingerprint')
            : collect();

        $nodes = [];
        foreach ($parsed['nodes'] as $node) {
            $found = $existing->get($node['fingerprint']);
            $nodes[] = UpstreamNodeParser::sanitize(
                $node,
                $found ? 'update' : 'create',
                $found?->id
            );
        }

        return [
            'nodes' => $nodes,
            'skipped' => $parsed['skipped'],
            'summary' => [
                'total' => count($parsed['nodes']) + count($parsed['skipped']),
                'create' => count(array_filter($nodes, fn ($node) => $node['action'] === 'create')),
                'update' => count(array_filter($nodes, fn ($node) => $node['action'] === 'update')),
                'skipped' => count($parsed['skipped']),
            ],
        ];
    }

    public function importSource(
        UpstreamSubscription $source,
        bool $overwrite = false,
        bool $disableMissing = false
    ): array {
        try {
            $parsed = $this->parser->parse(
                $this->fetcher->fetch($source->getUrl(), $source->user_agent)
            );
            $result = $this->importParsed($source, $parsed, $overwrite, $disableMissing);

            $source->forceFill([
                'last_sync_at' => now(),
                'last_status' => 'success',
                'last_error' => null,
                'node_count' => Server::where('upstream_subscription_id', $source->id)->count(),
            ])->save();

            return $result;
        } catch (\Throwable $e) {
            $source->forceFill([
                'last_sync_at' => now(),
                'last_status' => 'failed',
                'last_error' => $this->safeError($e),
            ])->save();

            throw $e instanceof RuntimeException
                ? $e
                : new RuntimeException('Upstream subscription import failed.');
        }
    }

    public function importParsed(
        UpstreamSubscription $source,
        array $parsed,
        bool $overwrite = false,
        bool $disableMissing = false
    ): array {
        return DB::transaction(function () use ($source, $parsed, $overwrite, $disableMissing) {
            $existing = Server::where('upstream_subscription_id', $source->id)
                ->lockForUpdate()
                ->get()
                ->keyBy('upstream_fingerprint');

            $created = 0;
            $updated = 0;
            $seenFingerprints = [];
            $nextSort = (int) (Server::max('sort') ?? 0) + 1;

            foreach ($parsed['nodes'] as $node) {
                $seenFingerprints[] = $node['fingerprint'];
                $server = $existing->get($node['fingerprint']);

                $attributes = [
                    'name' => $node['name'],
                    'type' => $node['type'],
                    'host' => $node['host'],
                    'port' => $node['port'],
                    'server_port' => $node['server_port'],
                    'protocol_settings' => $node['protocol_settings'],
                    'upstream_subscription_id' => $source->id,
                    'upstream_fingerprint' => $node['fingerprint'],
                    'upstream_credential' => Crypt::encryptString(
                        json_encode($node['credential'], JSON_UNESCAPED_SLASHES)
                    ),
                ];

                if ($server) {
                    if ($overwrite) {
                        $attributes = array_merge($attributes, $this->sourceDefaults($source));
                    }
                    $server->fill($attributes)->save();
                    $updated++;
                    continue;
                }

                Server::create(array_merge($attributes, $this->sourceDefaults($source), [
                    'sort' => $nextSort++,
                ]));
                $created++;
            }

            $disabled = 0;
            if ($disableMissing) {
                $disabled = Server::where('upstream_subscription_id', $source->id)
                    ->whereNotIn('upstream_fingerprint', $seenFingerprints)
                    ->update(['enabled' => false, 'show' => false]);
            }

            return [
                'created' => $created,
                'updated' => $updated,
                'skipped' => count($parsed['skipped']),
                'disabled' => $disabled,
                'skipped_reasons' => $this->skippedReasons($parsed['skipped']),
            ];
        });
    }

    public function syncDue(): array
    {
        $sources = UpstreamSubscription::where('enabled', true)
            ->whereNotNull('sync_interval_minutes')
            ->where('sync_interval_minutes', '>', 0)
            ->get()
            ->filter(function (UpstreamSubscription $source) {
                if (!$source->last_sync_at) {
                    return true;
                }
                return $source->last_sync_at->copy()
                    ->addMinutes((int) $source->sync_interval_minutes)
                    ->lte(now());
            });

        $result = ['synced' => 0, 'failed' => 0];
        foreach ($sources as $source) {
            try {
                $this->importSource($source);
                $result['synced']++;
            } catch (\Throwable $e) {
                $result['failed']++;
            }
        }

        return $result;
    }

    private function sourceDefaults(UpstreamSubscription $source): array
    {
        return [
            'group_ids' => $source->group_ids ?? [],
            'route_ids' => $source->route_ids ?? [],
            'tags' => $source->tags ?? [],
            'rate' => $source->rate ?? 1,
            'show' => (bool) $source->show,
            'enabled' => true,
        ];
    }

    private function skippedReasons(array $skipped): array
    {
        $reasons = [];
        foreach ($skipped as $item) {
            $reason = (string) ($item['reason'] ?? 'invalid node');
            $reasons[$reason] = ($reasons[$reason] ?? 0) + 1;
        }
        return $reasons;
    }

    private function safeError(\Throwable $e): string
    {
        $message = $e->getMessage();
        $allowedPrefixes = [
            'Invalid upstream subscription URL',
            'Upstream subscription host',
            'Upstream subscription response',
            'Upstream subscription fetch',
            'Upstream subscription redirected',
            'Upstream subscription format',
            'Upstream subscription YAML',
            'Upstream subscription import',
            'Upstream subscription URL cannot be decrypted',
        ];

        foreach ($allowedPrefixes as $prefix) {
            if (str_starts_with($message, $prefix)) {
                return $message;
            }
        }

        return 'Upstream subscription import failed.';
    }
}
