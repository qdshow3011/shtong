<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiModel extends Model
{
    protected $table = 'v2_ai_model';
    protected $guarded = ['id'];
    protected $casts = [
        'capabilities' => 'array',
        'endpoints' => 'array',
        'enabled' => 'boolean',
        'context_length' => 'integer',
    ];

    public function toPublicArray(): array
    {
        $capabilities = $this->capabilities ?? [];
        if (!array_is_list($capabilities)) {
            $capabilities = array_keys(array_filter($capabilities));
        }
        $aliases = array_keys(array_filter((array) config('ai.aliases', []), fn ($target) => $target === $this->model_id));
        $promptPrice = (float) ($this->prompt_price ?? 0);
        return [
            'id' => $this->model_id,
            'name' => $this->name,
            'provider' => $this->provider,
            'kind' => $this->kind,
            'category' => $this->kind,
            'context_length' => $this->context_length,
            'capabilities' => $capabilities,
            'aliases' => $aliases,
            'price_tier' => $promptPrice <= 0 ? 'free' : ($promptPrice < 0.000001 ? 'economy' : ($promptPrice < 0.000005 ? 'standard' : 'flagship')),
            'prompt_price' => $this->prompt_price,
            'completion_price' => $this->completion_price,
            'endpoints' => $this->endpoints ?? [],
        ];
    }
}
