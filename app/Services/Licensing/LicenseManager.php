<?php

namespace App\Services\Licensing;

use App\Models\AuditLog;
use App\Models\License;
use App\Models\LicenseActivation;
use App\Models\LicenseEvent;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Seller-side licence operations. Every change is written both to the
 * licence's own event trail and to the global admin audit log.
 */
class LicenseManager
{
    public function __construct(private LicenseKeyGenerator $keys) {}

    /**
     * @param  array{product_id: int, customer_email?: string|null, licensee_name?: string|null, purchase_reference?: string|null, license_type?: string|null, term: string, expires_at?: string|null, max_activations?: int|null, grace_days?: int|null, allow_reactivation?: bool, updates_access?: bool, support_until?: string|null, notes?: string|null, order_item_id?: int|null}  $data
     */
    public function issue(array $data): License
    {
        $holder = $this->resolveHolder($data['customer_email'] ?? null, $data['licensee_name'] ?? null);

        $license = License::create($holder + [
            'order_item_id' => $data['order_item_id'] ?? null,
            'product_id' => $data['product_id'],
            'purchase_reference' => $data['purchase_reference'] ?? null,
            'license_key' => $this->keys->generate(),
            'license_type' => $data['license_type'] ?? 'regular',
            'term' => $data['term'],
            'expires_at' => $this->expiryFor($data['term'], $data['expires_at'] ?? null),
            'max_activations' => array_key_exists('max_activations', $data)
                ? $data['max_activations']
                : $this->defaultActivations($data['license_type'] ?? 'regular'),
            'grace_days' => $data['grace_days'] ?? (int) config('licensing.default_grace_days', 7),
            'allow_reactivation' => $data['allow_reactivation'] ?? true,
            'updates_access' => $data['updates_access'] ?? true,
            'support_until' => $data['support_until'] ?? now()->addYear(),
            'status' => 'active',
            'notes' => $data['notes'] ?? null,
        ]);

        $this->record($license, 'issued', ['term' => $license->term, 'max_activations' => $license->max_activations]);

        return $license;
    }

    public function defaultActivations(string $licenseType): int
    {
        return (int) (config('licensing.default_max_activations.'.$licenseType) ?? 1);
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    public function update(License $license, array $changes): License
    {
        if (array_key_exists('customer_email', $changes) || array_key_exists('licensee_name', $changes)) {
            $changes += $this->resolveHolder($changes['customer_email'] ?? $license->holderEmail(), $changes['licensee_name'] ?? $license->licensee_name);
        }

        if (isset($changes['term'])) {
            $changes['expires_at'] = $changes['term'] === $license->term && $changes['term'] !== 'custom'
                ? $license->expires_at
                : $this->expiryFor($changes['term'], $changes['expires_at'] ?? null);
        }

        unset($changes['customer_email']);
        $license->fill($changes);
        $dirty = array_keys($license->getDirty());
        $license->save();

        if ($dirty) {
            $this->record($license, 'updated', ['fields' => $dirty]);
        }

        return $license;
    }

    public function suspend(License $license, ?string $reason): void
    {
        $license->update(['status' => 'suspended', 'suspended_at' => now(), 'suspension_reason' => $reason]);
        $this->record($license, 'suspended', ['reason' => $reason]);
    }

    public function unsuspend(License $license): void
    {
        $license->update(['status' => 'active', 'suspended_at' => null, 'suspension_reason' => null]);
        $this->record($license, 'unsuspended');
    }

    public function revoke(License $license, ?string $reason): void
    {
        DB::transaction(function () use ($license, $reason) {
            $license->update(['status' => 'revoked', 'revoked_at' => now(), 'revocation_reason' => $reason]);
            $license->activeActivations()->update(['deactivated_at' => now(), 'deactivation_reason' => 'Licence revoked']);
            $this->record($license, 'revoked', ['reason' => $reason]);
        });
    }

    public function restore(License $license): void
    {
        $license->update([
            'status' => 'active', 'revoked_at' => null, 'revocation_reason' => null,
            'suspended_at' => null, 'suspension_reason' => null,
        ]);
        $this->record($license, 'restored');
    }

    /**
     * Extend the licence by one billing period of its term (or a year for
     * lifetime/custom terms' support window) and reactivate lapsed support.
     */
    public function renew(License $license): void
    {
        $base = $license->expires_at && $license->expires_at->isFuture() ? $license->expires_at->copy() : now();
        $supportBase = $license->support_until && $license->support_until->isFuture() ? $license->support_until->copy() : now();

        $expires = match ($license->term) {
            'monthly' => $base->addMonth(),
            'annual' => $base->addYear(),
            default => $license->expires_at,
        };

        $license->update([
            'expires_at' => $expires,
            'support_until' => $license->term === 'monthly' ? $supportBase->addMonth() : $supportBase->addYear(),
            'status' => in_array($license->status, ['expiring', 'lapsed'], true) ? 'active' : $license->status,
        ]);

        $this->record($license, 'renewed', [
            'expires_at' => $license->expires_at?->toDateString(),
            'support_until' => $license->support_until?->toDateString(),
        ]);
    }

    public function resetActivations(License $license): int
    {
        $count = $license->activeActivations()->update(['deactivated_at' => now(), 'deactivation_reason' => 'Activations reset by support']);
        $license->update(['domain' => null]);
        $this->record($license, 'activations_reset', ['count' => $count]);

        return $count;
    }

    public function deactivate(License $license, LicenseActivation $activation, string $by): void
    {
        $activation->update(['deactivated_at' => now(), 'deactivation_reason' => 'Deactivated by '.$by]);

        if ($license->domain === $activation->domain) {
            $license->update(['domain' => null]);
        }

        $this->record($license, 'deactivated', ['domain' => $activation->domain, 'by' => $by], $activation);
    }

    public function transfer(License $license, string $email, ?string $name, bool $resetActivations): void
    {
        $from = $license->holderEmail();

        DB::transaction(function () use ($license, $email, $name, $resetActivations, $from) {
            $license->update($this->resolveHolder($email, $name));

            if ($resetActivations) {
                $license->activeActivations()->update(['deactivated_at' => now(), 'deactivation_reason' => 'Licence transferred']);
                $license->update(['domain' => null]);
            }

            $this->record($license, 'transferred', ['from' => $from, 'to' => $license->holderEmail(), 'activations_reset' => $resetActivations]);
        });
    }

    public function regenerateKey(License $license): void
    {
        DB::transaction(function () use ($license) {
            $license->update(['license_key' => $this->keys->generate()]);
            $license->activeActivations()->update(['deactivated_at' => now(), 'deactivation_reason' => 'Licence key regenerated']);
            $license->update(['domain' => null]);
            $this->record($license, 'key_regenerated');
        });
    }

    /**
     * @return array{customer_id: int|null, licensee_name: string|null, licensee_email: string|null}
     */
    private function resolveHolder(?string $email, ?string $name): array
    {
        $email = $email ? strtolower(trim($email)) : null;
        $customer = $email ? User::where('email', $email)->where('role', 'customer')->first() : null;

        return [
            'customer_id' => $customer?->id,
            'licensee_name' => $name ?: $customer?->name,
            'licensee_email' => $email,
        ];
    }

    private function expiryFor(string $term, ?string $customDate): ?CarbonInterface
    {
        return match ($term) {
            'annual' => now()->addYear(),
            'monthly' => now()->addMonth(),
            'custom' => $customDate ? Carbon::parse($customDate)->endOfDay() : null,
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private function record(License $license, string $event, array $meta = [], ?LicenseActivation $activation = null): void
    {
        LicenseEvent::create([
            'license_id' => $license->id,
            'license_activation_id' => $activation?->id,
            'actor_id' => auth()->id(),
            'event' => $event,
            'domain' => $activation?->domain,
            'ip_address' => request()?->ip(),
            'meta' => array_filter($meta, fn ($v) => $v !== null),
        ]);

        AuditLog::record('license.'.$event, $license, $meta);
    }
}
