<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * Bachs hosted checkout (cards, NGN bank transfer, mobile money and crypto).
 * Docs: https://docs.bachs.io/guides/checkout/checkout-sessions
 */
class BachsClient
{
    public function isConfigured(): bool
    {
        return (string) config('services.bachs.secret_key') !== '';
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed> checkout_id, checkout_url, status, expires_at, ...
     */
    public function createCheckoutSession(array $payload): array
    {
        return $this->request()->post('/v1/checkout-sessions', $payload)->throw()->json();
    }

    /**
     * @return array<string, mixed>
     */
    public function retrieveCheckoutSession(string $checkoutId): array
    {
        return $this->request()->get('/v1/checkout-sessions/'.rawurlencode($checkoutId))->throw()->json();
    }

    /**
     * Verifies X-Bachs-Signature-V2 ("t=<ts>,v1=<hex>[,v1=<hex>]") or, failing that,
     * X-Bachs-Signature with X-Bachs-Timestamp: hex HMAC-SHA256 of "<timestamp>.<raw body>".
     * Deliveries more than 5 minutes from server time are rejected.
     */
    public function verifyWebhookSignature(string $payload, ?string $signatureV2, ?string $signatureV1, ?string $timestamp): bool
    {
        $secret = (string) config('services.bachs.webhook_secret');

        if ($secret === '') {
            return false;
        }

        $candidates = [];

        if ($signatureV2) {
            foreach (explode(',', $signatureV2) as $part) {
                [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');
                if ($key === 't') {
                    $timestamp = $value;
                } elseif ($key === 'v1' && $value !== '') {
                    $candidates[] = $value;
                }
            }
        } elseif ($signatureV1) {
            $candidates[] = $signatureV1;
        }

        if (! $candidates || ! ctype_digit((string) $timestamp) || abs(time() - (int) $timestamp) > 300) {
            return false;
        }

        $expected = hash_hmac('sha256', $timestamp.'.'.$payload, $secret);

        foreach ($candidates as $candidate) {
            if (hash_equals($expected, strtolower($candidate))) {
                return true;
            }
        }

        return false;
    }

    private function request(): PendingRequest
    {
        $key = (string) config('services.bachs.secret_key');
        $baseUrl = config('services.bachs.base_url')
            ?: (str_starts_with($key, 'sk_sandbox_') ? 'https://sandbox-api.bachs.io' : 'https://api.bachs.io');

        return Http::withToken($key)->acceptJson()->baseUrl($baseUrl)->timeout(20);
    }
}
