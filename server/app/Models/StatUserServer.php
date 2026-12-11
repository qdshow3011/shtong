<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * App\Models\StatUserServer
 *
 * 客户端上报的“用户×节点×日”流量汇总（v2_stat_user_server）。
 * 与节点侧 Xboard-Node 上报写入的 v2_stat_server / v2_stat_user 分开，
 * 避免大阪-01 等自建节点被两边重复计算。
 *
 * @property int $id
 * @property int $user_id 用户ID
 * @property int $server_id 节点ID
 * @property int $u 上行流量（字节）
 * @property int $d 下行流量（字节）
 * @property int $record_at 记录时间（当日 0 点时间戳）
 * @property int $created_at
 * @property int $updated_at
 */
class StatUserServer extends Model
{
    protected $table = 'v2_stat_user_server';

    protected $dateFormat = 'U';

    protected $guarded = ['id'];

    protected $casts = [
        'created_at' => 'timestamp',
        'updated_at' => 'timestamp',
    ];

    public function server()
    {
        return $this->belongsTo(Server::class, 'server_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
