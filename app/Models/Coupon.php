<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Coupon extends Model
{
    /** The licence always costs at least this much, because gateways reject tiny charges. */
    private const MIN_PRICE_CENTS = 100;

    /** An unpaid checkout holds one of the limited uses for this long. */
    private const HOLD_MINUTES = 120;

    protected $fillable = [
        'code', 'type', 'value', 'product_id', 'max_uses', 'once_per_customer',
        'first_purchase_only', 'is_advertised', 'is_active', 'ends_at',
    ];

    protected function casts(): array
    {
        return [
            'value' => 'integer',
            'max_uses' => 'integer',
            'once_per_customer' => 'boolean',
            'first_purchase_only' => 'boolean',
            'is_advertised' => 'boolean',
            'is_active' => 'boolean',
            'ends_at' => 'datetime',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public static function normalize(?string $code): string
    {
        return Str::upper(trim((string) $code));
    }

    public static function findByCode(?string $code): ?self
    {
        $code = self::normalize($code);

        return $code === '' ? null : static::where('code', $code)->first();
    }

    /** The best coupon to show on a product page, if one is running. */
    public static function advertisedFor(Product $product): ?self
    {
        if ($product->isAcquisition()) {
            return null;
        }

        return static::running()->where('is_advertised', true)
            ->where(fn (Builder $q) => $q->whereNull('product_id')->orWhere('product_id', $product->id))
            ->get()
            ->filter(fn (self $coupon) => $coupon->usesLeft() !== 0 && $coupon->discountCents($product->currentPriceCents()) > 0)
            ->sortByDesc(fn (self $coupon) => $coupon->discountCents($product->currentPriceCents()))
            ->first();
    }

    /** The best code that works on every script, for the offer bar at the top of the site. */
    public static function siteWide(?User $visitor = null): ?self
    {
        $bought = $visitor?->orders()->whereIn('status', ['paid', 'refunded'])->exists() ?? false;

        return static::running()->where('is_advertised', true)->whereNull('product_id')->get()
            ->filter(fn (self $coupon) => $coupon->usesLeft() !== 0 && ! ($coupon->first_purchase_only && $bought))
            ->sortByDesc(fn (self $coupon) => $coupon->type === 'percent' ? $coupon->value * 100 : $coupon->value)
            ->first();
    }

    public function scopeRunning(Builder $query): Builder
    {
        return $query->where('is_active', true)
            ->where(fn (Builder $q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()));
    }

    /** Real remaining uses, or null when unlimited. */
    public function usesLeft(?User $except = null): ?int
    {
        if ($this->max_uses === null) {
            return null;
        }

        $used = $this->orders()->where(fn (Builder $q) => $q->whereIn('status', ['paid', 'refunded'])
            ->orWhere(fn (Builder $held) => $held->whereIn('status', Order::AWAITING_PAYMENT)
                ->where('created_at', '>', now()->subMinutes(self::HOLD_MINUTES))
                ->when($except, fn (Builder $q) => $q->where('customer_id', '!=', $except->id))))
            ->count();

        return max(0, $this->max_uses - $used);
    }

    /** Why this buyer cannot use the code on this product, or null when they can. */
    public function problemFor(Product $product, User $buyer): ?string
    {
        $bought = ['paid', 'refunded'];

        return match (true) {
            ! $this->is_active => 'This code is not active.',
            (bool) $this->ends_at?->isPast() => 'This code has expired.',
            $product->isAcquisition() || ($this->product_id && $this->product_id !== $product->id) => 'This code does not apply to this product.',
            $this->usesLeft($buyer) === 0 => 'This code has been fully used.',
            $this->first_purchase_only && $buyer->orders()->whereIn('status', $bought)->exists() => 'This code is for first purchases only.',
            $this->once_per_customer && $this->orders()->where('customer_id', $buyer->id)->whereIn('status', $bought)->exists() => 'You have already used this code.',
            default => null,
        };
    }

    public function discountCents(int $priceCents): int
    {
        $discount = $this->type === 'percent' ? (int) round($priceCents * $this->value / 100) : $this->value;

        return max(0, min($discount, $priceCents - self::MIN_PRICE_CENTS));
    }

    public function label(): string
    {
        return $this->type === 'percent' ? $this->value.'% off' : Product::money($this->value).' off';
    }
}
