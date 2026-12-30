<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Site-wide SEO values: the brand name used in titles and structured data,
 * the default description, and the Google Search Console verification code.
 */
class Seo
{
    public const VERIFICATION_SETTING = 'google_site_verification';

    public const BING_SETTING = 'bing_site_verification';

    public static function siteName(): string
    {
        return self::setting('site_name') ?: (string) config('app.name', 'Forge Market');
    }

    public static function defaultDescription(): string
    {
        return 'Buy production-ready PHP & Laravel scripts with genuine licence keys, free updates, developer support and optional installation. Pay by card, bank transfer or crypto, from any country.';
    }

    public static function verificationCode(): ?string
    {
        return self::cleanVerification(self::setting(self::VERIFICATION_SETTING));
    }

    public static function bingVerificationCode(): ?string
    {
        return self::cleanVerification(self::setting(self::BING_SETTING));
    }

    /** Accepts the bare code or the whole <meta name="google-site-verification" ...> tag Google shows. */
    public static function cleanVerification(?string $value): ?string
    {
        $value = trim((string) $value);
        if (preg_match('/content\s*=\s*["\']([^"\']+)["\']/i', $value, $m)) {
            $value = $m[1];
        }

        return preg_match('/^[A-Za-z0-9_\-]{10,100}$/', $value) ? $value : null;
    }

    /** One clean line of plain text for meta descriptions (max ~160 chars). */
    public static function describe(?string ...$candidates): string
    {
        foreach ($candidates as $text) {
            $text = trim(preg_replace('/\s+/', ' ', strip_tags((string) $text)));
            if ($text !== '') {
                return Str::limit($text, 157, '…');
            }
        }

        return self::defaultDescription();
    }

    public static function absolute(?string $url): ?string
    {
        if (! $url) {
            return null;
        }

        return Str::startsWith($url, ['http://', 'https://']) ? $url : url($url);
    }

    public static function forget(): void
    {
        Cache::memo()->forget('seo.settings');
    }

    private static function setting(string $key): ?string
    {
        try {
            $all = Cache::memo()->rememberForever('seo.settings', fn () => [
                'site_name' => Setting::get('site_name'),
                self::VERIFICATION_SETTING => Setting::get(self::VERIFICATION_SETTING),
                self::BING_SETTING => Setting::get(self::BING_SETTING),
            ]);
        } catch (\Throwable) {
            return null;
        }

        return $all[$key] ?? null;
    }
}
