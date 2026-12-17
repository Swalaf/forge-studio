<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Models\License;
use App\Models\LicenseActivation;
use App\Services\Licensing\LicenseCertificate;
use App\Services\Licensing\LicenseManager;
use App\Support\Nav;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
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
            'b' => $l->product->title, 'c' => ($l->support_until?->format('d M Y') ?? '—').($l->hasActiveSupport() ? '' : ' (ended)'),
            'status' => $l->stateLabel(),
            'tone' => $l->stateTone(),
            'primary' => ['label' => 'Manage', 'url' => route('account.licenses.show', $l)],
            'secondary' => ! $l->hasActiveSupport() && $l->product->supportPackages()
                ? ['label' => 'Renew support', 'url' => route('account.licenses.show', $l).'#support']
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

    public function certificate(License $license, LicenseCertificate $certificate): Response
    {
        $this->authorize('view', $license);

        return response($certificate->render($license), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$certificate->filename($license).'"',
            'Cache-Control' => 'private, no-store',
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
}
