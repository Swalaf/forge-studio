<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Coupon;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MarketController extends Controller
{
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
            'categories' => $categories,
            'averageRating' => Product::where('rating_count', '>', 0)->avg('rating_avg'),
            'totalLive' => Product::software()->live()->count(),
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
            'top_rated' => $query->orderByDesc('rating_avg'),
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
        $reviews = $product->reviews()->where('status', 'published')->with('customer')->latest()->take(10)->get();

        $ratingBars = [];
        for ($star = 5; $star >= 1; $star--) {
            $count = $product->reviews()->where('status', 'published')->where('rating', $star)->count();
            $pct = $product->rating_count ? round($count / $product->rating_count * 100) : 0;
            $ratingBars[] = ['stars' => $star, 'pct' => $pct];
        }

        return view('market.product', [
            'product' => $product,
            'reviews' => $reviews,
            'ratingBars' => $ratingBars,
            'verifiedBuyerIds' => $product->licenses()->whereIn('customer_id', $reviews->pluck('customer_id'))->pluck('customer_id')->all(),
            'canReview' => (bool) $request->user()?->licenses()->where('product_id', $product->id)->exists(),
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
