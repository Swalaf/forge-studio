<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;

/**
 * Everything the owner can change about reviews, badges and the homepage
 * credibility section, stored as one JSON setting on top of these defaults.
 */
class ReviewSettings
{
    private const SETTING = 'reviews_config';

    private const CACHE_KEY = 'settings.reviews';

    public const DEFAULTS = [
        'auto_publish' => false,
        'count_imported' => true,
        'requests_enabled' => false,
        'requests_enabled_at' => null,
        'request_trigger' => 'purchase',
        'request_days' => [3, 7, 14],
        'emails' => [
            ['subject' => 'How is {product} working for you?', 'body' => "Hi {name},\n\nYou have had {product} for a few days now. Could you spare a minute to tell other buyers what it is really like?\n\nGood or bad, your honest opinion helps. If something is not working, reply to this email and we will help you."],
            ['subject' => 'Your opinion on {product}', 'body' => "Hi {name},\n\nJust a reminder that we would like to hear how you find {product}. A star rating and one sentence is enough."],
            ['subject' => 'Last reminder: rate {product}', 'body' => "Hi {name},\n\nThis is the last time we will ask. If you have a minute, tell us how {product} did, whatever your rating."],
        ],
        'badges' => [
            'best_seller' => ['on' => true, 'min' => 10],
            'top_rated' => ['on' => true, 'min' => 5, 'rating' => 4.5],
            'trending' => ['on' => true, 'min' => 3, 'days' => 14],
            'most_reviewed' => ['on' => true, 'min' => 5],
            'popular' => ['on' => true, 'min' => 5],
            'new_release' => ['on' => true, 'days' => 30],
            'recently_updated' => ['on' => true, 'days' => 30],
            'featured' => ['on' => true],
            'studio_original' => ['on' => true],
            'verified_product' => ['on' => true],
            'developer_supported' => ['on' => true],
        ],
        'badges_per_card' => 2,
        'show_testimonials' => true,
        'show_developers' => true,
        'youtube_url' => 'https://www.youtube.com/channel/UCDrsIxESEhsj4Sb584BideA/',
    ];

    /** @return array<string, mixed> */
    public static function all(): array
    {
        try {
            $saved = Cache::memo()->rememberForever(self::CACHE_KEY, fn () => json_decode((string) Setting::get(self::SETTING, '{}'), true) ?: []);
        } catch (\Throwable) {
            $saved = [];
        }

        $all = array_merge(self::DEFAULTS, $saved);
        $all['badges'] = array_replace_recursive(self::DEFAULTS['badges'], $saved['badges'] ?? []);

        return $all;
    }

    public static function get(string $key): mixed
    {
        return data_get(self::all(), $key);
    }

    /** @param  array<string, mixed>  $values */
    public static function put(array $values): void
    {
        $saved = json_decode((string) Setting::get(self::SETTING, '{}'), true) ?: [];
        Setting::put(self::SETTING, json_encode(array_merge($saved, $values), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), 'reviews');
        Cache::memo()->forget(self::CACHE_KEY);
    }
}
