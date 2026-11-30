@extends('layouts.dashboard')
@section('title', $license->license_key)
@section('content')
<x-page-head eyebrow="Commerce · Licence" :title="$license->license_key" :subtitle="($license->product?->title ?? 'Unknown product').' · '.$license->holderName()">
    <x-slot:actions>
        <x-pill :tone="$license->stateTone()">{{ $license->stateLabel() }}</x-pill>
        <a href="{{ route('admin.licenses.index') }}" class="btn btn-outline">All licences</a>
    </x-slot:actions>
</x-page-head>

@unless ($signingConfigured)
    <div class="alert alert-error">Licence-server responses are not signed yet, so installed scripts cannot safely use the offline grace period. Run <span class="mono">php artisan license:keygen</span> and add the keys to <span class="mono">.env</span>.</div>
@endunless

<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:16px;align-items:start">
    <div class="card" style="overflow:hidden">
        <div style="padding:16px 20px;border-bottom:1px solid var(--border-soft);font-weight:720">Licence details</div>
        @php
            $rows = [
                'Key' => $license->license_key,
                'Product' => $license->product?->title ?? '—',
                'Licensee' => $license->holderName(),
                'Email' => $license->holderEmail() ?? '—',
                'Forge account' => $license->customer ? 'CUS-'.str_pad($license->customer->id, 4, '0', STR_PAD_LEFT) : 'Not linked',
                'Purchase reference' => $license->purchase_reference ?? ($license->orderItem?->order?->order_number ?? '—'),
                'Type' => str($license->license_type)->headline(),
                'Duration' => $license->termLabel(),
                'Expires' => $license->expiryLabel(),
                'Activations' => $license->usedActivationCount().' of '.$license->activationLimitLabel(),
                'Offline grace' => $license->grace_days.' days',
                'Updates' => $license->updates_access ? 'Included' : 'Not included',
                'Buyer self-service' => $license->allow_reactivation ? 'Can move domains' : 'Support only',
                'Support until' => $license->support_until?->format('d M Y') ?? '—',
                'Issued' => $license->created_at->format('d M Y H:i'),
            ];
            if ($license->isSuspended()) { $rows['Suspended'] = $license->suspended_at?->format('d M Y').($license->suspension_reason ? ' — '.$license->suspension_reason : ''); }
            if ($license->isRevoked()) { $rows['Revoked'] = $license->revoked_at?->format('d M Y').($license->revocation_reason ? ' — '.$license->revocation_reason : ''); }
        @endphp
        @foreach ($rows as $label => $value)
            <div style="padding:11px 20px;border-bottom:1px solid var(--border-soft);display:flex;justify-content:space-between;gap:16px;font-size:13.5px">
                <span style="color:var(--muted)">{{ $label }}</span>
                <span @class(['mono' => $label === 'Key']) style="text-align:right">{{ $value }}</span>
            </div>
        @endforeach
        @if ($license->notes)
            <div style="padding:12px 20px;font-size:13px;color:var(--muted);white-space:pre-line">{{ $license->notes }}</div>
        @endif
    </div>

    <div style="display:grid;gap:16px">
        <div class="card card-pad" style="display:grid;gap:12px">
            <div style="font-weight:720">Actions</div>
            <div style="display:flex;flex-wrap:wrap;gap:8px">
                @unless ($license->isRevoked())
                    <form method="POST" action="{{ route('admin.licenses.renew', $license) }}">@csrf<button class="btn btn-dark btn-sm">Renew {{ in_array($license->term, ['monthly', 'annual'], true) ? '1 '.($license->term === 'monthly' ? 'month' : 'year') : 'support' }}</button></form>
                    <form method="POST" action="{{ route('admin.licenses.reset-activations', $license) }}" onsubmit="return confirm('Deactivate every installation of this licence?')">@csrf<button class="btn btn-outline btn-sm">Reset activations</button></form>
                    <form method="POST" action="{{ route('admin.licenses.regenerate-key', $license) }}" onsubmit="return confirm('Issue a new key? The current key and all installations stop working.')">@csrf<button class="btn btn-outline btn-sm">Regenerate key</button></form>
                @endunless
                @if ($license->isSuspended())
                    <form method="POST" action="{{ route('admin.licenses.unsuspend', $license) }}">@csrf<button class="btn btn-outline btn-sm">Lift suspension</button></form>
                @endif
                @if ($license->isRevoked())
                    <form method="POST" action="{{ route('admin.licenses.restore', $license) }}">@csrf<button class="btn btn-dark btn-sm">Restore licence</button></form>
                @endif
            </div>

            @unless ($license->isRevoked() || $license->isSuspended())
                <form method="POST" action="{{ route('admin.licenses.suspend', $license) }}" style="display:flex;gap:8px">
                    @csrf
                    <div class="field" style="flex:1"><input type="text" name="reason" placeholder="Suspension reason (e.g. chargeback under review)" aria-label="Suspension reason"></div>
                    <button class="btn btn-outline btn-sm">Suspend</button>
                </form>
            @endunless
            @unless ($license->isRevoked())
                <form method="POST" action="{{ route('admin.licenses.revoke', $license) }}" style="display:flex;gap:8px" onsubmit="return confirm('Revoke this licence permanently? All installations are deactivated.')">
                    @csrf
                    <div class="field" style="flex:1"><input type="text" name="reason" placeholder="Revocation reason (e.g. refunded, abuse)" aria-label="Revocation reason"></div>
                    <button class="btn btn-danger btn-sm">Revoke</button>
                </form>
            @endunless
        </div>

        <form method="POST" action="{{ route('admin.licenses.transfer', $license) }}" class="card card-pad" style="display:grid;gap:12px">
            @csrf
            <div style="font-weight:720">Transfer licence</div>
            <div class="field-row">
                <div class="field"><label for="tr-email">New owner email</label><input id="tr-email" type="email" name="email" required></div>
                <div class="field"><label for="tr-name">New owner name</label><input id="tr-name" type="text" name="name"></div>
            </div>
            <label style="display:flex;gap:10px;align-items:center;font-size:13.5px">
                <input type="checkbox" name="reset_activations" value="1" checked> Deactivate the current owner's installations
            </label>
            <button class="btn btn-outline btn-sm" style="justify-self:start">Transfer</button>
        </form>
    </div>
</div>

<div class="card" style="overflow:hidden;margin-top:16px">
    <div style="padding:16px 20px;border-bottom:1px solid var(--border-soft);font-weight:720">Installations</div>
    @forelse ($activations as $a)
        <div style="padding:12px 20px;border-bottom:1px solid var(--border-soft);display:flex;justify-content:space-between;align-items:center;gap:12px;font-size:13.5px">
            <div style="min-width:0">
                <div style="font-weight:650">{{ $a->domain }} @if ($a->is_development)<x-pill tone="info">Dev · no slot</x-pill>@endif</div>
                <div class="mono" style="font-size:11px;color:var(--muted-2)">
                    Activated {{ $a->activated_at->format('d M Y H:i') }}
                    · last check {{ $a->last_checked_at?->diffForHumans() ?? 'never' }}
                    @if ($a->product_version) · v{{ $a->product_version }} @endif
                    @if ($a->ip_address) · {{ $a->ip_address }} @endif
                    @if ($a->deactivated_at) · deactivated {{ $a->deactivated_at->format('d M Y') }} ({{ $a->deactivation_reason }}) @endif
                </div>
            </div>
            @if ($a->isActive())
                <form method="POST" action="{{ route('admin.licenses.activations.deactivate', [$license, $a]) }}">@csrf<button class="btn btn-outline btn-sm">Deactivate</button></form>
            @else
                <x-pill tone="info">Inactive</x-pill>
            @endif
        </div>
    @empty
        <p style="padding:16px 20px;color:var(--muted)">Not activated on any installation yet.</p>
    @endforelse
</div>

@unless ($license->isRevoked())
    <form method="POST" action="{{ route('admin.licenses.update', $license) }}" class="card card-pad" style="display:grid;gap:16px;margin-top:16px;max-width:760px">
        @csrf @method('PUT')
        <div style="font-weight:720">Edit licence</div>
        @include('admin.partials.license-fields')
        <button type="submit" class="btn btn-dark" style="justify-self:start">Save changes</button>
    </form>
@endunless

<div class="card" style="overflow:hidden;margin-top:16px">
    <div style="padding:16px 20px;border-bottom:1px solid var(--border-soft);font-weight:720">Activity log</div>
    @forelse ($events as $e)
        <div style="padding:11px 20px;border-bottom:1px solid var(--border-soft);display:flex;justify-content:space-between;gap:12px;font-size:13px">
            <div>
                <span style="font-weight:650">{{ $e->label() }}</span>
                @if ($e->domain) <span style="color:var(--muted)">· {{ $e->domain }}</span> @endif
                @if (! empty($e->meta['reason'])) <span style="color:var(--muted)">· {{ str($e->meta['reason'])->replace('_', ' ') }}</span> @endif
                <span style="color:var(--muted)">· {{ $e->actor?->name ?? 'System' }}</span>
            </div>
            <span class="mono" style="font-size:11px;color:var(--muted-2);white-space:nowrap">{{ $e->created_at->format('d M Y H:i') }} @if ($e->ip_address) · {{ $e->ip_address }} @endif</span>
        </div>
    @empty
        <p style="padding:16px 20px;color:var(--muted)">No activity yet.</p>
    @endforelse
    <div style="padding:13px 18px">{{ $events->links() }}</div>
</div>
@endsection
