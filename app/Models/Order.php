<?php

namespace App\Models;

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
    ];

    protected function casts(): array
    {
        return ['paid_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(function (Order $order) {
            $order->order_number ??= 'ORD-'.strtoupper(Str::random(5));
        });
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function totalFormatted(): string
    {
        return '$'.number_format($this->total_cents / 100, 2);
    }
}
