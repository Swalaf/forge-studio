<?php

namespace App\Http\Controllers;

use App\Models\AffiliateCommission;
use App\Models\Product;
use App\Services\Affiliates\AffiliateService;
use App\Support\Nav;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The affiliate dashboard, shared by customers (/account/affiliate) and
 * developers (/author/affiliate): referral links, earnings and payout details.
 */
class AffiliateController extends Controller
{
    public function __construct(private AffiliateService $affiliates) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $code = $this->affiliates->codeFor($user);
        $search = trim($request->string('q')->value());
        $commissions = AffiliateCommission::where('affiliate_id', $user->id);

        $products = Product::where('status', 'live')
            ->where('listing_type', 'software')
            ->where('affiliate_pct', '>', 0)
            ->where('author_id', '!=', $user->id)
            ->when($search !== '', fn ($q) => $q->where('title', 'like', '%'.$search.'%'))
            ->orderByDesc('sales_count')
            ->paginate(10, ['*'], 'products')->withQueryString();

        return view('affiliate.index', [
            'dashTitle' => 'Forge Market',
            'dashSub' => $user->role === 'author' ? 'Author workspace' : 'Customer account',
            'navGroups' => $user->role === 'author' ? Nav::author('affiliate') : Nav::account('affiliate'),
            'code' => $code,
            'homeLink' => route('home').'?ref='.$code,
            'products' => $products,
            'search' => $search,
            'updateRoute' => $user->role === 'author' ? 'author.affiliate.payout-details' : 'account.affiliate.payout-details',
            'payoutDetails' => $user->affiliate_payout_details,
            'stats' => [
                'window' => (clone $commissions)->where('status', 'pending')->where('available_at', '>', now())->sum('amount_cents'),
                'ready' => (clone $commissions)->payable()->sum('amount_cents'),
                'paid' => (clone $commissions)->where('status', 'paid')->sum('amount_cents'),
                'sales' => (clone $commissions)->where('status', '!=', 'reversed')->count(),
            ],
            'history' => (clone $commissions)->with('product', 'order')->latest()->paginate(15, ['*'], 'history')->withQueryString(),
            'cookieDays' => (int) config('affiliates.cookie_days', 30),
            'holdDays' => (int) config('affiliates.hold_days', 14),
        ]);
    }

    public function updatePayoutDetails(Request $request): RedirectResponse
    {
        $data = $request->validate(['affiliate_payout_details' => ['required', 'string', 'max:1000']]);
        $request->user()->forceFill($data)->save();

        return back()->with('status', 'Payout details saved.');
    }
}
