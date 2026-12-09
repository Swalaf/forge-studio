<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class License extends Model
{
    public const TERMS = ['lifetime' => 'Lifetime', 'annual' => 'Annual', 'monthly' => 'Monthly', 'custom' => 'Custom date'];

    protected $fillable = [
        'order_item_id', 'product_id', 'customer_id', 'licensee_name', 'licensee_email', 'purchase_reference',
        'license_key', 'license_type', 'term', 'expires_at', 'max_activations', 'grace_days',
        'allow_reactivation', 'updates_access', 'domain', 'support_until', 'status',
        'suspended_at', 'suspension_reason', 'revoked_at', 'revocation_reason', 'notes',
    ];

    protected $attributes = [
        'term' => 'lifetime',
        'max_activations' => 1,
        'grace_days' => 7,
        'allow_reactivation' => true,
        'updates_access' => true,
    ];

    protected function casts(): array
    {
        return [
            'support_until' => 'date',
            'expires_at' => 'datetime',
            'suspended_at' => 'datetime',
            'revoked_at' => 'datetime',
            'max_activations' => 'integer',
            'grace_days' => 'integer',
            'allow_reactivation' => 'boolean',
            'updates_access' => 'boolean',
        ];
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function activations(): HasMany
    {
        return $this->hasMany(LicenseActivation::class);
    }

    public function activeActivations(): HasMany
    {
        return $this->activations()->whereNull('deactivated_at');
    }

    public function events(): HasMany
    {
        return $this->hasMany(LicenseEvent::class);
    }

    public function isRevoked(): bool
    {
        return $this->status === 'revoked';
    }

    public function isSuspended(): bool
    {
        return $this->status === 'suspended';
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    /**
     * The licence-server view of this key: what an installed script is told.
     */
    public function validationState(): string
    {
        return match (true) {
            $this->isRevoked() => 'revoked',
            $this->isSuspended() => 'suspended',
            $this->isExpired() => 'expired',
            default => 'valid',
        };
    }

    public function isUsable(): bool
    {
        return $this->validationState() === 'valid';
    }

    public function canReceiveUpdates(): bool
    {
        return $this->isUsable() && $this->updates_access;
    }

    public function hasActiveSupport(): bool
    {
        return $this->support_until !== null && $this->support_until->endOfDay()->isFuture();
    }

    public function isUnlimited(): bool
    {
        return $this->max_activations === null;
    }

    /**
     * Activations that consume a slot (development hosts never do).
     */
    public function usedActivationCount(): int
    {
        return $this->activeActivations()->where('is_development', false)->count();
    }

    public function hasFreeActivationSlot(): bool
    {
        return $this->isUnlimited() || $this->usedActivationCount() < $this->max_activations;
    }

    public function activationLimitLabel(): string
    {
        return $this->isUnlimited() ? 'Unlimited' : (string) $this->max_activations;
    }

    public function holderName(): string
    {
        return $this->customer?->name ?? $this->licensee_name ?? 'Unassigned';
    }

    public function holderEmail(): ?string
    {
        return $this->customer?->email ?? $this->licensee_email;
    }

    public function termLabel(): string
    {
        return self::TERMS[$this->term] ?? str($this->term)->headline()->value();
    }

    public function expiryLabel(): string
    {
        return $this->expires_at?->format('d M Y') ?? 'Never';
    }

    public function stateLabel(): string
    {
        return str($this->validationState() === 'valid' ? $this->status : $this->validationState())->headline()->value();
    }

    public function stateTone(): string
    {
        return match ($this->validationState()) {
            'revoked' => 'bad',
            'suspended', 'expired' => 'wait',
            default => match ($this->status) {
                'expiring' => 'wait',
                'lapsed' => 'info',
                default => 'ok',
            },
        };
    }
}
