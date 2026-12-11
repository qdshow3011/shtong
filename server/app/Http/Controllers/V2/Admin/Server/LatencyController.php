<?php

namespace App\Http\Controllers\V2\Admin\Server;

use App\Http\Controllers\Controller;
use App\Models\Server;
use App\Models\ServerGroup;
use App\Models\ServerLatencyReport;
use App\Services\ServerConnectivityTest;
use App\Services\ServerLatencyService;
use Illuminate\Http\Request;

class LatencyController extends Controller
{
    public function __construct(
        private ServerLatencyService $latency,
    ) {
    }

    /**
     * Manually test one node from the server side: TCP connect + TLS
     * handshake where the protocol uses TLS. Single node only, 10 s cap.
     * The result is stored in the same latency tables with source=manual,
     * so node management and the latency page show it immediately.
     */
    public function test(Request $request, ServerConnectivityTest $probe)
    {
        $params = $request->validate([
            'server_id' => 'required|integer|min:1',
        ]);

        $server = Server::find($params['server_id']);
        if (!$server) {
            return $this->fail([400202, '服务器不存在']);
        }

        $result = $probe->probe($server);
        $stored = $this->latency->recordManual($server, $result, (int) ($request->user()?->id ?? 0));

        return $this->success(array_merge($stored, [
            'name' => $server->name,
            'type' => $server->type,
            'host' => $server->host,
            'port' => $server->port,
            'method' => $result['method'],
        ]));
    }

    /**
     * Test history (report): stored tests newest first.
     * Filters: ?server_id=&source=client|manual&status=ok|timeout|failed&page=&per_page=
     */
    public function history(Request $request)
    {
        $source = $request->query('source');
        if ($source !== null && !in_array($source, ServerLatencyService::SOURCES, true)) {
            return $this->fail([400, '来源筛选无效']);
        }
        $status = $request->query('status');
        if ($status !== null && !in_array($status, ServerLatencyReport::STATUSES, true)) {
            return $this->fail([400, '状态筛选无效']);
        }
        $serverId = $request->query('server_id');
        if ($serverId !== null && !ctype_digit((string) $serverId)) {
            return $this->fail([400, '节点筛选无效']);
        }

        return $this->success($this->latency->history(
            $serverId !== null ? (int) $serverId : null,
            $source,
            $status,
            (int) ($request->query('page', 1)),
            (int) ($request->query('per_page', 20)),
        ));
    }

    /**
     * Rows for the admin latency page. Optional ?status= ok|timeout|failed|never|auto_removed.
     */
    public function list(Request $request)
    {
        $status = $request->query('status');
        $allowed = ['ok', 'timeout', 'failed', 'never', 'auto_removed'];
        if ($status !== null && !in_array($status, $allowed, true)) {
            return $this->fail([400, '状态筛选无效']);
        }

        return $this->success($this->latency->latestForAdmin($status));
    }

    /**
     * Put an auto-removed node back into groups. Clears the auto-removal
     * state so a fresh failure streak is needed to remove it again.
     */
    public function restore(Request $request)
    {
        $params = $request->validate([
            'server_id' => 'required|integer|min:1',
            'group_ids' => 'required|array|min:1',
            'group_ids.*' => 'integer|min:1',
        ]);

        $server = Server::find($params['server_id']);
        if (!$server) {
            return $this->fail([400202, '服务器不存在']);
        }
        $groupIds = array_values(array_unique(array_map('strval', $params['group_ids'])));
        $existing = ServerGroup::whereIn('id', $groupIds)->pluck('id')->map(fn ($id) => (string) $id)->all();
        if (count($existing) !== count($groupIds)) {
            return $this->fail([400, '权限组不存在']);
        }

        $server->group_ids = $groupIds;
        $server->save();
        $this->latency->clearAutoRemoved($server->id);
        foreach ($groupIds as $groupId) {
            \App\Services\NodeSyncService::notifyUsersUpdatedByGroup((int) $groupId);
        }

        return $this->success(true);
    }
}
