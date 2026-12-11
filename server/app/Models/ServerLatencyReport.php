<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ServerLatencyReport extends Model
{
    protected $table = 'v2_server_latency_reports';

    protected $dateFormat = 'U';

    protected $guarded = ['id'];

    protected $casts = [
        'delay_ms' => 'integer',
        'tested_at' => 'integer',
        'created_at' => 'timestamp',
        'updated_at' => 'timestamp',
    ];

    public const STATUS_OK = 'ok';
    public const STATUS_TIMEOUT = 'timeout';
    public const STATUS_FAILED = 'failed';

    public const STATUSES = [
        self::STATUS_OK,
        self::STATUS_TIMEOUT,
        self::STATUS_FAILED,
    ];

    public static function isFailure(string $status): bool
    {
        return $status === self::STATUS_TIMEOUT || $status === self::STATUS_FAILED;
    }
}
