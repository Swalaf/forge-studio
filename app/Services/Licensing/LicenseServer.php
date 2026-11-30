<?php

namespace App\Services\Licensing;

use App\Models\License;
use App\Models\LicenseActivation;
use App\Models\LicenseEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The installation-facing side of licensing: activate, verify and
 * deactivate a key from an installed copy of a script.
 */
class LicenseServer
{
    /**
     * @param  array{ip?: string|null, user_agent?: string|null, version?: string|null, instance_id?: string|null}  $context
     * @return array{license: License, activation: LicenseActivation, token: string}
     */
    public function activate(string $key, string $productSlug, string $domainInput, array $context = []): array
    {
        $domain = $this->domainOrFail($domainInput);
        $license = $this->findOrFail($key);

        if ($license->product?->slug !== $productSlug) {
            $this->deny($license, 'activation_denied', $domain, $context, 'product_mismatch');

            throw new LicenseServerException('product_mismatch', 'This licence key is not valid for this product.', 422);
        }

        $this->assertUsable($license, $domain, $context, 'activation_denied');

        return DB::transaction(function () use ($license, $domain, $context) {
            // Row lock so two simultaneous installs cannot both take the last slot.
            $license = License::whereKey($license->id)->lockForUpdate()->firstOrFail();
            $instanceId = $context['instance_id'] ?? null;
            $token = Str::random(64);

            // The licence is locked per domain, so a reinstall on the same domain is the same slot.
            $existing = $license->activeActivations()->where('domain', $domain)->first();

            if ($existing) {
                // Re-installing on the same domain re-uses its slot and rotates the token.
                $existing->update([
                    'token_hash' => hash('sha256', $token),
                    'instance_id' => $instanceId ?? $existing->instance_id,
                    'ip_address' => $context['ip'] ?? null,
                    'user_agent' => Str::limit((string) ($context['user_agent'] ?? ''), 250, ''),
                    'product_version' => $context['version'] ?? $existing->product_version,
                    'last_checked_at' => now(),
                ]);
                $this->event($license, 'reactivated', $existing, $domain, $context);

                return ['license' => $license, 'activation' => $existing, 'token' => $token];
            }

            $isDevelopment = DomainNormalizer::isDevelopment($domain);

            if (! $isDevelopment && ! $license->hasFreeActivationSlot()) {
                $this->event($license, 'activation_denied', null, $domain, $context, ['reason' => 'activation_limit_reached']);

                throw new LicenseServerException(
                    'activation_limit_reached',
                    'This licence is already active on the maximum number of domains ('.$license->max_activations.'). Deactivate an existing installation or contact support.',
                    409,
                );
            }

            $activation = $license->activations()->create([
                'domain' => $domain,
                'instance_id' => $instanceId,
                'token_hash' => hash('sha256', $token),
                'is_development' => $isDevelopment,
                'ip_address' => $context['ip'] ?? null,
                'user_agent' => Str::limit((string) ($context['user_agent'] ?? ''), 250, ''),
                'product_version' => $context['version'] ?? null,
                'activated_at' => now(),
                'last_checked_at' => now(),
            ]);

            if (! $isDevelopment && ! $license->domain) {
                $license->update(['domain' => $domain]);
            }

            $this->event($license, 'activated', $activation, $domain, $context, ['development' => $isDevelopment]);

            return ['license' => $license, 'activation' => $activation, 'token' => $token];
        });
    }

    /**
     * @param  array{ip?: string|null, version?: string|null}  $context
     * @return array{license: License, activation: LicenseActivation}
     */
    public function verify(string $key, string $token, string $domainInput, array $context = []): array
    {
        $domain = $this->domainOrFail($domainInput);
        $license = $this->findOrFail($key);
        $activation = $this->activationOrFail($license, $token, $domain, $context);

        if ($activation->domain !== $domain) {
            $this->deny($license, 'verification_failed', $domain, $context, 'domain_mismatch', $activation);

            throw new LicenseServerException('domain_mismatch', 'This installation is not registered for this domain.', 403);
        }

        $this->assertUsable($license, $domain, $context, 'verification_failed', $activation);

        $activation->update([
            'last_checked_at' => now(),
            'ip_address' => $context['ip'] ?? $activation->ip_address,
            'product_version' => $context['version'] ?? $activation->product_version,
        ]);

        return ['license' => $license, 'activation' => $activation];
    }

    /**
     * @param  array{ip?: string|null}  $context
     */
    public function deactivate(string $key, string $token, array $context = []): License
    {
        $license = $this->findOrFail($key);
        $activation = $this->activationOrFail($license, $token, null, $context);

        $activation->update(['deactivated_at' => now(), 'deactivation_reason' => 'Deactivated from the installation']);
        $this->event($license, 'deactivated', $activation, $activation->domain, $context, ['by' => 'installation']);

        return $license;
    }

    /**
     * The signed body every successful response carries. Installed scripts
     * cache it and keep working until grace_until if the server goes away.
     *
     * @return array<string, mixed>
     */
    public function statusPayload(License $license, ?LicenseActivation $activation = null): array
    {
        $checkHours = max(1, (int) config('licensing.check_interval_hours', 24));
        $graceUntil = now()->addDays($license->grace_days);

        if ($license->expires_at && $license->expires_at->lt($graceUntil)) {
            $graceUntil = $license->expires_at->copy();
        }

        return [
            'valid' => $license->isUsable(),
            'status' => $license->validationState(),
            'license_key' => $license->license_key,
            'product' => $license->product?->slug,
            'license_type' => $license->license_type,
            'licensee' => $license->holderName(),
            'domain' => $activation?->domain,
            'instance_id' => $activation?->instance_id,
            'activation_id' => $activation?->id,
            'activations_used' => $license->usedActivationCount(),
            'activations_limit' => $license->max_activations,
            'expires_at' => $license->expires_at?->toIso8601String(),
            'support_until' => $license->support_until?->toDateString(),
            'updates_access' => $license->canReceiveUpdates(),
            'issued_at' => now()->toIso8601String(),
            'next_check_at' => now()->addHours($checkHours)->toIso8601String(),
            'grace_until' => $graceUntil->toIso8601String(),
        ];
    }

    public function findOrFail(string $key): License
    {
        $license = License::with('product')->where('license_key', LicenseKeyGenerator::normalize($key))->first();

        if (! $license) {
            throw new LicenseServerException('invalid_key', 'This licence key does not exist.', 404);
        }

        return $license;
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function activationOrFail(License $license, string $token, ?string $domain, array $context): LicenseActivation
    {
        $activation = $license->activations()->where('token_hash', hash('sha256', $token))->first();

        if (! $activation || ! $activation->isActive()) {
            $this->deny($license, 'verification_failed', $domain, $context, 'activation_not_found', $activation);

            throw new LicenseServerException('activation_not_found', 'This installation is no longer activated. Please activate the licence again.', 403);
        }

        return $activation;
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function assertUsable(License $license, ?string $domain, array $context, string $event, ?LicenseActivation $activation = null): void
    {
        $state = $license->validationState();

        if ($state === 'valid') {
            return;
        }

        $this->deny($license, $event, $domain, $context, $state, $activation);

        throw new LicenseServerException($state, match ($state) {
            'revoked' => 'This licence has been revoked.',
            'suspended' => 'This licence is suspended. Please contact support.',
            default => 'This licence expired on '.$license->expiryLabel().'. Renew it to continue.',
        }, 403);
    }

    private function domainOrFail(string $input): string
    {
        $domain = DomainNormalizer::normalize($input);

        if ($domain === null) {
            throw new LicenseServerException('invalid_domain', 'The domain reported by this installation is not valid.', 422);
        }

        return $domain;
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function deny(License $license, string $event, ?string $domain, array $context, string $reason, ?LicenseActivation $activation = null): void
    {
        $this->event($license, $event, $activation, $domain, $context, ['reason' => $reason]);
    }

    /**
     * @param  array<string, mixed>  $context
     * @param  array<string, mixed>  $meta
     */
    private function event(License $license, string $event, ?LicenseActivation $activation, ?string $domain, array $context, array $meta = []): void
    {
        LicenseEvent::create([
            'license_id' => $license->id,
            'license_activation_id' => $activation?->id,
            'event' => $event,
            'domain' => $domain,
            'ip_address' => $context['ip'] ?? null,
            'meta' => array_filter($meta + ['version' => $context['version'] ?? null], fn ($v) => $v !== null),
        ]);
    }
}
