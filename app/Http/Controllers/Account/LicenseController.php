<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\License;
use App\Models\LicenseActivation;
use App\Services\Licensing\LicenseManager;
use App\Support\Nav;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class LicenseController extends Controller
{
    public function index(): View
    {
        $licenses = Auth::user()->licenses()->with('product')
            ->withCount(['activations as active_activations_count' => fn ($q) => $q->whereNull('deactivated_at')])
            ->latest()->paginate(10);

        $rows = $licenses->getCollection()->map(fn (License $l) => [
            'title' => $l->license_key,
            'meta' => $l->active_activations_count.' of '.$l->activationLimitLabel().' installations · expires '.$l->expiryLabel(),
            'b' => $l->product->title, 'c' => $l->support_until?->format('d M Y') ?? '—',
            'status' => $l->stateLabel(),
            'tone' => $l->stateTone(),
            'primary' => ['label' => 'Manage', 'url' => route('account.licenses.show', $l)],
            'secondary' => in_array($l->status, ['expiring', 'lapsed'], true)
                ? ['label' => 'Renew', 'url' => route('account.licenses.renew', $l), 'method' => 'POST']
                : null,
        ]);

        return view('dashboard.table', [
            'dashTitle' => 'Forge Market', 'dashSub' => 'Customer account', 'navGroups' => Nav::account('licenses'),
            'title' => 'Licenses', 'subtitle' => 'Keys, the domains they are activated on and their support windows.',
            'stats' => [
                ['k' => 'Active', 'v' => (string) Auth::user()->licenses()->where('status', 'active')->count(), 'tone' => 'ok'],
                ['k' => 'Expiring', 'v' => (string) Auth::user()->licenses()->where('status', 'expiring')->count(), 'tone' => 'wait'],
            ],
            'colA' => 'License key', 'colB' => 'Product', 'colC' => 'Support until',
            'rows' => $rows, 'pagination' => $licenses->links(),
        ]);
    }

    public function show(License $license): View
    {
        $this->authorize('view', $license);
        $license->load('product');

        return view('account.license-show', [
            'dashTitle' => 'Forge Market', 'dashSub' => 'Customer account', 'navGroups' => Nav::account('licenses'),
            'license' => $license,
            'activations' => $license->activations()->latest('activated_at')->take(50)->get(),
        ]);
    }

    public function deactivateActivation(License $license, LicenseActivation $activation, LicenseManager $manager): RedirectResponse
    {
        $this->authorize('update', $license);
        abort_unless($activation->license_id === $license->id, 404);

        if (! $license->allow_reactivation || $license->isRevoked()) {
            return back()->withErrors(['activation' => 'This licence cannot be moved to another domain from your account. Please contact support.']);
        }

        if ($activation->isActive()) {
            $manager->deactivate($license, $activation, 'customer');
        }

        return back()->with('status', 'Installation on '.$activation->domain.' deactivated. You can now activate the licence on another domain.');
    }

    public function renew(License $license): RedirectResponse
    {
        $this->authorize('update', $license);

        // Only a lapsed or expiring support window can be renewed here; never a suspended or revoked key.
        if (! in_array($license->status, ['expiring', 'lapsed'], true)) {
            return back()->withErrors(['license' => 'This licence cannot be renewed from your account. Please contact support.']);
        }

        $license->update(['status' => 'active', 'support_until' => now()->addYear()]);
        AuditLog::record('license.renewed', $license);

        return back()->with('status', 'License renewed.');
    }
}
