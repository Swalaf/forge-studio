<?php

namespace App\Services\Licensing;

/**
 * Reduces whatever an installation reports ("https://www.Shop.example.com:8080/admin")
 * to the bare host the licence is locked to ("shop.example.com").
 */
class DomainNormalizer
{
    public static function normalize(?string $input): ?string
    {
        $input = strtolower(trim((string) $input));

        if ($input === '' || strlen($input) > 255) {
            return null;
        }

        if (! str_contains($input, '://')) {
            $input = 'http://'.$input;
        }

        $host = parse_url($input, PHP_URL_HOST);

        if (! is_string($host) || $host === '') {
            return null;
        }

        $host = rtrim(trim($host, '[]'), '.');

        if (str_starts_with($host, 'www.')) {
            $host = substr($host, 4);
        }

        if (preg_match('/[^\x20-\x7e]/', $host) && function_exists('idn_to_ascii')) {
            $host = idn_to_ascii($host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46) ?: '';
        }

        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return $host;
        }

        if (! filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) {
            return null;
        }

        return $host;
    }

    public static function isDevelopment(string $host): bool
    {
        foreach ((array) config('licensing.development_hosts', []) as $pattern) {
            $pattern = strtolower((string) $pattern);

            if ($pattern === $host) {
                return true;
            }

            if (str_starts_with($pattern, '.') && str_ends_with($host, $pattern)) {
                return true;
            }
        }

        return false;
    }
}
