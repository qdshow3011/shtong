<?php

namespace App\Http\Controllers\V2\Admin\Server;

use App\Http\Controllers\Controller;
use App\Models\Server;
use App\Models\ServerGroup;
use App\Models\ServerRoute;
use App\Models\UpstreamSubscription;
use App\Services\UpstreamSubscription\UpstreamSubscriptionFetcher;
use App\Services\UpstreamSubscription\UpstreamSubscriptionImporter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UpstreamSubscriptionController extends Controller
{
    public function fetch()
    {
        $sources = UpstreamSubscription::orderByDesc('id')->get()->map(function ($source) {
            $data = $source->toArray();
            $data['imported_node_count'] = Server::where('upstream_subscription_id', $source->id)->count();
            return $data;
        });

        return $this->success($sources);
    }

    public function preview(Request $request, UpstreamSubscriptionImporter $importer)
    {
        $params = $this->validateSourceParams($request, requireUrlOrId: true);

        try {
            $source = !empty($params['id'])
                ? UpstreamSubscription::findOrFail($params['id'])
                : null;

            $result = !empty($params['url'])
                ? $importer->previewUrl($params['url'], $params['user_agent'] ?? null, $source)
                : $importer->previewSource($source);

            return $this->success($result);
        } catch (\Throwable $e) {
            return $this->fail([422, $this->safeMessage($e)]);
        }
    }

    public function save(Request $request)
    {
        $params = $this->validateSourceParams($request, requireUrlOrId: false);
        $source = !empty($params['id'])
            ? UpstreamSubscription::findOrFail($params['id'])
            : new UpstreamSubscription();

        if (!$source->exists && empty($params['url'])) {
            throw ValidationException::withMessages(['url' => '订阅链接不能为空']);
        }

        $this->fillSource($source, $params);
        $source->save();

        return $this->success($source->fresh());
    }

    public function import(Request $request, UpstreamSubscriptionImporter $importer)
    {
        $params = $this->validateSourceParams($request, requireUrlOrId: true);

        try {
            $source = DB::transaction(function () use ($params) {
                $source = !empty($params['id'])
                    ? UpstreamSubscription::lockForUpdate()->findOrFail($params['id'])
                    : new UpstreamSubscription();

                if (!$source->exists && empty($params['url'])) {
                    throw ValidationException::withMessages(['url' => '订阅链接不能为空']);
                }

                $this->fillSource($source, $params);
                $source->save();
                return $source;
            });

            $result = $importer->importSource(
                $source,
                overwrite: (bool) ($params['overwrite'] ?? false),
                disableMissing: (bool) ($params['disable_missing'] ?? false),
            );

            return $this->success([
                'source' => $source->fresh(),
                'result' => $result,
            ]);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return $this->fail([422, $this->safeMessage($e)]);
        }
    }

    public function sync(Request $request, UpstreamSubscriptionImporter $importer)
    {
        $params = $request->validate([
            'id' => 'required|integer|exists:v2_upstream_subscription,id',
            'overwrite' => 'nullable|boolean',
            'disable_missing' => 'nullable|boolean',
        ]);

        try {
            $source = UpstreamSubscription::findOrFail($params['id']);
            $result = $importer->importSource(
                $source,
                overwrite: (bool) ($params['overwrite'] ?? false),
                disableMissing: (bool) ($params['disable_missing'] ?? false),
            );

            return $this->success([
                'source' => $source->fresh(),
                'result' => $result,
            ]);
        } catch (\Throwable $e) {
            return $this->fail([422, $this->safeMessage($e)]);
        }
    }

    public function drop(Request $request)
    {
        $params = $request->validate([
            'id' => 'required|integer|exists:v2_upstream_subscription,id',
            'delete_nodes' => 'nullable|boolean',
        ]);

        DB::transaction(function () use ($params) {
            $source = UpstreamSubscription::lockForUpdate()->findOrFail($params['id']);

            if (!empty($params['delete_nodes'])) {
                Server::where('upstream_subscription_id', $source->id)->delete();
            } else {
                Server::where('upstream_subscription_id', $source->id)->update([
                    'upstream_subscription_id' => null,
                    'upstream_fingerprint' => null,
                ]);
            }

            $source->delete();
        });

        return $this->success(true);
    }

    private function validateSourceParams(Request $request, bool $requireUrlOrId): array
    {
        $params = $request->validate([
            'id' => 'nullable|integer|exists:v2_upstream_subscription,id',
            'name' => 'nullable|string|max:255',
            'url' => 'nullable|string|max:4096',
            'user_agent' => 'nullable|string|max:255',
            'group_ids' => 'nullable|array',
            'group_ids.*' => 'integer',
            'route_ids' => 'nullable|array',
            'route_ids.*' => 'integer',
            'tags' => 'nullable|array',
            'tags.*' => 'string|max:64',
            'rate' => 'nullable|numeric|min:0|max:100',
            'show' => 'nullable|boolean',
            'enabled' => 'nullable|boolean',
            'sync_interval_minutes' => 'nullable|integer|min:0|max:10080',
            'overwrite' => 'nullable|boolean',
            'disable_missing' => 'nullable|boolean',
        ]);

        if ($requireUrlOrId && empty($params['id']) && empty($params['url'])) {
            throw ValidationException::withMessages(['url' => '请粘贴订阅链接或选择已有订阅源']);
        }

        if (!empty($params['url'])) {
            try {
                app(UpstreamSubscriptionFetcher::class)->validateAndResolve($params['url']);
            } catch (\Throwable $e) {
                throw ValidationException::withMessages(['url' => $this->safeMessage($e)]);
            }
        }

        $this->assertIdsExist(ServerGroup::class, $params['group_ids'] ?? [], 'group_ids');
        $this->assertIdsExist(ServerRoute::class, $params['route_ids'] ?? [], 'route_ids');

        return $params;
    }

    private function assertIdsExist(string $model, array $ids, string $field): void
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if ($ids === []) {
            return;
        }

        if ($model::whereIn('id', $ids)->count() !== count($ids)) {
            throw ValidationException::withMessages([$field => '包含不存在的 ID']);
        }
    }

    private function fillSource(UpstreamSubscription $source, array $params): void
    {
        $source->name = $params['name'] ?? $source->name ?? '上游订阅';
        $source->user_agent = $params['user_agent'] ?? $source->user_agent;
        $source->group_ids = $params['group_ids'] ?? $source->group_ids ?? [];
        $source->route_ids = $params['route_ids'] ?? $source->route_ids ?? [];
        $source->tags = $params['tags'] ?? $source->tags ?? [];
        $source->rate = $params['rate'] ?? $source->rate ?? 1;
        $source->show = array_key_exists('show', $params) && $params['show'] !== null
            ? (bool) $params['show']
            : ($source->show ?? true);
        $source->enabled = array_key_exists('enabled', $params) && $params['enabled'] !== null
            ? (bool) $params['enabled']
            : ($source->enabled ?? true);
        $source->sync_interval_minutes = array_key_exists('sync_interval_minutes', $params)
            ? ($params['sync_interval_minutes'] ?: null)
            : $source->sync_interval_minutes;

        if (!empty($params['url'])) {
            $source->setUrl($params['url']);
        }
    }

    private function safeMessage(\Throwable $e): string
    {
        $message = $e->getMessage();
        if (str_starts_with($message, 'Invalid upstream subscription URL')) {
            return '订阅链接无效';
        }
        if (str_starts_with($message, 'Upstream subscription host is not allowed')) {
            return '订阅链接主机不允许访问';
        }
        if (str_starts_with($message, 'Upstream subscription host cannot be resolved')) {
            return '订阅链接主机无法解析';
        }
        if (str_starts_with($message, 'Upstream subscription response is too large')) {
            return '订阅内容过大';
        }
        if (str_starts_with($message, 'Upstream subscription format')) {
            return '订阅格式不支持';
        }
        if (str_starts_with($message, 'Upstream subscription YAML')) {
            return '订阅 YAML 无法解析';
        }

        return '上游订阅导入失败';
    }
}
