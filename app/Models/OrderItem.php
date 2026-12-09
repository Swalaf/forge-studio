<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class OrderItem extends Model
{
    protected $fillable = [
        'order_id', 'kind', 'product_id', 'license_id', 'description', 'license_type',
        'unit_price_cents', 'support_months', 'support_cents', 'installation_cents',
        'commission_cents', 'author_share_cents',
        'affiliate_id', 'affiliate_pct', 'affiliate_cents',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** The licence a support renewal extends. */
    public function renewsLicense(): BelongsTo
    {
        return $this->belongsTo(License::class, 'license_id');
    }

    public function installationRequest(): HasOne
    {
        return $this->hasOne(InstallationRequest::class);
    }

    public function totalCents(): int
    {
        return (int) $this->unit_price_cents + (int) $this->support_cents + (int) $this->installation_cents;
    }

    public function affiliate(): BelongsTo
    {
        return $this->belongsTo(User::class, 'affiliate_id');
    }

    public function license(): HasOne
    {
        return $this->hasOne(License::class);
    }
}
