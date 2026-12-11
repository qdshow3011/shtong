<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ServerLatencyLatest extends Model
{
    protected $table = 'v2_server_latency_latest';

    protected $primaryKey = 'server_id';

    public $incrementing = false;

    protected $dateFormat = 'U';

    protected $guarded = [];

    protected $casts = [
        'delay_ms' => 'integer',
        'tested_at' => 'integer',
        'consecutive_failures' => 'integer',
        'auto_removed_at' => 'integer',
        'removed_group_ids' => 'array',
        'created_at' => 'timestamp',
        'updated_at' => 'timestamp',
    ];

    public function server()
    {
        return $this->belongsTo(Server::class, 'server_id');
    }
}
