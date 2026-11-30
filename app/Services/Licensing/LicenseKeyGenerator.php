<?php

namespace App\Services\Licensing;

use App\Models\License;

/**
 * Generates unpredictable licence keys: a prefix followed by 100 bits of
 * CSPRNG output in Crockford base32 (no I, L, O or U, so keys survive being
 * read aloud or retyped), e.g. FORGE-7KQ2M-9XJ4T-B0WRH-PZ63D.
 */
class LicenseKeyGenerator
{
    private const ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

    public function generate(): string
    {
        do {
            $key = $this->candidate();
        } while (License::where('license_key', $key)->exists());

        return $key;
    }

    public static function normalize(string $key): string
    {
        return strtoupper(trim($key));
    }

    private function candidate(): string
    {
        $characters = '';

        // 20 characters x 5 bits = 100 bits of entropy.
        for ($i = 0; $i < 20; $i++) {
            $characters .= self::ALPHABET[random_int(0, 31)];
        }

        $prefix = strtoupper((string) config('licensing.key_prefix', 'FORGE'));

        return ltrim($prefix.'-'.implode('-', str_split($characters, 5)), '-');
    }
}
