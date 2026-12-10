<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class RechargeOrder extends Model {
    protected $table = 'v2_recharge_order';
    protected $dateFormat = 'U';
    protected $guarded = ['id'];
    protected $casts = ['created_at' => 'timestamp', 'updated_at' => 'timestamp'];
    const STATUS_PENDING = 0;
    const STATUS_PAID = 1;
    const STATUS_CANCELLED = 2;
}
