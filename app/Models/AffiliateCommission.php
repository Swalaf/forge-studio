<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AffiliateCommission extends Model
{
    protected $fillable = [
        'affiliate_id', 'order_id', 'order_item_id', 'product_id', 'rate_pct', 'sale_cents',
        'amount_cents', 'status', 'available_at', 'paid_at', 'reversed_at',
    ];

    protected function casts(): array
    {
        return [
            'rate_pct' => 'integer',
            'sale_cents' => 'integer',
            'amount_cents' => 'integer',
            'available_at' => 'datetime',
            'paid_at' => 'datetime',
            'reversed_at' => 'datetime',
        ];
    }

    public function affiliate(): BelongsTo
    {
        return $this->belongsTo(User::class, 'affiliate_id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** Pending commissions whose refund window has passed. */
    public function scopePayable(Builder $query): Builder
    {
        return $query->where('status', 'pending')->where('available_at', '<=', now());
    }

    public function isPayable(): bool
    {
        return $this->status === 'pending' && $this->available_at->isPast();
    }

    public function stateLabel(): string
    {
        return match (true) {
            $this->status === 'pending' && ! $this->available_at->isPast() => 'In refund window',
            $this->status === 'pending' => 'Ready to pay',
            default => str($this->status)->headline()->value(),
        };
    }

    public function stateTone(): string
    {
        return match (true) {
            $this->status === 'paid' => 'ok',
            $this->status === 'reversed' => 'bad',
            $this->isPayable() => 'accent',
            default => 'wait',
        };
    }
}
