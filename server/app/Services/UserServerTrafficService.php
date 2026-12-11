<?php

namespace App\Services;

use App\Models\StatUserServer;
use App\Models\StatUserServerDevice;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class UserServerTrafficService
{
    /**
     * 单条累计值上限：1 TiB。客户端上报的是“本设备本日到当前为止在该节点
     * 的累计字节数”，正常使用下远低于此值；超过即视为刷量/损坏数据跳过。
     */
    public const MAX_CUMULATIVE_BYTES = 1099511627776;

    /** 单次上报最多条目数（与延迟上报的 500 取同一量级、更收紧）。 */
    public const MAX_BATCH_ENTRIES = 200;

    /** 接受的最早日期：今天起往前 7 天（含）。离线更久的补报会被跳过， */
    public const MAX_BACKFILL_DAYS = 7;

    /**
     * 记录一批客户端流量上报。
     *
     * 客户端发的是累计值（本设备、本日、在该节点到当前为止的上下行字节），
     * 不是增量。服务端按（用户，节点，设备，日）只保留最大值（高水位），
     * 日汇总 = 各设备高水位之和。好处：
     * - 重发/重试/网络抖动不会重复计费；
     * - 客户端崩溃重启后继续从持久化的累计值接着报，不丢不重；
     * - 用户换节点：各节点累计值互相独立；
     * - 多设备：各设备的高水位相加，不互相覆盖；
     * - 离线几天后联网：按日期归位补报（7 天内）。
     *
     * 防刷：只接受登录用户本人、且该用户可见的节点（与延迟上报同一
     * ServerService::getAvailableServers 口径）；单值上限 1 TiB；
     * 路由层另有 throttle:30,1。上报失败绝不影响连接——客户端侧
     * fire-and-forget，本接口只返回 accepted/skipped。
     *
     * @param array<int, array{server_id: int, date: string, u_cum: int, d_cum: int}> $reports
     * @return array{accepted: int, skipped: int, servers: int[]}
     */
    public function recordBatch(User $user, string $deviceKey, array $reports): array
    {
        $visibleIds = collect(ServerService::getAvailableServers($user))
            ->map(fn ($server) => (int) $server['id'])
            ->all();
        $visible = array_fill_keys($visibleIds, true);

        $todayStart = strtotime('today');
        $earliest = $todayStart - self::MAX_BACKFILL_DAYS * 86400;

        // 批次内同一（节点，日）以后一条为准。
        $accepted = [];
        foreach ($reports as $report) {
            $serverId = (int) ($report['server_id'] ?? 0);
            $date = (string) ($report['date'] ?? '');
            $uCum = $report['u_cum'] ?? null;
            $dCum = $report['d_cum'] ?? null;
            if ($serverId <= 0 || !isset($visible[$serverId])) {
                continue;
            }
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                continue;
            }
            $recordAt = strtotime($date);
            if ($recordAt === false || $recordAt < $earliest || $recordAt > $todayStart) {
                continue;
            }
            if (!is_int($uCum) && !is_numeric($uCum)) {
                continue;
            }
            if (!is_int($dCum) && !is_numeric($dCum)) {
                continue;
            }
            $uCum = (int) $uCum;
            $dCum = (int) $dCum;
            if ($uCum < 0 || $dCum < 0 || $uCum > self::MAX_CUMULATIVE_BYTES || $dCum > self::MAX_CUMULATIVE_BYTES) {
                continue;
            }
            $accepted[$serverId . '|' . $recordAt] = [
                'server_id' => $serverId,
                'record_at' => $recordAt,
                'u_cum' => $uCum,
                'd_cum' => $dCum,
            ];
        }
        $skipped = count($reports) - count($accepted);
        if (empty($accepted)) {
            return ['accepted' => 0, 'skipped' => $skipped, 'servers' => []];
        }

        $now = time();
        $affected = [];
        DB::transaction(function () use ($user, $deviceKey, $accepted, $now, &$affected) {
            foreach ($accepted as $row) {
                $mark = StatUserServerDevice::where('user_id', $user->id)
                    ->where('server_id', $row['server_id'])
                    ->where('device_key', $deviceKey)
                    ->where('record_at', $row['record_at'])
                    ->first();
                if ($mark === null) {
                    StatUserServerDevice::create([
                        'user_id' => $user->id,
                        'server_id' => $row['server_id'],
                        'device_key' => $deviceKey,
                        'record_at' => $row['record_at'],
                        'u_cum' => $row['u_cum'],
                        'd_cum' => $row['d_cum'],
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                } elseif ($row['u_cum'] > (int) $mark->u_cum || $row['d_cum'] > (int) $mark->d_cum) {
                    $mark->u_cum = max((int) $mark->u_cum, $row['u_cum']);
                    $mark->d_cum = max((int) $mark->d_cum, $row['d_cum']);
                    $mark->updated_at = $now;
                    $mark->save();
                }
                $affected[$row['server_id'] . '|' . $row['record_at']] = [
                    'server_id' => $row['server_id'],
                    'record_at' => $row['record_at'],
                ];
            }

            foreach ($affected as $key) {
                $sums = StatUserServerDevice::where('user_id', $user->id)
                    ->where('server_id', $key['server_id'])
                    ->where('record_at', $key['record_at'])
                    ->selectRaw('COALESCE(SUM(u_cum),0) as u, COALESCE(SUM(d_cum),0) as d')
                    ->first();
                StatUserServer::updateOrCreate(
                    [
                        'user_id' => $user->id,
                        'server_id' => $key['server_id'],
                        'record_at' => $key['record_at'],
                    ],
                    [
                        'u' => (int) ($sums->u ?? 0),
                        'd' => (int) ($sums->d ?? 0),
                        'updated_at' => $now,
                    ]
                );
            }
        });

        return [
            'accepted' => count($accepted),
            'skipped' => $skipped,
            'servers' => array_values(array_unique(array_column($accepted, 'server_id'))),
        ];
    }

    /**
     * 全站按节点汇总（客户端上报口径）：[server_id => ['u'=>, 'd'=>, 'total'=>]]。
     * record_at >= $from；$from 为 0 时不限。
     */
    public static function totalsByServer(int $from): array
    {
        return StatUserServer::query()
            ->when($from > 0, fn ($q) => $q->where('record_at', '>=', $from))
            ->selectRaw('server_id, SUM(u) as u, SUM(d) as d, SUM(u + d) as total')
            ->groupBy('server_id')
            ->get()
            ->mapWithKeys(fn ($r) => [(int) $r->server_id => [
                'u' => (int) $r->u,
                'd' => (int) $r->d,
                'total' => (int) $r->total,
            ]])
            ->all();
    }

    /**
     * 某用户按节点汇总（客户端上报口径）：[server_id => ['u'=>, 'd'=>, 'total'=>]]。
     */
    public static function userTotalsByServer(int $userId, int $from): array
    {
        return StatUserServer::query()
            ->where('user_id', $userId)
            ->when($from > 0, fn ($q) => $q->where('record_at', '>=', $from))
            ->selectRaw('server_id, SUM(u) as u, SUM(d) as d, SUM(u + d) as total')
            ->groupBy('server_id')
            ->get()
            ->mapWithKeys(fn ($r) => [(int) $r->server_id => [
                'u' => (int) $r->u,
                'd' => (int) $r->d,
                'total' => (int) $r->total,
            ]])
            ->all();
    }
}
