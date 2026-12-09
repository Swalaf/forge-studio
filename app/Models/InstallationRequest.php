<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A paid installation: the buyer supplies server access, the script's owner installs.
 * Access details are encrypted at rest and wiped once the installation is completed.
 */
class InstallationRequest extends Model
{
    public const STATUSES = [
        'awaiting_details' => 'Waiting for your details',
        'submitted' => 'Details received',
        'in_progress' => 'Installing',
        'completed' => 'Installed',
    ];

    protected $fillable = [
        'order_item_id', 'license_id', 'product_id', 'customer_id', 'owner_id', 'status',
        'site_url', 'access_details', 'customer_notes', 'owner_notes', 'submitted_at', 'completed_at',
    ];

    protected $hidden = ['access_details'];

    protected function casts(): array
    {
        return [
            'access_details' => 'encrypted',
            'submitted_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function license(): BelongsTo
    {
        return $this->belongsTo(License::class);
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? str($this->status)->headline()->value();
    }

    public function statusTone(): string
    {
        return match ($this->status) {
            'completed' => 'ok',
            'in_progress' => 'accent',
            'submitted' => 'info',
            default => 'wait',
        };
    }

    public function isOpen(): bool
    {
        return $this->status !== 'completed';
    }
}
