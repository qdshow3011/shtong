<?php

namespace App\Http\Controllers\V1\User;

use App\Http\Controllers\Controller;
use App\Models\ServerLatencyReport;
use App\Models\User;
use App\Services\ServerLatencyService;
use Illuminate\Http\Request;

class LatencyController extends Controller
{
    public function __construct(
        private ServerLatencyService $latency,
    ) {
    }

    /**
     * Client batch delay-test report.
     *
     * Body: {results: [{server_id, delay_ms|null, status, tested_at}]}
     * Server ids the reporting user cannot see are skipped, never stored.
     * Nothing secret is echoed back.
     */
    public function report(Request $request)
    {
        $params = $request->validate([
            'results' => 'required|array|max:500',
            'results.*.server_id' => 'required|integer|min:1',
            'results.*.delay_ms' => 'nullable|integer|min:0|max:600000',
            'results.*.status' => 'required|string|in:' . implode(',', ServerLatencyReport::STATUSES),
            'results.*.tested_at' => 'required|integer|min:0',
        ]);

        $now = time();
        $results = array_map(function (array $row) use ($now) {
            return [
                'server_id' => (int) $row['server_id'],
                'delay_ms' => $row['delay_ms'] ?? null,
                'status' => $row['status'],
                'tested_at' => min((int) $row['tested_at'], $now),
            ];
        }, $params['results']);

        $user = User::find($request->user()->id);

        return $this->success($this->latency->recordBatch($user, $results));
    }
}
