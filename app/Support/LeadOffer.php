<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;

/**
 * The offer shown to visitors in exchange for their email, and the postal
 * address that marketing emails must carry. Both are set in Admin → Email.
 */
class LeadOffer
{
    public const FIELDS = ['lead_offer_enabled', 'lead_offer_title', 'lead_offer_text', 'lead_offer_reward', 'postal_address'];

    private const CACHE_KEY = 'settings.lead_offer';

    /**
     * @return array<string, string>
     */
    public static function all(): array
    {
        try {
            return Cache::rememberForever(self::CACHE_KEY, fn () => Setting::whereIn('key', self::FIELDS)
                ->pluck('value', 'key')->map(fn ($value) => (string) $value)->all());
        } catch (\Throwable) {
            return [];
        }
    }

    public static function get(string $key): string
    {
        return trim(self::all()[$key] ?? '');
    }

    public static function isEnabled(): bool
    {
        return self::get('lead_offer_enabled') === '1' && self::get('lead_offer_title') !== '';
    }

    public static function postalAddress(): string
    {
        return self::get('postal_address');
    }

    public static function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }
}
