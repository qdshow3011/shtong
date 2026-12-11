<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiRedeemCode extends Model
{
    protected $table = 'v2_ai_redeem_code';
    protected $guarded = ['id'];
    protected $casts = [
        'amount_cents' => 'integer',
    ];

    public function toPublicArray(): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'amount_cents' => $this->amount_cents,
            'status' => $this->status,
            'used_by' => $this->used_by,
            'used_at' => $this->used_at,
            'expires_at' => $this->expires_at,
            'batch' => $this->batch,
            'created_at' => $this->created_at?->timestamp,
        ];
    }
}
