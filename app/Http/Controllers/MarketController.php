<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Coupon;
use App\Models\Product;
use App\Models\Review;
use App\Services\Growth\DeveloperCredibility;
use App\Services\Reviews\MarketplaceStats;
use App\Services\Reviews\ReviewStats;
use App\Services\Reviews\ReviewSubmitter;
use App\Support\BuyerNeeds;
use App\Support\ReviewSettings;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

class MarketController extends Controller
{
    public function __construct(private DeveloperCredibility $credibility) {}

    public function home(): View
    {
        $featured = Product::software()->live()->where('is_featured', true)->with('author', 'banner')->latest('published_at')->take(3)->get();
        $popular = Product::software()->live()->with('author', 'banner')->orderByDesc('sales_count')->take(5)->get();
        $releases = Product::software()->live()->with('author', 'banner')->latest('published_at')->take(4)->get();
        $categories = Category::withCount(['products' => fn ($q) => $q->software()->live()])->orderBy('name')->get();

        return view('market.home', [
            'featured' => $featured,
            'popular' => $popular,
            'releases' => $releases,
            'categories' => $categories->where('products_count', '>', 0),
            'needs' => BuyerNeeds::live(),
            'marketplace' => MarketplaceStats::all(),
            'testimonials' => ReviewSettings::get('show_testimonials') ? $this->testimonials() : collect(),
            'credibility' => ReviewSettings::get('show_developers') ? $this->credibility->all() : null,
            'totalLive' => Product::software()->live()->count(),
        ]);
    }

    /**
     * Featured reviews first, then the newest. A low rating is not left out.
     *
     * @return Collection<int, Review>
     */
    private function testimonials(): Collection
    {
        $ids = Cache::remember('home.testimonials', now()->addHour(), fn () => Review::published()
            ->whereHas('product', fn ($query) => $query->software()->live())
            ->orderByDesc('is_featured')->orderByRaw('coalesce(reviewed_on, published_at) desc')->limit(9)->pluck('id')->all());

        return Review::published()->with('product', 'customer')->findMany($ids)->sortBy(fn (Review $review) => array_search($review->id, $ids, true))->values();
    }

    /** Every script that can be tried before paying. */
    public function demos(): View
    {
        return view('market.demos', [
            'products' => Product::software()->live()->whereNotNull('demo_url')->where('demo_url', '!=', '')
                ->with('banner')->orderByDesc('sales_count')->get()
                ->sortBy(fn (Product $product) => blank($product->demo_credentials))->values(),
        ]);
    }

    public function browse(Request $request): View
    {
        $query = Product::software()->live()->with(['author', 'category', 'banner']);

        if ($search = $request->string('q')->trim()->value()) {
            $query->where(fn ($q) => $q->where('title', 'like', "%{$search}%")->orWhere('tagline', 'like', "%{$search}%"));
        }

        if ($categorySlug = $request->string('category')->value()) {
            $query->whereHas('category', fn ($q) => $q->where('slug', $categorySlug));
        }

        $sort = $request->string('sort')->value() ?: 'best_selling';
        match ($sort) {
            'newest' => $query->latest('published_at'),
            'price_low' => $query->orderByRaw(...Product::currentPriceSql()),
            'top_rated' => $query->orderByDesc('rating_avg')->orderByDesc('rating_count'),
            default => $query->orderByDesc('sales_count'),
        };

        $products = $query->paginate(12)->withQueryString();
        $categories = Category::withCount(['products' => fn ($q) => $q->software()->live()])->orderBy('name')->get();

        return view('market.browse', [
            'products' => $products,
            'categories' => $categories,
            'sort' => $sort,
            'view' => $request->string('view')->value() === 'list' ? 'list' : 'grid',
        ]);
    }

    public function show(Request $request, Product $product): View
    {
        abort_unless($product->status === 'live' && $product->listing_type === 'software', 404);

        $product->increment('view_count');

        // Coupon links (?coupon=CODE) carry the code through to checkout.
        if (is_string($request->query('coupon')) && $linked = Coupon::findByCode($request->query('coupon'))) {
            $request->session()->put('coupon', $linked->code);
        }
        $product->load(['author', 'category', 'banner']);
        $user = $request->user();

        return view('market.product', [
            'product' => $product,
            'reviews' => ReviewController::listFor($product, $request),
            'summary' => ReviewStats::for($product->id),
            'seoReviews' => $product->reviews()->published()->whereNotNull('rating')->whereIn('source', Review::WRITTEN_HERE)->with('customer')->latest('published_at')->take(5)->get(),
            'canReview' => $user?->isCustomer() && ReviewSubmitter::licenceFor($user, $product) !== null,
            'myReview' => $user ? $product->reviews()->with('media')->where('customer_id', $user->id)->first() : null,
            'recentPurchases' => $product->recentPurchases(),
            'coupon' => Coupon::advertisedFor($product),
            'bundles' => $product->bundles()->live()->with('products')->get()->filter->isAvailable()->values(),
            'articles' => $product->articles()->published()->latest('publish_at')->take(5)->get(),
            'video' => $product->videos()->where('show_on_product', true)->latest('published_at')->first(),
            'related' => Product::live()->where('category_id', $product->category_id)
                ->where('id', '!=', $product->id)->take(4)->get(),
        ]);
    }
}
