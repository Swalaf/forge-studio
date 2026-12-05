<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AffiliateCommission;
use App\Models\AuditLog;
use App\Support\Nav;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class AffiliateController extends Controller
{
    private const TABS = ['ready' => 'Ready to pay', 'window' => 'In refund window', 'paid' => 'Paid', 'reversed' => 'Reversed'];

    public function index(Request $request): View
    {
        $tab = array_key_exists($request->string('tab')->value(), self::TABS) ? $request->string('tab')->value() : 'ready';

        $query = AffiliateCommission::with('affiliate', 'product', 'order');
        match ($tab) {
            'ready' => $query->payable(),
            'window' => $query->where('status', 'pending')->where('available_at', '>', now()),
            default => $query->where('status', $tab),
        };
        $commissions = $query->latest()->paginate(20)->withQueryString();

        $rows = $commissions->getCollection()->map(fn (AffiliateCommission $c) => [
            'title' => $c->affiliate?->name ?? 'Deleted user',
            'meta' => ($c->affiliate?->email ?? '—').' · '.Str::limit($c->affiliate?->affiliate_payout_details ?: 'No payout details yet', 70),
            'b' => ($c->product?->title ?? 'Script').' · '.$c->order?->order_number,
            'c' => '$'.number_format($c->amount_cents / 100, 2).' ('.$c->rate_pct.'%)',
            'status' => $c->stateLabel(),
            'tone' => $c->stateTone(),
            'primary' => $c->isPayable() ? ['label' => 'Mark paid', 'url' => route('admin.affiliates.paid', $c), 'method' => 'POST'] : null,
        ]);

        return view('dashboard.table', [
            'dashTitle' => 'Forge Admin', 'dashSub' => 'Owner console', 'navGroups' => Nav::admin('affiliates'),
            'crumb' => 'Commerce', 'title' => 'Affiliate commissions',
            'subtitle' => 'Commissions become payable after the '.config('affiliates.hold_days', 14).'-day refund window. Pay them by transfer, then mark them paid.',
            'stats' => [
                ['k' => 'Ready to pay', 'v' => '$'.number_format(AffiliateCommission::payable()->sum('amount_cents') / 100, 2), 'tone' => 'accent'],
                ['k' => 'In refund window', 'v' => '$'.number_format(AffiliateCommission::where('status', 'pending')->where('available_at', '>', now())->sum('amount_cents') / 100, 2), 'tone' => 'wait'],
                ['k' => 'Paid (lifetime)', 'v' => '$'.number_format(AffiliateCommission::where('status', 'paid')->sum('amount_cents') / 100, 2), 'tone' => 'ok'],
            ],
            'tabs' => collect(self::TABS)->map(fn ($label, $key) => [
                'label' => $label, 'active' => $tab === $key, 'url' => route('admin.affiliates.index', ['tab' => $key]),
            ])->values(),
            'colA' => 'Affiliate', 'colB' => 'Sale', 'colC' => 'Commission',
            'rows' => $rows, 'pagination' => $commissions->links(),
            'emptyText' => 'No commissions in this view.',
        ]);
    }

    public function markPaid(AffiliateCommission $commission): RedirectResponse
    {
        if (! $commission->isPayable()) {
            return back()->withErrors(['commission' => 'Only commissions past the refund window can be marked paid.']);
        }

        $commission->update(['status' => 'paid', 'paid_at' => now()]);
        AuditLog::record('affiliate_commission.paid', $commission, ['amount_cents' => $commission->amount_cents]);

        return back()->with('status', 'Commission marked paid.');
    }
}
