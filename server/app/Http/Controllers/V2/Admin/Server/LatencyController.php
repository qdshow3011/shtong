<?php

namespace App\Http\Controllers\V2\Admin\Server;

use App\Http\Controllers\Controller;
use App\Models\Server;
use App\Models\ServerGroup;
use App\Services\ServerLatencyService;
use Illuminate\Http\Request;

class LatencyController extends Controller
{
    public function __construct(
        private ServerLatencyService $latency,
    ) {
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
