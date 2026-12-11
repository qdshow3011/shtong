<?php

namespace App\Http\Controllers\V1\User;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\UserServerTrafficService;
use Illuminate\Http\Request;

class TrafficReportController extends Controller
{
    public function __construct(
        private UserServerTrafficService $traffic,
    ) {
    }

    /**
     * Client batch traffic report (per user, per server, per day).
     *
     * Body: {device_key, reports: [{server_id, date, u_cum, d_cum}]}
     * - device_key: stable per-device identifier the client generates and
     *   persists (not a credential); partitions the high-water marks so
     *   several devices of one user sum instead of overwriting each other.
     * - date: Y-m-d in the panel timezone (Asia/Shanghai day boundary,
     *   same as v2_stat_server record_at). Up to 7 days back; future or
     *   older dates are skipped, never stored.
     * - u_cum / d_cum: cumulative bytes this device has used through this
     *   server today (up/down). The server keeps the max per device and
     *   sums across devices, so retries and restarts never double-count.
     * Only servers visible to the reporting user are accepted, mirroring
     * the latency report endpoint; nothing secret is echoed back.
     * Reporting is fire-and-forget on the client: a failure here must
     * never affect the VPN connection.
     */
    public function report(Request $request)
    {
        $params = $request->validate([
            'device_key' => ['required', 'string', 'min:1', 'max:64', 'regex:/^[A-Za-z0-9][A-Za-z0-9_-]*$/'],
            'reports' => 'required|array|max:' . UserServerTrafficService::MAX_BATCH_ENTRIES,
            'reports.*.server_id' => 'required|integer|min:1',
            'reports.*.date' => 'required|date_format:Y-m-d',
            'reports.*.u_cum' => 'required|integer|min:0|max:' . UserServerTrafficService::MAX_CUMULATIVE_BYTES,
            'reports.*.d_cum' => 'required|integer|min:0|max:' . UserServerTrafficService::MAX_CUMULATIVE_BYTES,
        ]);

        $user = User::find($request->user()->id);

        return $this->success($this->traffic->recordBatch(
            $user,
            $params['device_key'],
            $params['reports'],
        ));
    }
}
