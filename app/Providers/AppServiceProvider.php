<?php

namespace App\Providers;

use App\Models\Category;
use App\Models\Coupon;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(5)
            ->by(Str::lower((string) $request->input('email')).'|'.$request->ip()));

        RateLimiter::for('reviews', fn (Request $request) => [
            Limit::perMinute(10)->by('min|'.($request->user()?->id ?? $request->ip())),
            Limit::perDay(40)->by('day|'.($request->user()?->id ?? $request->ip())),
        ]);

        RateLimiter::for('license-api', fn (Request $request) => [
            Limit::perMinute((int) config('licensing.rate_limit_per_ip', 60))->by('ip|'.$request->ip()),
            Limit::perMinute((int) config('licensing.rate_limit_per_key', 20))
                ->by('key|'.Str::upper(trim((string) $request->input('license_key'))).'|'.$request->ip()),
        ]);

        View::composer('layouts.app', function ($view) {
            $view->with('navCategories', Category::withCount(['products' => fn ($q) => $q->live()])
                ->orderBy('name')->get()->where('products_count', '>', 0));
            $visitor = auth()->user();
            $view->with('siteOffer', $visitor === null || $visitor->isCustomer() ? Coupon::siteWide($visitor) : null);
        });
    }
}
