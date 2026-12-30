<?php

namespace App\Models;

use App\Support\LeadOffer;
use App\Support\Seo;
use App\Support\TrafficSource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * A policy page. Visitors only see the body the owner published; edits wait
 * in the draft until it is published again.
 */
class LegalPage extends Model
{
    public const PAGES = [
        'terms' => 'Terms of service',
        'refunds' => 'Refund policy',
        'privacy' => 'Privacy policy',
        'sellers' => 'Author agreement',
    ];

    /** Marks a decision only the owner can make. */
    public const GAP = '[FILL';

    private const CACHE_KEY = 'legal.published';

    protected $fillable = ['slug', 'draft'];

    protected static function booted(): void
    {
        static::saved(fn () => Cache::memo()->forget(self::CACHE_KEY));
        static::deleted(fn () => Cache::memo()->forget(self::CACHE_KEY));
    }

    protected function casts(): array
    {
        return ['published_at' => 'datetime'];
    }

    public static function forSlug(string $slug): self
    {
        return static::firstOrNew(['slug' => $slug], ['draft' => self::starter($slug)]);
    }

    /**
     * Pages visitors can open, slug => title. Used in the footer of every page.
     *
     * @return array<string, string>
     */
    public static function published(): array
    {
        try {
            $slugs = Cache::memo()->rememberForever(self::CACHE_KEY, fn () => static::whereNotNull('published_at')->pluck('slug')->all());
        } catch (\Throwable) {
            return [];
        }

        return array_intersect_key(self::PAGES, array_flip($slugs));
    }

    public function title(): string
    {
        return self::PAGES[$this->slug];
    }

    public function hasUnpublishedChanges(): bool
    {
        return $this->published_at !== null && $this->draft !== $this->body;
    }

    public function html(): string
    {
        return Str::markdown((string) $this->body, ['html_input' => 'strip', 'allow_unsafe_links' => false]);
    }

    /** A first draft that describes what this site really does. */
    private static function starter(string $slug): string
    {
        $email = trim((string) Setting::get('support_email'));

        return strtr(File::get(resource_path("legal/{$slug}.md")), [
            '{site}' => Seo::siteName(),
            '{url}' => url('/'),
            '{contact}' => $email !== '' ? $email : '[FILL: your support email]',
            '{address}' => LeadOffer::postalAddress() ?: '[FILL: your business address]',
            '{support_months}' => (int) config('support.free_months').' '.Str::plural('month', (int) config('support.free_months')),
            '{source_days}' => TrafficSource::SOURCE_COOKIE_DAYS,
            '{affiliate_days}' => (int) config('affiliates.cookie_days'),
        ]);
    }
}
