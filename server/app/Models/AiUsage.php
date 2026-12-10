<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiUsage extends Model
{
    protected $table = 'v2_ai_usage';
    protected $guarded = ['id'];
    protected $casts = [
        'prompt_tokens' => 'integer',
        'completion_tokens' => 'integer',
        'reasoning_tokens' => 'integer',
        'cached_tokens' => 'integer',
        'reserved_cents' => 'integer',
        'cost_cents' => 'integer',
    ];

    public function toPublicArray(): array
    {
        return [
            'id' => $this->id,
            'ai_key_id' => $this->ai_key_id,
            'model_id' => $this->model_id,
            'endpoint' => $this->endpoint,
            'prompt_tokens' => $this->prompt_tokens,
            'completion_tokens' => $this->completion_tokens,
            'reasoning_tokens' => $this->reasoning_tokens,
            'cached_tokens' => $this->cached_tokens,
            'cost_cents' => $this->cost_cents,
            'status' => $this->status,
            'created_at' => $this->created_at?->timestamp,
        ];
    }
}
