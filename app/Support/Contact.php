<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;

/**
 * The WhatsApp number buyers use for enquiries (floating chat button).
 * Set in Admin → Settings; falls back to WHATSAPP_NUMBER in .env.
 */
class Contact
{
    public const SETTING = 'whatsapp_number';

    private const CACHE_KEY = 'settings.whatsapp_number';

    public static function whatsappNumber(): ?string
    {
        try {
            $saved = Cache::memo()->rememberForever(self::CACHE_KEY, fn () => (string) Setting::get(self::SETTING, ''));
        } catch (\Throwable) {
            $saved = '';
        }

        return self::normalize($saved !== '' ? $saved : (string) config('services.whatsapp.number'));
    }

    /**
     * Digits in international format, as wa.me expects. A Nigerian local
     * number such as 0901 731 7245 becomes 2349017317245.
     */
    public static function normalize(?string $number): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $number);
        if (preg_match('/^0\d{10}$/', $digits)) {
            $digits = '234'.substr($digits, 1);
        }

        return strlen($digits) >= 8 && strlen($digits) <= 15 ? $digits : null;
    }

    /** A link that opens WhatsApp with the message already typed, or null when no number is set. */
    public static function whatsappUrl(string $message): ?string
    {
        $number = self::whatsappNumber();

        return $number ? 'https://wa.me/'.$number.'?text='.rawurlencode($message) : null;
    }

    public static function forget(): void
    {
        Cache::memo()->forget(self::CACHE_KEY);
    }
}
