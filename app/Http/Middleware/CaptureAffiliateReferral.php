<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\Affiliates\AffiliateService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * Remembers a ?ref=CODE visit for the configured number of days.
 * The most recent valid referral link wins.
 */
class CaptureAffiliateReferral
{
    public function handle(Request $request, Closure $next): Response
    {
        $code = strtolower(trim((string) $request->query('ref')));

        if ($code !== '' && AffiliateService::isValidCode($code) && User::where('affiliate_code', $code)->exists()) {
            Cookie::queue(config('affiliates.cookie'), $code, (int) config('affiliates.cookie_days', 30) * 24 * 60);
        }

        return $next($request);
    }
}
