<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Works out where a visitor came from (campaign tags, ad click IDs, affiliate
 * link or referring site) and hands it to the lead or order they create.
 */
class TrafficSource
{
    public const SESSION_KEY = 'traffic';

    public const SOURCE_COOKIE = 'forge_source';

    public const SOURCE_COOKIE_DAYS = 90;

    /** Written by the cookie banner in the browser, so it is not encrypted. */
    public const CONSENT_COOKIE = 'forge_consent';

    /** Referring domain (and its subdomains) => [source, medium]. First match wins. */
    private const REFERRERS = [
        'gemini.google.com' => ['gemini', 'ai'],
        'copilot.microsoft.com' => ['copilot', 'ai'],
        'chatgpt.com' => ['chatgpt', 'ai'],
        'chat.openai.com' => ['chatgpt', 'ai'],
        'perplexity.ai' => ['perplexity', 'ai'],
        'claude.ai' => ['claude', 'ai'],
        'youtube.com' => ['youtube', 'video'],
        'youtu.be' => ['youtube', 'video'],
        'bing.com' => ['bing', 'organic'],
        'duckduckgo.com' => ['duckduckgo', 'organic'],
        'search.yahoo.com' => ['yahoo', 'organic'],
        'ecosia.org' => ['ecosia', 'organic'],
        'facebook.com' => ['facebook', 'social'],
        'instagram.com' => ['instagram', 'social'],
        'linkedin.com' => ['linkedin', 'social'],
        'lnkd.in' => ['linkedin', 'social'],
        'reddit.com' => ['reddit', 'social'],
        'tiktok.com' => ['tiktok', 'social'],
        't.co' => ['x', 'social'],
        'x.com' => ['x', 'social'],
        'twitter.com' => ['x', 'social'],
        'whatsapp.com' => ['whatsapp', 'social'],
        't.me' => ['telegram', 'social'],
    ];

    /** Payment pages send buyers back to us; that is not where the sale came from. */
    private const IGNORED_REFERRERS = ['stripe.com', 'paystack.com', 'paystack.co', 'bachs.io', 'accounts.google.com'];

    /**
     * An explicit campaign on this URL, which always wins over earlier sources.
     *
     * @return array{source: string, medium: string, campaign: ?string, content: ?string}|null
     */
    public static function fromCampaign(Request $request): ?array
    {
        $campaign = self::clean($request->query('utm_campaign'), 150);
        $content = self::clean($request->query('utm_content'), 150);

        if ($source = self::clean($request->query('utm_source'))) {
            // ChatGPT and others tag links with only their own domain as the source.
            [$source, $medium] = self::REFERRERS[$source] ?? [$source, 'campaign'];

            return self::make($source, self::clean($request->query('utm_medium')) ?? $medium, $campaign, $content);
        }

        if ($request->query('gclid')) {
            return self::make('google', 'cpc', $campaign, $content);
        }

        if ($ref = self::clean($request->query('ref'))) {
            return User::where('affiliate_code', $ref)->exists()
                ? self::make('affiliate', 'referral', $ref, $content)
                : self::make($ref, 'referral', $campaign, $content);
        }

        return null;
    }

    /**
     * @return array{source: string, medium: string, campaign: ?string, content: ?string}|null
     */
    public static function fromReferrer(Request $request): ?array
    {
        $host = Str::lower((string) parse_url((string) $request->headers->get('referer'), PHP_URL_HOST));
        $host = Str::chopStart($host, 'www.');

        if ($host === '' || $host === Str::chopStart(Str::lower($request->getHost()), 'www.')) {
            return null;
        }

        foreach (self::IGNORED_REFERRERS as $domain) {
            if (self::matches($host, $domain)) {
                return null;
            }
        }

        foreach (self::REFERRERS as $domain => [$source, $medium]) {
            if (self::matches($host, $domain)) {
                return self::make($source, $medium);
            }
        }

        // Google search uses a country domain in many places (google.com.ng, google.co.uk).
        if (preg_match('/^google\.[a-z]{2,3}(\.[a-z]{2})?$/', $host)) {
            return self::make('google', 'organic');
        }

        return self::make(Str::limit($host, 100, ''), 'referral');
    }

    /**
     * @return array{source: string, medium: string, campaign: ?string, content: ?string}|null
     */
    public static function remembered(Request $request): ?array
    {
        $saved = json_decode((string) $request->cookie(self::SOURCE_COOKIE), true);

        if (! is_array($saved) || ! is_string($saved['source'] ?? null) || ! is_string($saved['medium'] ?? null)) {
            return null;
        }

        return self::make($saved['source'], $saved['medium'], $saved['campaign'] ?? null, $saved['content'] ?? null);
    }

    /**
     * @return array{source: string, medium: string, campaign: ?string, content: ?string}
     */
    public static function direct(): array
    {
        return self::make('direct', 'none');
    }

    public static function hasConsent(Request $request): bool
    {
        return $request->cookie(self::CONSENT_COOKIE) === 'granted';
    }

    /**
     * Columns to save on a lead or order created during this visit.
     *
     * @return array<string, int|string|null>
     */
    public static function attributes(Request $request): array
    {
        $visit = $request->hasSession() ? $request->session()->get(self::SESSION_KEY) : null;

        if (! $visit) {
            return [];
        }

        return [
            'visit_id' => $visit['id'],
            'traffic_source' => $visit['source'],
            'traffic_medium' => $visit['medium'],
            'traffic_campaign' => $visit['campaign'],
            'traffic_content' => $visit['content'],
        ];
    }

    /**
     * @return array{source: string, medium: string, campaign: ?string, content: ?string}
     */
    private static function make(string $source, string $medium, ?string $campaign = null, ?string $content = null): array
    {
        return ['source' => $source, 'medium' => $medium, 'campaign' => $campaign, 'content' => $content];
    }

    private static function matches(string $host, string $domain): bool
    {
        return $host === $domain || str_ends_with($host, '.'.$domain);
    }

    private static function clean(mixed $value, int $max = 100): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = Str::lower(trim((string) preg_replace('/[^\pL\pN _.\-+|:]+/u', '', $value)));

        return $value === '' ? null : Str::substr($value, 0, $max);
    }
}
