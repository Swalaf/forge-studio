<?php

namespace App\Services\Reviews;

use App\Models\Product;
use App\Models\Review;
use App\Support\ReviewSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;

/**
 * The only place ratings are calculated. Results are cached per product and
 * recalculated whenever one of its reviews changes; products.rating_avg and
 * rating_count hold a copy so lists need no extra queries.
 *
 * @phpstan-type Summary array{average: ?float, ratings: int, reviews: int, testimonials: int, verified: int, imported: int, with_media: int, stars: array<int, array{count: int, pct: int}>, categories: array<string, array{label: string, average: float, count: int}>, site_average: ?float, site_ratings: int}
 */
class ReviewStats
{
    /** @return Summary */
    public static function for(int $productId): array
    {
        return Cache::rememberForever(self::key($productId), fn () => self::calculate($productId));
    }

    public static function refresh(int $productId): void
    {
        Cache::forget(self::key($productId));
        Cache::memo()->forget(MarketplaceStats::CACHE_KEY);
        Cache::forget('home.testimonials');
        $summary = self::for($productId);

        // Written directly so a review does not count as a product edit.
        Product::whereKey($productId)->toBase()->update(['rating_avg' => $summary['average'] ?? 0, 'rating_count' => $summary['ratings']]);
    }

    public static function refreshAll(): void
    {
        Product::query()->pluck('id')->each(fn (int $id) => self::refresh($id));
    }

    private static function key(int $productId): string
    {
        return 'reviews.summary.'.$productId;
    }

    /** @return Summary */
    private static function calculate(int $productId): array
    {
        $published = fn (): Builder => Review::published()->where('product_id', $productId);
        $counted = fn (): Builder => $published()->whereNotNull('rating')
            ->when(! ReviewSettings::get('count_imported'), fn (Builder $query) => $query->whereIn('source', Review::WRITTEN_HERE));

        $byStar = $counted()->selectRaw('rating, count(*) as total')->groupBy('rating')->pluck('total', 'rating');
        $ratings = (int) $byStar->sum();
        $stars = [];
        for ($star = 5; $star >= 1; $star--) {
            $count = (int) ($byStar[$star] ?? 0);
            $stars[$star] = ['count' => $count, 'pct' => $ratings ? (int) round($count / $ratings * 100) : 0];
        }

        $columns = collect(Review::CATEGORIES)->keys()->flatMap(fn (string $key) => ["avg(rating_{$key}) as avg_{$key}", "count(rating_{$key}) as count_{$key}"]);
        $row = $published()->toBase()->selectRaw($columns->implode(', '))->first();
        $categories = [];
        foreach (Review::CATEGORIES as $key => $label) {
            if ($count = (int) $row->{'count_'.$key}) {
                $categories[$key] = ['label' => $label, 'average' => round((float) $row->{'avg_'.$key}, 1), 'count' => $count];
            }
        }

        $here = $published()->whereNotNull('rating')->whereIn('source', Review::WRITTEN_HERE);

        return [
            'average' => $ratings ? round((float) $counted()->avg('rating'), 2) : null,
            'ratings' => $ratings,
            'reviews' => $published()->count(),
            'testimonials' => $published()->whereNull('rating')->count(),
            'verified' => $published()->where('is_verified', true)->count(),
            'imported' => $published()->whereNotIn('source', Review::WRITTEN_HERE)->count(),
            'with_media' => $published()->has('media')->count(),
            'stars' => $stars,
            'categories' => $categories,
            'site_average' => $here->exists() ? round((float) $here->avg('rating'), 1) : null,
            'site_ratings' => $here->count(),
        ];
    }
}
