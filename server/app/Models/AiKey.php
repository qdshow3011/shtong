<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiKey extends Model
{
    protected $table = 'v2_ai_key';
    protected $guarded = ['id'];
    protected $hidden = ['key_hash'];
    protected $casts = [
        'allowed_models' => 'array',
        'enabled' => 'boolean',
        'sub_quota_cents' => 'integer',
        'used_cents' => 'integer',
        'reserved_cents' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public static function hashKey(string $plain): string
    {
        return hash('sha256', $plain);
    }

    public function toPublicArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'key_prefix' => $this->key_prefix,
            'sub_quota_cents' => $this->sub_quota_cents,
            'monthly_subquota_cny_cents' => $this->sub_quota_cents,
            'used_cents' => $this->used_cents,
            'used_cny_cents' => $this->used_cents,
            'remaining_cny_cents' => $this->sub_quota_cents === null ? null : max(0, $this->sub_quota_cents - $this->used_cents - $this->reserved_cents),
            'allowed_models' => $this->allowed_models,
            'enabled' => (bool) $this->enabled,
            'expires_at' => $this->expires_at,
            'last_used_at' => $this->last_used_at,
            'created_at' => $this->created_at?->timestamp,
        ];
    }
}
