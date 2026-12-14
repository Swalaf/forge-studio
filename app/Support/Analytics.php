<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;

/**
 * Google Analytics 4 measurement ID, set by the owner in Admin → Settings
 * (falls back to GOOGLE_ANALYTICS_ID in .env). Cached so pages don't hit
 * the database for it on every request.
 */
class Analytics
{
    public const SETTING = 'google_analytics_id';

    private const CACHE_KEY = 'settings.google_analytics_id';

    public static function measurementId(): ?string
    {
        try {
            $id = Cache::rememberForever(self::CACHE_KEY, fn () => (string) Setting::get(self::SETTING, ''));
        } catch (\Throwable) {
            $id = '';
        }

        $id = $id !== '' ? $id : (string) config('services.google_analytics.id');

        return self::isValid($id) ? strtoupper($id) : null;
    }

    public static function isValid(?string $id): bool
    {
        return (bool) preg_match('/^G-[A-Z0-9]{4,20}$/i', (string) $id);
    }

    public static function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /** Admins are left out so the owner's own clicks don't skew the numbers. */
    public static function shouldTrack(): bool
    {
        return self::measurementId() !== null && auth()->user()?->role !== 'admin';
    }
}
