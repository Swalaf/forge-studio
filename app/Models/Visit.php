<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

class Visit extends Model
{
    use MassPrunable;

    protected $fillable = [
        'source', 'medium', 'campaign', 'content', 'landing_path',
        'product_viewed_at', 'checkout_started_at',
    ];

    protected function casts(): array
    {
        return ['product_viewed_at' => 'datetime', 'checkout_started_at' => 'datetime'];
    }

    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', now()->subDays(400));
    }
}
