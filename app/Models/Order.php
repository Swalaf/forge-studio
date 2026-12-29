<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Order extends Model
{
    /**
     * Statuses from which a confirmed payment can still complete the order: a Bachs
     * checkout stays open after a failed attempt or a crypto underpayment.
     */
    public const AWAITING_PAYMENT = ['pending', 'failed', 'underpaid'];

    protected $fillable = [
        'order_number', 'customer_id', 'type', 'status', 'payment_method',
        'subtotal_cents', 'tax_cents', 'total_cents',
        'currency', 'payment_gateway', 'gateway_reference', 'paid_at',
        'visit_id', 'traffic_source', 'traffic_medium', 'traffic_campaign', 'traffic_content',
        'coupon_id', 'coupon_code', 'discount_cents', 'bundle_id',
    ];

    protected function casts(): array
    {
        return ['paid_at' => 'datetime', 'is_test' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::creating(function (Order $order) {
            $order->order_number ??= 'ORD-'.strtoupper(Str::random(5));
        });
    }

    /**
     * Money that really came in: paid, and not one of the owner's own test purchases.
     * Every revenue and sales figure uses this.
     */
    public function scopeSales(Builder $query): void
    {
        $query->where('orders.status', 'paid')->where('orders.is_test', false);
    }

    public function isSale(): bool
    {
        return $this->status === 'paid' && ! $this->is_test;
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function bundle(): BelongsTo
    {
        return $this->belongsTo(Bundle::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /** Explains the saving on receipts, e.g. "Includes $10 off with code LAUNCH". */
    public function discountNote(): ?string
    {
        if (! $this->discount_cents) {
            return null;
        }

        return 'Includes '.Product::money($this->discount_cents).' off'
            .($this->coupon_code ? ' with code '.$this->coupon_code : ' as a bundle');
    }

    public function totalFormatted(): string
    {
        return '$'.number_format($this->total_cents / 100, 2);
    }
}
