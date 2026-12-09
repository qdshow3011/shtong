<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A client device registered by a user (display / session management only).
 * This is not the node-side online-IP accounting in DeviceStateService.
 *
 * @property int $id
 * @property int $user_id
 * @property string $device_id client-generated stable id
 * @property string|null $name
 * @property string|null $platform
 * @property string|null $app_version
 * @property int|null $token_id bound Sanctum token id, revoked on kick
 * @property int|null $last_seen_at
 */
class UserDevice extends Model
{
    protected $table = 'v2_user_device';
    protected $dateFormat = 'U';
    protected $guarded = ['id'];
    protected $hidden = ['token_id'];
    protected $casts = [
        'created_at' => 'timestamp',
        'updated_at' => 'timestamp',
        'last_seen_at' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }
}
