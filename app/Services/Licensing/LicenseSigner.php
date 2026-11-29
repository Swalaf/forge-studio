<?php

namespace App\Services\Licensing;

use RuntimeException;

/**
 * Signs licence-server responses with Ed25519 so an installed script can
 * verify, with only the public key, that a cached answer really came from
 * this server. That is what makes the offline grace period safe: a buyer
 * cannot hand-craft a "valid until" token.
 */
class LicenseSigner
{
    public function isConfigured(): bool
    {
        return $this->secretKey() !== null;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{payload: string, signature: string|null, algorithm: string}
     */
    public function sign(array $payload): array
    {
        $encoded = self::base64UrlEncode((string) json_encode($payload, JSON_UNESCAPED_SLASHES));
        $secret = $this->secretKey();

        return [
            'payload' => $encoded,
            'signature' => $secret ? self::base64UrlEncode(sodium_crypto_sign_detached($encoded, $secret)) : null,
            'algorithm' => 'ed25519',
        ];
    }

    public function verify(string $encodedPayload, string $signature): bool
    {
        $public = $this->publicKey();

        if ($public === null) {
            return false;
        }

        return sodium_crypto_sign_verify_detached(self::base64UrlDecode($signature), $encodedPayload, $public);
    }

    /**
     * False when LICENSE_SIGNING_PUBLIC_KEY was copied from a different pair.
     */
    public function keysMatch(): bool
    {
        $secret = $this->secretKey();
        $public = $this->publicKey();

        return $secret !== null && $public !== null && hash_equals(sodium_crypto_sign_publickey_from_secretkey($secret), $public);
    }

    /**
     * @return array{secret: string, public: string}
     */
    public static function generateKeyPair(): array
    {
        $pair = sodium_crypto_sign_keypair();

        return [
            'secret' => base64_encode(sodium_crypto_sign_secretkey($pair)),
            'public' => base64_encode(sodium_crypto_sign_publickey($pair)),
        ];
    }

    public function publicKey(): ?string
    {
        $configured = config('licensing.signing_public_key');

        if (is_string($configured) && $configured !== '') {
            return $this->decodeKey($configured, SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES);
        }

        $secret = $this->secretKey();

        return $secret ? sodium_crypto_sign_publickey_from_secretkey($secret) : null;
    }

    private function secretKey(): ?string
    {
        $configured = config('licensing.signing_secret_key');

        if (! is_string($configured) || $configured === '') {
            return null;
        }

        return $this->decodeKey($configured, SODIUM_CRYPTO_SIGN_SECRETKEYBYTES);
    }

    private function decodeKey(string $value, int $length): string
    {
        $decoded = base64_decode($value, true);

        if ($decoded === false || strlen($decoded) !== $length) {
            throw new RuntimeException('Licence signing key is not a valid base64 Ed25519 key. Run php artisan license:keygen.');
        }

        return $decoded;
    }

    public static function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    public static function base64UrlDecode(string $value): string
    {
        return (string) base64_decode(strtr($value, '-_', '+/'), true);
    }
}
