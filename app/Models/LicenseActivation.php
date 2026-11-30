<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LicenseActivation extends Model
{
    protected $fillable = [
        'license_id', 'domain', 'instance_id', 'token_hash', 'is_development', 'ip_address',
        'user_agent', 'product_version', 'activated_at', 'last_checked_at', 'deactivated_at', 'deactivation_reason',
    ];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return [
            'is_development' => 'boolean',
            'activated_at' => 'datetime',
            'last_checked_at' => 'datetime',
            'deactivated_at' => 'datetime',
        ];
    }

    public function license(): BelongsTo
    {
        return $this->belongsTo(License::class);
    }

    public function isActive(): bool
    {
        return $this->deactivated_at === null;
    }
}
