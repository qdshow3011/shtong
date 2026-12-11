<?php

namespace App\Services;

use App\Models\Server;
use App\Models\ServerGroup;
use App\Models\ServerLatencyLatest;
use App\Models\ServerLatencyReport;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ServerLatencyService
{
    public const AUTO_REMOVE_THRESHOLD = 3;

    /**
     * Record one batch of client delay-test results.
     *
     * Counting rule: consecutive failures are counted per server, merged
     * across reporting users, because a failure is a property of the node.
     * A failure only counts when its batch contains at least one success:
     * a batch where every node failed cannot tell a dead node apart from
     * the reporter's own network being down, so it is stored but does not
     * move the streak. A success for a node resets its streak to zero.
     * A single-node test therefore can reset a streak but never builds
     * one, which is the conservative side of the rule.
     *
     * @param array<int, array{server_id: int, delay_ms: int|null, status: string, tested_at: int}> $results
     * @return array{accepted: int, skipped: int, auto_removed: int[]}
     */
    public function recordBatch(User $user, array $results): array
    {
        $visibleIds = collect(ServerService::getAvailableServers($user))
            ->map(fn ($server) => (int) $server['id'])
            ->all();
        $visible = array_fill_keys($visibleIds, true);

        $accepted = [];
        foreach ($results as $result) {
            $serverId = (int) ($result['server_id'] ?? 0);
            if ($serverId <= 0 || !isset($visible[$serverId])) {
                continue;
            }
            // Last result in the batch wins for a repeated server.
            $accepted[$serverId] = [
                'server_id' => $serverId,
                'delay_ms' => $result['delay_ms'] ?? null,
                'status' => $result['status'],
                'tested_at' => (int) $result['tested_at'],
            ];
        }
        $skipped = count($results) - count($accepted);
        if (empty($accepted)) {
            return ['accepted' => 0, 'skipped' => $skipped, 'auto_removed' => []];
        }

        $batchHasSuccess = collect($accepted)
            ->contains(fn ($row) => $row['status'] === ServerLatencyReport::STATUS_OK);
        $now = time();
        $autoRemoved = [];

        DB::transaction(function () use ($accepted, $user, $batchHasSuccess, $now, &$autoRemoved) {
            foreach ($accepted as $row) {
                ServerLatencyReport::create([
                    'server_id' => $row['server_id'],
                    'user_id' => $user->id,
                    'delay_ms' => $row['delay_ms'],
                    'status' => $row['status'],
                    'tested_at' => $row['tested_at'],
                ]);

                $latest = ServerLatencyLatest::firstOrNew([
                    'server_id' => $row['server_id'],
                ]);
                $latest->delay_ms = $row['delay_ms'];
                $latest->status = $row['status'];
                $latest->tested_at = $row['tested_at'];
                $latest->last_reported_by = $user->id;
                if ($row['status'] === ServerLatencyReport::STATUS_OK) {
                    $latest->consecutive_failures = 0;
                } elseif ($batchHasSuccess) {
                    $latest->consecutive_failures = (int) ($latest->consecutive_failures ?? 0) + 1;
                }
                $latest->save();

                if (
                    $batchHasSuccess
                    && (int) $latest->consecutive_failures === self::AUTO_REMOVE_THRESHOLD
                ) {
                    $server = Server::find($row['server_id']);
                    if ($server && !empty($server->group_ids)) {
                        $removedGroups = $server->group_ids;
                        $server->group_ids = [];
                        $server->save();
                        $latest->auto_removed_at = $now;
                        $latest->auto_removed_reason = '连续 ' . self::AUTO_REMOVE_THRESHOLD . ' 次延迟测试失败';
                        $latest->removed_group_ids = $removedGroups;
                        $latest->save();
                        $autoRemoved[] = $row['server_id'];
                        foreach ($removedGroups as $groupId) {
                            NodeSyncService::notifyUsersUpdatedByGroup((int) $groupId);
                        }
                        Log::info('server latency auto-removed server from groups', [
                            'server_id' => $row['server_id'],
                            'groups' => $removedGroups,
                            'consecutive_failures' => $latest->consecutive_failures,
                        ]);
                    }
                }
            }
        });

        return ['accepted' => count($accepted), 'skipped' => $skipped, 'auto_removed' => $autoRemoved];
    }

    /**
     * Clear the auto-removal state when an admin puts a node back into a
     * group, so a fresh streak of failures is needed to remove it again.
     */
    public function clearAutoRemoved(int $serverId): void
    {
        $latest = ServerLatencyLatest::find($serverId);
        if (!$latest) {
            return;
        }
        $latest->consecutive_failures = 0;
        $latest->auto_removed_at = null;
        $latest->auto_removed_reason = null;
        $latest->removed_group_ids = null;
        $latest->save();
    }

    /**
     * Rows for the admin latency page: every server with its latest test
     * result, plus a filter on the latency status.
     */
    public function latestForAdmin(?string $status): array
    {
        $servers = Server::orderBy('sort', 'ASC')->get();
        $latest = ServerLatencyLatest::all()->keyBy('server_id');
        $groups = ServerGroup::all()->keyBy('id');

        $rows = [];
        foreach ($servers as $server) {
            $row = $latest->get($server->id);
            $rowStatus = $row ? $row->status : 'never';
            if ($status === 'auto_removed' && !$row?->auto_removed_at) {
                continue;
            }
            if ($status !== null && $status !== 'auto_removed' && $rowStatus !== $status) {
                continue;
            }
            $rows[] = [
                'server_id' => $server->id,
                'name' => $server->name,
                'type' => $server->type,
                'host' => $server->host,
                'port' => $server->port,
                'groups' => collect($server->group_ids ?? [])
                    ->map(fn ($id) => ['id' => (int) $id, 'name' => $groups->get((int) $id)?->name ?? (string) $id])
                    ->all(),
                'delay_ms' => $row?->delay_ms,
                'status' => $rowStatus,
                'tested_at' => $row?->tested_at,
                'consecutive_failures' => (int) ($row?->consecutive_failures ?? 0),
                'last_reported_by' => $row?->last_reported_by,
                'auto_removed_at' => $row?->auto_removed_at,
                'auto_removed_reason' => $row?->auto_removed_reason,
                'removed_group_ids' => $row?->removed_group_ids,
            ];
        }

        return $rows;
    }
}
