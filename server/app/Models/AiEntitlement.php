<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiEntitlement extends Model
{
    protected $table = 'v2_ai_entitlement';
    protected $guarded = ['id'];
    protected $casts = [
        'quota_cents' => 'integer',
        'used_cents' => 'integer',
        'reserved_cents' => 'integer',
        'addon_cents' => 'integer',
        'addon_used_cents' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'plan_id');
    }

    public function isCycleActive(): bool
    {
        return $this->period_end !== null && $this->period_end > time();
    }

    public function isAddonActive(): bool
    {
        return $this->addon_cents > $this->addon_used_cents
            && ($this->addon_expires_at === null || $this->addon_expires_at > time());
    }
}
