<?php

namespace App\Providers;

use App\Models\Category;
use App\Services\VirusScanning\ClamAvScanner;
use App\Services\VirusScanning\DisabledVirusScanner;
use App\Services\VirusScanning\VirusScanner;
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
        $this->app->bind(VirusScanner::class, fn (): VirusScanner => config('services.clamav.enabled')
            ? new ClamAvScanner((string) config('services.clamav.socket'), (float) config('services.clamav.timeout', 60))
            : new DisabledVirusScanner);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(5)
            ->by(Str::lower((string) $request->input('email')).'|'.$request->ip()));

        RateLimiter::for('license-api', fn (Request $request) => [
            Limit::perMinute((int) config('licensing.rate_limit_per_ip', 60))->by('ip|'.$request->ip()),
            Limit::perMinute((int) config('licensing.rate_limit_per_key', 20))
                ->by('key|'.Str::upper(trim((string) $request->input('license_key'))).'|'.$request->ip()),
        ]);

        View::composer('layouts.app', function ($view) {
            $view->with('navCategories', Category::withCount(['products' => fn ($q) => $q->live()])
                ->orderBy('name')->get());
        });
    }
}
