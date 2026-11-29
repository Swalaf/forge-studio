<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\License;
use App\Models\LicenseActivation;
use App\Models\Product;
use App\Services\Licensing\LicenseManager;
use App\Services\Licensing\LicenseSigner;
use App\Support\Nav;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class LicenseController extends Controller
{
    private const TABS = [
        'active' => 'Active', 'expiring' => 'Expiring support', 'lapsed' => 'Lapsed support',
        'expired' => 'Expired', 'suspended' => 'Suspended', 'revoked' => 'Revoked', 'all' => 'All',
    ];

    public function __construct(private LicenseManager $manager) {}

    public function index(Request $request): View
    {
        $tab = array_key_exists($request->string('tab')->value(), self::TABS) ? $request->string('tab')->value() : 'active';
        $search = trim($request->string('q')->value());

        $query = License::with('product', 'customer')->withCount(['activations as active_activations_count' => fn ($q) => $q->whereNull('deactivated_at')]);
        match ($tab) {
            'expired' => $query->whereNotIn('status', ['revoked'])->whereNotNull('expires_at')->where('expires_at', '<', now()),
            'all' => null,
            'active' => $query->where('status', 'active')->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>=', now())),
            default => $query->where('status', $tab),
        };

        if ($search !== '') {
            $query->where(function (Builder $q) use ($search) {
                $like = '%'.$search.'%';
                $q->where('license_key', 'like', $like)
                    ->orWhere('licensee_email', 'like', $like)
                    ->orWhere('licensee_name', 'like', $like)
                    ->orWhere('purchase_reference', 'like', $like)
                    ->orWhere('domain', 'like', $like)
                    ->orWhereHas('customer', fn ($c) => $c->where('email', 'like', $like)->orWhere('name', 'like', $like))
                    ->orWhereHas('activations', fn ($a) => $a->where('domain', 'like', $like));
            });
        }

        $licenses = $query->latest()->paginate(15)->withQueryString();

        $rows = $licenses->getCollection()->map(fn (License $l) => [
            'title' => $l->license_key,
            'meta' => $l->holderName().($l->holderEmail() ? ' · '.$l->holderEmail() : ''),
            'b' => $l->product?->title ?? '—',
            'c' => $l->active_activations_count.' / '.$l->activationLimitLabel().' · expires '.$l->expiryLabel(),
            'status' => $l->stateLabel(),
            'tone' => $l->stateTone(),
            'primary' => ['label' => 'Manage', 'url' => route('admin.licenses.show', $l)],
        ]);

        $searchForm = '<form method="GET" action="'.e(route('admin.licenses.index')).'" style="display:flex;gap:8px">'
            .'<input type="hidden" name="tab" value="'.e($tab).'">'
            .'<input type="search" name="q" value="'.e($search).'" placeholder="Key, email, domain, reference" class="input" style="height:38px;border:1px solid #DCDFE7;border-radius:10px;padding:0 12px;min-width:240px">'
            .'<button class="btn btn-outline">Search</button></form>'
            .'<a href="'.e(route('admin.licenses.client')).'" class="btn btn-outline">PHP client</a>'
            .'<a href="'.e(route('admin.licenses.create')).'" class="btn btn-dark">Issue licence</a>';

        return view('dashboard.table', [
            'dashTitle' => 'Forge Admin', 'dashSub' => 'Owner console', 'navGroups' => Nav::admin('licenses'),
            'crumb' => 'Commerce', 'title' => 'Licenses & support', 'subtitle' => 'Issue keys, control activations and expiry, and support buyers across every product.',
            'actionsHtml' => $searchForm,
            'stats' => [
                ['k' => 'Active licenses', 'v' => (string) License::where('status', 'active')->count(), 'tone' => 'ok'],
                ['k' => 'Live installations', 'v' => (string) LicenseActivation::whereNull('deactivated_at')->where('is_development', false)->count()],
                ['k' => 'Suspended', 'v' => (string) License::where('status', 'suspended')->count(), 'tone' => 'wait'],
                ['k' => 'Revoked', 'v' => (string) License::where('status', 'revoked')->count(), 'tone' => 'bad'],
            ],
            'tabs' => collect(self::TABS)->map(fn ($label, $key) => [
                'label' => $label, 'active' => $tab === $key,
                'url' => route('admin.licenses.index', array_filter(['tab' => $key, 'q' => $search ?: null])),
            ])->values(),
            'colA' => 'License', 'colB' => 'Product', 'colC' => 'Activations · expiry',
            'rows' => $rows, 'pagination' => $licenses->links(),
            'emptyText' => $search !== '' ? 'No licences match that search.' : 'No licences in this view.',
        ]);
    }

    /**
     * The drop-in PHP client sellers embed in the scripts they sell.
     */
    public function client(): BinaryFileResponse
    {
        return response()->download(resource_path('license-client/ForgeLicenseClient.php'), 'ForgeLicenseClient.php');
    }

    public function create(Request $request): View
    {
        return view('admin.license-form', $this->formData(new License([
            'product_id' => $request->integer('product') ?: null,
            'grace_days' => (int) config('licensing.default_grace_days', 7),
        ])));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $license = $this->manager->issue($data);

        return redirect()->route('admin.licenses.show', $license)->with('status', 'Licence issued: '.$license->license_key);
    }

    public function show(License $license): View
    {
        $license->load('product', 'customer', 'orderItem.order');

        return view('admin.license-show', [
            'dashTitle' => 'Forge Admin', 'dashSub' => 'Owner console', 'navGroups' => Nav::admin('licenses'),
            'license' => $license,
            'activations' => $license->activations()->latest('activated_at')->get(),
            'events' => $license->events()->with('actor')->latest('id')->paginate(25),
            'signingConfigured' => app(LicenseSigner::class)->isConfigured(),
        ] + $this->formData($license));
    }

    public function update(Request $request, License $license): RedirectResponse
    {
        $this->manager->update($license, $this->validated($request, $license));

        return back()->with('status', 'Licence updated.');
    }

    public function suspend(Request $request, License $license): RedirectResponse
    {
        $reason = $request->validate(['reason' => ['nullable', 'string', 'max:255']])['reason'] ?? null;
        abort_if($license->isRevoked(), 422, 'Revoked licences cannot be suspended.');
        $this->manager->suspend($license, $reason);

        return back()->with('status', 'Licence suspended. Installations will be refused on their next check.');
    }

    public function unsuspend(License $license): RedirectResponse
    {
        abort_unless($license->isSuspended(), 422);
        $this->manager->unsuspend($license);

        return back()->with('status', 'Licence reinstated.');
    }

    public function revoke(Request $request, License $license): RedirectResponse
    {
        $reason = $request->validate(['reason' => ['nullable', 'string', 'max:255']])['reason'] ?? null;
        $this->manager->revoke($license, $reason);

        return back()->with('status', 'Licence revoked and all installations deactivated.');
    }

    public function restore(License $license): RedirectResponse
    {
        $this->manager->restore($license);

        return back()->with('status', 'Licence restored. The buyer will need to activate their installations again.');
    }

    public function renew(License $license): RedirectResponse
    {
        $this->manager->renew($license);

        return back()->with('status', 'Licence renewed'.($license->expires_at ? ' until '.$license->expiryLabel() : '').'; support until '.$license->support_until?->format('d M Y').'.');
    }

    public function resetActivations(License $license): RedirectResponse
    {
        $count = $this->manager->resetActivations($license);

        return back()->with('status', $count.' '.str('activation')->plural($count).' reset.');
    }

    public function deactivateActivation(License $license, LicenseActivation $activation): RedirectResponse
    {
        abort_unless($activation->license_id === $license->id, 404);
        $this->manager->deactivate($license, $activation, 'admin');

        return back()->with('status', 'Installation on '.$activation->domain.' deactivated.');
    }

    public function transfer(Request $request, License $license): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'name' => ['nullable', 'string', 'max:255'],
            'reset_activations' => ['nullable', 'boolean'],
        ]);

        $this->manager->transfer($license, $data['email'], $data['name'] ?? null, $request->boolean('reset_activations'));

        return back()->with('status', 'Licence transferred to '.$data['email'].'.');
    }

    public function regenerateKey(License $license): RedirectResponse
    {
        $this->manager->regenerateKey($license);

        return back()->with('status', 'New key generated: '.$license->license_key.'. The old key no longer works.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?License $license = null): array
    {
        $data = $request->validate([
            'product_id' => [$license ? 'prohibited' : 'required', Rule::exists('products', 'id')->where('listing_type', 'software')],
            'customer_email' => ['nullable', 'email', 'max:255', 'required_without:licensee_name'],
            'licensee_name' => ['nullable', 'string', 'max:255'],
            'purchase_reference' => ['nullable', 'string', 'max:255'],
            'license_type' => ['required', Rule::in(['regular', 'extended'])],
            'term' => ['required', Rule::in(array_keys(License::TERMS))],
            'expires_at' => ['nullable', 'required_if:term,custom', 'date', 'after:today'],
            'activation_limit' => ['required', Rule::in(['1', '3', '5', 'custom', 'unlimited'])],
            'custom_activations' => ['nullable', 'required_if:activation_limit,custom', 'integer', 'min:1', 'max:10000'],
            'grace_days' => ['required', 'integer', 'min:0', 'max:90'],
            'support_until' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);

        $data['max_activations'] = match ($data['activation_limit']) {
            'unlimited' => null,
            'custom' => (int) $data['custom_activations'],
            default => (int) $data['activation_limit'],
        };
        $data['allow_reactivation'] = $request->boolean('allow_reactivation');
        $data['updates_access'] = $request->boolean('updates_access');
        unset($data['activation_limit'], $data['custom_activations']);

        if ($license) {
            unset($data['product_id']);
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(License $license): array
    {
        return [
            'dashTitle' => 'Forge Admin', 'dashSub' => 'Owner console', 'navGroups' => Nav::admin('licenses'),
            'license' => $license,
            'products' => Product::software()->orderBy('title')->get(['id', 'title']),
            'terms' => License::TERMS,
        ];
    }
}
