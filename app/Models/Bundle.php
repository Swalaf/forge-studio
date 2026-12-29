<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\Storage;

/**
 * Several scripts sold together for less than their current prices added up.
 */
class Bundle extends Model
{
    protected $fillable = ['title', 'slug', 'description', 'price_cents', 'is_live'];

    protected function casts(): array
    {
        return ['price_cents' => 'integer', 'is_live' => 'boolean'];
    }

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class)->orderBy('title');
    }

    public function scopeLive(Builder $query): Builder
    {
        return $query->where('is_live', true);
    }

    /** What the scripts cost today if bought one by one. */
    public function separateCents(): int
    {
        return $this->products->sum(fn (Product $product) => $product->currentPriceCents());
    }

    public function savingCents(): int
    {
        return $this->separateCents() - $this->price_cents;
    }

    /** Hidden when a script is unavailable, or when a sale makes the bundle no saving at all. */
    public function isAvailable(): bool
    {
        return $this->is_live
            && $this->products->count() >= 2
            && $this->savingCents() > 0
            && $this->products->every(fn (Product $product) => $product->isLive() && ! $product->isAcquisition()
                && Storage::disk('local')->exists($product->downloadPath()));
    }

    /**
     * Share the bundle price between its scripts in proportion to their current prices.
     *
     * @return array<int, int> product ID => cents, adding up to the bundle price exactly
     */
    public function allocation(): array
    {
        $separate = $this->separateCents();
        $left = $this->price_cents;
        $shares = [];

        foreach ($this->products as $product) {
            $shares[$product->id] = (int) floor($this->price_cents * $product->currentPriceCents() / $separate);
            $left -= $shares[$product->id];
        }

        $shares[$this->products->last()->id] += $left;

        return $shares;
    }
}
