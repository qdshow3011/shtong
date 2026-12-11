<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * App\Models\StatUserServerDevice
 *
 * 每台设备对（用户，节点，日）的流量累计高水位（v2_stat_user_server_device）。
 * 客户端上报的是累计值（本设备本日到当前为止在该节点用了多少字节），
 * 服务端只保留最大值；v2_stat_user_server 的日汇总 = 各设备高水位之和。
 * 重发/重试/崩溃重启不会重复计费，多设备互不覆盖。
 *
 * @property int $id
 * @property int $user_id 用户ID
 * @property int $server_id 节点ID
 * @property string $device_key 设备稳定标识（客户端生成并持久化，64 字符内）
 * @property int $u_cum 上行累计（字节）
 * @property int $d_cum 下行累计（字节）
 * @property int $record_at 记录时间（当日 0 点时间戳）
 * @property int $created_at
 * @property int $updated_at
 */
class StatUserServerDevice extends Model
{
    protected $table = 'v2_stat_user_server_device';

    protected $dateFormat = 'U';

    protected $guarded = ['id'];

    protected $casts = [
        'created_at' => 'timestamp',
        'updated_at' => 'timestamp',
    ];
}
