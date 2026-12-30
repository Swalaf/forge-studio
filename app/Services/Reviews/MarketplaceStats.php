<?php

namespace App\Services\Reviews;

use App\Models\License;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Support\ReviewSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * The one source of truth for sales figures and badges. A sale is a script on
 * a paid order; refunded, cancelled, failed and unpaid orders do not count, and
 * neither do licences issued by hand or support renewals. Sales made elsewhere
 * count only after an admin confirms them. products.sales_count holds the total.
 */
class MarketplaceStats
{
    public const CACHE_KEY = 'marketplace.stats';

    /** Smaller numbers are left out in public, because they inform nobody. */
    public const MIN_SHOWN = 5;

    /** Strongest first: a card has room for only the first few. */
    public const BADGES = [
        'best_seller' => ['Best seller', 'gold', 'The script with the most sales'],
        'top_rated' => ['Top rated', 'gold', 'A high average from enough ratings'],
        'trending' => ['Trending', 'accent', 'Several recent sales'],
        'most_reviewed' => ['Most reviewed', 'accent', 'The script with the most reviews'],
        'popular' => ['Popular', 'accent', 'Enough sales in total'],
        'new_release' => ['New release', 'ok', 'Published recently'],
        'recently_updated' => ['Recently updated', 'ok', 'A new version came out recently'],
        'featured' => ['Featured', 'dark', 'Chosen by you on the product form'],
        'studio_original' => ['Studio Original', 'dark', 'Built by the studio'],
        'verified_product' => ['Verified product', 'info', 'Its current version was checked and approved'],
        'developer_supported' => ['Developer supported', 'info', 'Offers paid support after the free period'],
    ];

    public static function paidItems(): Builder
    {
        return OrderItem::query()->where('kind', 'product')->whereHas('order', fn (Builder $query) => $query->sales());
    }

    public static function refresh(Product $product): void
    {
        $paid = self::paidItems()->where('product_id', $product->id)->count();
        $total = $paid + ($product->direct_sales_confirmed_at ? $product->direct_sales_count : 0);

        Product::whereKey($product->id)->toBase()->update(['sales_count' => $total]);
        $product->forceFill(['sales_count' => $total])->syncOriginalAttribute('sales_count');
        Cache::memo()->forget(self::CACHE_KEY);
    }

    public static function refreshForOrder(Order $order): void
    {
        Product::whereIn('id', $order->items()->whereNotNull('product_id')->select('product_id'))->get()->each(fn (Product $product) => self::refresh($product));
    }

    /**
     * How the figures differ and why, for the admin.
     *
     * @return Collection<int, array{product: Product, paid: int, direct: int, confirmed: bool, unpaid: int, refunded: int, licences: int, issued_by_hand: int}>
     */
    public static function reconciliation(): Collection
    {
        $items = OrderItem::where('kind', 'product')->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('orders.is_test', false)
            ->selectRaw('order_items.product_id, orders.status, count(*) as total')->groupBy('order_items.product_id', 'orders.status')->toBase()->get()->groupBy('product_id');
        $licences = License::selectRaw('product_id, count(*) as total, sum(case when order_item_id is null then 1 else 0 end) as by_hand')->groupBy('product_id')->toBase()->get()->keyBy('product_id');

        return Product::software()->orderBy('title')->get()->map(function (Product $product) use ($items, $licences): array {
            $byStatus = ($items[$product->id] ?? collect())->pluck('total', 'status');

            return [
                'product' => $product,
                'paid' => (int) ($byStatus['paid'] ?? 0),
                'direct' => $product->direct_sales_count,
                'confirmed' => $product->direct_sales_confirmed_at !== null,
                'unpaid' => (int) $byStatus->except(['paid', 'refunded'])->sum(),
                'refunded' => (int) ($byStatus['refunded'] ?? 0),
                'licences' => (int) ($licences[$product->id]->total ?? 0),
                'issued_by_hand' => (int) ($licences[$product->id]->by_hand ?? 0),
            ];
        });
    }

    public static function totalSales(): int
    {
        return self::all()['total_sales'];
    }

    /** @return list<array{key: string, label: string, tone: string}> */
    public static function badges(Product $product, ?int $limit = null): array
    {
        $keys = self::all()['badges'][$product->id] ?? [];

        return array_map(fn (string $key) => ['key' => $key, 'label' => self::BADGES[$key][0], 'tone' => self::BADGES[$key][1]], array_slice($keys, 0, $limit));
    }

    /** @return array{total_sales: int, direct_sales: int, average: ?float, ratings: int, badges: array<int, list<string>>} */
    public static function all(): array
    {
        return Cache::memo()->remember(self::CACHE_KEY, now()->addMinutes(10), function (): array {
            $products = Product::software()->live()->get();
            $ratings = (int) $products->sum('rating_count');

            return [
                'total_sales' => (int) $products->sum('sales_count'),
                'direct_sales' => (int) $products->whereNotNull('direct_sales_confirmed_at')->sum('direct_sales_count'),
                'average' => $ratings ? round($products->sum(fn (Product $product) => $product->rating_avg * $product->rating_count) / $ratings, 1) : null,
                'ratings' => $ratings,
                'badges' => self::allBadges($products),
            ];
        });
    }

    /**
     * @param  Collection<int, Product>  $products
     * @return array<int, list<string>>
     */
    private static function allBadges(Collection $products): array
    {
        $rules = ReviewSettings::get('badges');
        $recent = self::paidItems()->whereHas('order', fn (Builder $query) => $query->where('paid_at', '>=', now()->subDays((int) $rules['trending']['days'])))
            ->selectRaw('product_id, count(*) as total')->groupBy('product_id')->pluck('total', 'product_id');
        $products->load(['versions' => fn ($query) => $query->where('status', 'approved')]);
        $mostSales = (int) $products->max('sales_count');
        $mostReviews = (int) $products->max('rating_count');

        return $products->mapWithKeys(function (Product $product) use ($rules, $recent, $mostSales, $mostReviews): array {
            $isNew = $product->published_at?->gte(now()->subDays((int) $rules['new_release']['days'])) ?? false;
            $lastUpdate = $product->versions->count() > 1 ? $product->versions->max(fn ($version) => $version->reviewed_at ?? $version->created_at) : null;

            $earned = [
                'best_seller' => $product->sales_count === $mostSales && $mostSales >= $rules['best_seller']['min'],
                'top_rated' => $product->rating_count >= $rules['top_rated']['min'] && $product->rating_avg >= $rules['top_rated']['rating'],
                'trending' => ($recent[$product->id] ?? 0) >= $rules['trending']['min'],
                'most_reviewed' => $product->rating_count === $mostReviews && $mostReviews >= $rules['most_reviewed']['min'],
                'popular' => $product->sales_count >= $rules['popular']['min'],
                'new_release' => $isNew,
                'recently_updated' => ! $isNew && $lastUpdate?->gte(now()->subDays((int) $rules['recently_updated']['days'])),
                'featured' => $product->is_featured,
                'studio_original' => $product->is_studio_original,
                'verified_product' => $product->versions->contains('version', $product->current_version),
                'developer_supported' => $product->supportPackages() !== [],
            ];

            return [$product->id => array_values(array_filter(array_keys(self::BADGES), fn (string $key) => $rules[$key]['on'] && $earned[$key]))];
        })->all();
    }
}
