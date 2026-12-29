<?php

namespace App\Http\Middleware;

use App\Models\Visit;
use App\Support\TrafficSource;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Counts one visit per browsing session on the public site, with its source
 * and how far it got. The source is only remembered between sessions for
 * visitors who accepted cookies.
 */
class TrackVisit
{
    private const BOTS = '/bot|crawl|spider|slurp|preview|facebookexternalhit|whatsapp\/|curl|wget|python|headless|lighthouse|monitor|uptime|http-?client/i';

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($this->shouldTrack($request, $response)) {
            try {
                $this->track($request);
            } catch (\Throwable $e) {
                // Statistics must never break a page.
                report($e);
            }
        }

        return $response;
    }

    private function shouldTrack(Request $request, Response $response): bool
    {
        $agent = (string) $request->userAgent();

        return $request->isMethod('GET')
            && $request->route() !== null
            && ! $request->routeIs('admin.*', 'author.*', 'account.*', 'seo.*', 'videos.go', 'security.*', 'subscribe.*', 'unsubscribe', 'checkout.success', 'developers.licensing.client')
            && $response->getStatusCode() < 400
            && ! $request->ajax()
            && ! Str::contains((string) $request->header('Sec-Purpose', $request->header('Purpose', '')), 'prefetch')
            && $agent !== ''
            && ! preg_match(self::BOTS, $agent)
            && $request->user()?->role !== 'admin';
    }

    private function track(Request $request): void
    {
        $session = $request->session();
        $current = $session->get(TrafficSource::SESSION_KEY);
        $campaign = TrafficSource::fromCampaign($request);

        // A new campaign link during the same session starts a new visit.
        if (! $current || ($campaign && $campaign !== array_intersect_key($current, $campaign))) {
            $source = $campaign
                ?? TrafficSource::fromReferrer($request)
                ?? TrafficSource::remembered($request)
                ?? TrafficSource::direct();
            $visit = Visit::create($source + ['landing_path' => Str::limit('/'.ltrim($request->path(), '/'), 250, '')]);
            $current = $source + ['id' => $visit->id];
            $session->put(TrafficSource::SESSION_KEY, $current);
        }

        $this->markStage($request, $current);
        $this->remember($request, $current);
    }

    /**
     * @param  array<string, mixed>  $current
     */
    private function markStage(Request $request, array $current): void
    {
        $column = match (true) {
            $request->routeIs('market.show', 'acquisitions.show', 'bundles.show') => 'product_viewed_at',
            $request->routeIs('checkout.create', 'bundles.checkout') => 'checkout_started_at',
            default => null,
        };

        if (! $column || isset($current[$column])) {
            return;
        }

        // Someone sent straight to checkout has also seen the product.
        $reached = $column === 'checkout_started_at' ? ['product_viewed_at', $column] : [$column];

        foreach ($reached as $stage) {
            Visit::whereKey($current['id'])->whereNull($stage)->update([$stage => now()]);
            $current[$stage] = true;
        }

        $request->session()->put(TrafficSource::SESSION_KEY, $current);
    }

    /**
     * @param  array<string, mixed>  $current
     */
    private function remember(Request $request, array $current): void
    {
        if (! TrafficSource::hasConsent($request)) {
            if ($request->hasCookie(TrafficSource::SOURCE_COOKIE)) {
                Cookie::expire(TrafficSource::SOURCE_COOKIE);
            }

            return;
        }

        if ($current['source'] === 'direct') {
            return;
        }

        $value = json_encode(array_intersect_key($current, array_flip(['source', 'medium', 'campaign', 'content'])));

        if ($request->cookie(TrafficSource::SOURCE_COOKIE) !== $value) {
            Cookie::queue(TrafficSource::SOURCE_COOKIE, $value, TrafficSource::SOURCE_COOKIE_DAYS * 24 * 60);
        }
    }
}
