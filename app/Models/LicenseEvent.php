<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Per-licence audit trail: every activation, verification failure,
 * deactivation, reset and seller-side change to a licence.
 */
class LicenseEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['license_id', 'license_activation_id', 'actor_id', 'event', 'domain', 'ip_address', 'meta'];

    protected function casts(): array
    {
        return ['meta' => 'array', 'created_at' => 'datetime'];
    }

    public function license(): BelongsTo
    {
        return $this->belongsTo(License::class);
    }

    public function activation(): BelongsTo
    {
        return $this->belongsTo(LicenseActivation::class, 'license_activation_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function label(): string
    {
        return str(str_replace(['license.', '.'], ['', ' '], $this->event))->headline()->value();
    }
}
