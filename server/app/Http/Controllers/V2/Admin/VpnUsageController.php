<?php

namespace App\Http\Controllers\V2\Admin;

use App\Http\Controllers\Controller;
use App\Models\Server;
use App\Models\StatServer;
use App\Models\StatUser;
use App\Models\User;
use App\Services\UserServerTrafficService;
use Illuminate\Http\Request;

/**
 * VPN 用量统计（管理后台“用量统计”页）。
 * 单独成控制器：不依赖 StatisticalService（其构造器直连 Redis，本地无
 * Redis 时会让整个控制器 500；本页的聚合全部是 SQL，不需要它）。
 * 口径：v2_stat_server / v2_stat_user 日汇总（节点流量上报写入，
 * record_at 为当日 0 点，u/d 为该日上下行字节数）；用户本周期已用取
 * v2_user.u/d，套餐总量取 transfer_enable（0/空 = 不限量）。
 * 与 AI 的 token 用量（v2_ai_usage）完全无关，不在此处出现。
 * 按节点页另并一列客户端上报（v2_stat_user_server，用户×节点×日）：
 * 只有自建节点（大阪-01）有节点侧上报，其余上游订阅节点没有任何节点侧
 * 通道，分摊只能来自客户端上报；两列绝不相加进总览口径，避免大阪-01
 * 被两边重复计算。客户端未上报的节点 client_* 为 0 且 source 标 none，
 * 前端据实显示“暂无上报数据”，不摊派。
 */
class VpnUsageController extends Controller
{
    /**
     * VPN 用量统计总览（管理后台“用量统计”页）。
     * 口径：全部取自节点流量上报写入的 v2_stat_server 日汇总（record_at 为当日
     * 0 点时间戳，u/d 为该日上下行字节数）；v2_user.u/d 为用户本周期累计用量。
     * 与 AI 的 token 用量（v2_ai_usage）完全无关，不在此处出现。
     */
    public function vpnUsageOverview()
    {
        $now = time();
        $todayStart = strtotime('today');
        $monthStart = strtotime(date('Y-m-1'));
        $sumRange = function (int $from) {
            $row = StatServer::where('record_at', '>=', $from)
                ->selectRaw('COALESCE(SUM(u),0) as upload, COALESCE(SUM(d),0) as download, COALESCE(SUM(u + d),0) as total')
                ->first();
            return ['upload' => (int) ($row->upload ?? 0), 'download' => (int) ($row->download ?? 0), 'total' => (int) ($row->total ?? 0)];
        };
        $onlineNodes = Server::all()->filter(function ($server) {
            return !!$server->is_online;
        })->count();
        return [
            'data' => [
                'today' => $sumRange($todayStart),
                'last7d' => $sumRange($now - 7 * 86400),
                'last30d' => $sumRange($now - 30 * 86400),
                'month' => $sumRange($monthStart),
                'total' => $sumRange(0),
                'online_nodes' => $onlineNodes,
                'total_nodes' => Server::count(),
                'online_users' => User::where('t', '>=', $now - 600)->count(),
                'total_users' => User::count(),
                'stat_since' => StatServer::min('record_at'),
            ],
        ];
    }

    private function vpnUsageRangeStart(string $range): int
    {
        return match ($range) {
            'today' => strtotime('today'),
            '7d' => time() - 7 * 86400,
            '30d' => time() - 30 * 86400,
            default => 0,
        };
    }

    /** 按节点统计：每节点区间流量 + 今日/近7日/近30日 + 累计 + 在线状态/在线用户数。 */
    public function vpnUsageNodes(Request $request)
    {
        $request->validate([
            'range' => 'nullable|in:today,7d,30d,all',
            'search' => 'nullable|string|max:100',
            'pageSize' => 'nullable|integer|min:1|max:1000',
        ]);
        $range = $request->input('range', '7d');
        $from = $this->vpnUsageRangeStart($range);
        $now = time();
        $todayStart = strtotime('today');
        $sums = StatServer::selectRaw('server_id, SUM(u + d) as total')
            ->when($from > 0, function ($q) use ($from) {
                $q->where('record_at', '>=', $from);
            })
            ->groupBy('server_id')->pluck('total', 'server_id');
        $byDay = function (int $start) {
            return StatServer::where('record_at', '>=', $start)
                ->selectRaw('server_id, SUM(u + d) as total')
                ->groupBy('server_id')->pluck('total', 'server_id');
        };
        $todaySums = $byDay($todayStart);
        $d7Sums = $byDay($now - 7 * 86400);
        $d30Sums = $byDay($now - 30 * 86400);

        // 客户端上报（用户×节点×日）：与节点侧上报分开列，不相加。
        $clientByDay = function (int $start) {
            return collect(UserServerTrafficService::totalsByServer($start))
                ->map(fn ($t) => $t['total'])->all();
        };
        $clientSums = $clientByDay($from);
        $clientToday = $clientByDay($todayStart);
        $clientD7 = $clientByDay($now - 7 * 86400);
        $clientD30 = $clientByDay($now - 30 * 86400);

        $query = Server::query();
        if ($request->input('search')) {
            $query->where('name', 'like', '%' . $request->input('search') . '%');
        }
        $pageSize = (int) $request->input('pageSize', 20);
        $pageNum = max(1, (int) $request->input('page', 1));
        $all = $query->orderBy('id')->get()->map(function ($server) use ($sums, $todaySums, $d7Sums, $d30Sums, $clientSums, $clientToday, $clientD7, $clientD30) {
            $nodeTotal = (int) ($sums[$server->id] ?? 0);
            $clientTotal = (int) ($clientSums[$server->id] ?? 0);
            $source = match (true) {
                $nodeTotal > 0 && $clientTotal > 0 => 'both',
                $nodeTotal > 0 => 'node',
                $clientTotal > 0 => 'client',
                default => 'none',
            };
            return [
                'id' => $server->id,
                'name' => $server->name,
                'type' => $server->type,
                'host' => $server->host,
                'port' => $server->port,
                'rate' => $server->rate,
                'is_online' => (int) $server->is_online,
                'online_users' => (int) $server->online,
                'online_connections' => (int) $server->online_conn,
                'range_total' => $nodeTotal,
                'today' => (int) ($todaySums[$server->id] ?? 0),
                'last7d' => (int) ($d7Sums[$server->id] ?? 0),
                'last30d' => (int) ($d30Sums[$server->id] ?? 0),
                'cumulative' => (int) (($server->u ?? 0) + ($server->d ?? 0)),
                // 客户端上报列（区间内用户×节点×日汇总；未上报为 0）
                'client_range_total' => $clientTotal,
                'client_today' => (int) ($clientToday[$server->id] ?? 0),
                'client_last7d' => (int) ($clientD7[$server->id] ?? 0),
                'client_last30d' => (int) ($clientD30[$server->id] ?? 0),
                // 数据来源：node=仅节点侧上报，client=仅客户端上报，both=两者都有，none=均无
                'source' => $source,
                // 排序用两者之和（仅用于排序，总览口径不含此数）
                'combined_range_total' => $nodeTotal + $clientTotal,
            ];
        })->sortByDesc('combined_range_total')->values();
        $total = $all->count();
        $list = $all->slice(($pageNum - 1) * $pageSize, $pageSize)->values();
        return ['data' => $list, 'total' => $total, 'current_page' => $pageNum, 'last_page' => max(1, (int) ceil($total / $pageSize))];
    }

    /** 按用户统计：每用户区间流量 + 本周期已用/套餐总量/剩余 + 套餐名 + 到期时间。 */
    public function vpnUsageUsers(Request $request)
    {
        $request->validate([
            'range' => 'nullable|in:today,7d,30d,all',
            'search' => 'nullable|string|max:100',
            'pageSize' => 'nullable|integer|min:1|max:1000',
        ]);
        $range = $request->input('range', '7d');
        $from = $this->vpnUsageRangeStart($range);
        $sums = StatUser::selectRaw('user_id, SUM(u + d) as total')
            ->when($from > 0, function ($q) use ($from) {
                $q->where('record_at', '>=', $from);
            })
            ->groupBy('user_id')->pluck('total', 'user_id');

        $query = User::query()->with('plan');
        if ($request->input('search')) {
            $query->where('email', 'like', '%' . $request->input('search') . '%');
        }
        $pageSize = (int) $request->input('pageSize', 20);
        $pageNum = max(1, (int) $request->input('page', 1));
        $all = $query->orderBy('id')->get()->map(function ($user) use ($sums) {
            $used = (int) (($user->u ?? 0) + ($user->d ?? 0));
            $quota = $user->transfer_enable ? (int) $user->transfer_enable : null;
            return [
                'id' => $user->id,
                'email' => $user->email,
                'plan' => $user->plan ? $user->plan->name : null,
                'range_total' => (int) ($sums[$user->id] ?? 0),
                'cycle_used' => $used,
                'quota' => $quota,
                'remaining' => $quota === null ? null : max(0, $quota - $used),
                'expired_at' => $user->expired_at ? (int) $user->expired_at : null,
            ];
        })->sortByDesc('range_total')->values();
        $total = $all->count();
        $list = $all->slice(($pageNum - 1) * $pageSize, $pageSize)->values();
        return ['data' => $list, 'total' => $total, 'current_page' => $pageNum, 'last_page' => max(1, (int) ceil($total / $pageSize))];
    }

    /** 全站按日流量序列（近 N 天，缺失日期补 0）。 */
    public function vpnUsageDaily(Request $request)
    {
        $request->validate(['days' => 'nullable|integer|min:1|max:90']);
        $days = (int) $request->input('days', 30);
        $start = strtotime(date('Y-m-d', strtotime("-{$days} days") + 86400));
        $rows = StatServer::where('record_at', '>=', $start)
            ->selectRaw('record_at, SUM(u) as upload, SUM(d) as download, SUM(u + d) as total')
            ->groupBy('record_at')->orderBy('record_at')->get()->keyBy(function ($r) {
                return date('Y-m-d', (int) $r->record_at);
            });
        $list = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $date = date('Y-m-d', strtotime("-{$i} days"));
            $row = $rows[$date] ?? null;
            $list[] = [
                'date' => $date,
                'upload' => (int) ($row->upload ?? 0),
                'download' => (int) ($row->download ?? 0),
                'total' => (int) ($row->total ?? 0),
            ];
        }
        return ['data' => $list];
    }

    /** 用量统计 CSV 导出（节点/用户二选一，范围与列表页一致）。 */
    public function vpnUsageExport(Request $request)
    {
        $request->validate([
            'type' => 'required|in:node,user',
            'range' => 'nullable|in:today,7d,30d,all',
        ]);
        $type = $request->input('type');
        $range = $request->input('range', '7d');
        $sub = clone $request;
        $sub->merge(['pageSize' => 1000]);
        $res = $type === 'node' ? $this->vpnUsageNodes($sub) : $this->vpnUsageUsers($sub);
        $rows = $res['data'];
        $filename = 'vpn-usage-' . $type . '-' . $range . '-' . date('Ymd') . '.csv';
        $headers = ['Content-Type' => 'text/csv; charset=UTF-8'];
        return response()->streamDownload(function () use ($type, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            if ($type === 'node') {
                fputcsv($out, ['节点ID', '节点', '类型', '主机', '端口', '倍率', '是否在线', '在线用户数', '区间流量(字节)', '今日流量(字节)', '近7日流量(字节)', '近30日流量(字节)', '累计流量(字节)', '客户端上报区间流量(字节)', '客户端上报今日流量(字节)', '数据来源']);
                foreach ($rows as $r) {
                    fputcsv($out, [$r['id'], $r['name'], $r['type'], $r['host'], $r['port'], $r['rate'], $r['is_online'], $r['online_users'], $r['range_total'], $r['today'], $r['last7d'], $r['last30d'], $r['cumulative'], $r['client_range_total'] ?? 0, $r['client_today'] ?? 0, $r['source'] ?? 'none']);
                }
            } else {
                fputcsv($out, ['用户ID', '邮箱', '套餐', '区间流量(字节)', '本周期已用(字节)', '套餐总量(字节)', '剩余(字节)', '到期时间']);
                foreach ($rows as $r) {
                    fputcsv($out, [$r['id'], $r['email'], $r['plan'] ?? '', $r['range_total'], $r['cycle_used'], $r['quota'] ?? '', $r['remaining'] ?? '', $r['expired_at'] ? date('Y-m-d H:i:s', $r['expired_at']) : '']);
                }
            }
            fclose($out);
        }, $filename, $headers);
    }
}
