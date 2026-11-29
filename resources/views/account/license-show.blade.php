@extends('layouts.dashboard')
@section('title', $license->product->title.' licence')
@section('content')
<x-page-head eyebrow="Licenses" :title="$license->product->title" subtitle="Activate this key from your installation's licence screen.">
    <x-slot:actions>
        <x-pill :tone="$license->stateTone()">{{ $license->stateLabel() }}</x-pill>
        <a href="{{ route('account.licenses.index') }}" class="btn btn-outline">All licences</a>
    </x-slot:actions>
</x-page-head>

<div class="card card-pad" style="display:grid;gap:6px;margin-bottom:16px">
    <span style="font-size:12px;font-weight:650;color:#39404F">Licence key</span>
    <span class="mono" style="font-size:18px;letter-spacing:0.02em;user-select:all">{{ $license->license_key }}</span>
    @if ($license->isSuspended())
        <span style="color:var(--bad-text);font-size:13px">This licence is suspended{{ $license->suspension_reason ? ': '.$license->suspension_reason : '' }}. Please contact support.</span>
    @elseif ($license->isRevoked())
        <span style="color:var(--bad-text);font-size:13px">This licence has been revoked.</span>
    @elseif ($license->isExpired())
        <span style="color:var(--bad-text);font-size:13px">This licence expired on {{ $license->expiryLabel() }}.</span>
    @endif
</div>

<x-stat-grid :stats="[
    ['k' => 'Installations', 'v' => $license->usedActivationCount().' / '.$license->activationLimitLabel(), 'tone' => 'ok'],
    ['k' => 'Expires', 'v' => $license->expiryLabel()],
    ['k' => 'Support until', 'v' => $license->support_until?->format('d M Y') ?? '—'],
    ['k' => 'Updates', 'v' => $license->canReceiveUpdates() ? 'Included' : 'Not included', 'tone' => $license->canReceiveUpdates() ? 'ok' : 'wait'],
]" />

<div class="card" style="overflow:hidden">
    <div style="padding:16px 20px;border-bottom:1px solid var(--border-soft);font-weight:720">Activated domains</div>
    @forelse ($activations as $a)
        <div style="padding:12px 20px;border-bottom:1px solid var(--border-soft);display:flex;justify-content:space-between;align-items:center;gap:12px;font-size:13.5px">
            <div>
                <div style="font-weight:650">{{ $a->domain }} @if ($a->is_development)<x-pill tone="info">Development</x-pill>@endif</div>
                <div class="mono" style="font-size:11px;color:var(--muted-2)">
                    Activated {{ $a->activated_at->format('d M Y') }} · last check {{ $a->last_checked_at?->diffForHumans() ?? 'never' }}
                    @if ($a->deactivated_at) · deactivated {{ $a->deactivated_at->format('d M Y') }} @endif
                </div>
            </div>
            @if ($a->isActive() && $license->allow_reactivation && ! $license->isRevoked())
                <form method="POST" action="{{ route('account.licenses.activations.deactivate', [$license, $a]) }}" onsubmit="return confirm('Deactivate {{ $a->domain }}? That installation will stop working until it is activated again.')">
                    @csrf
                    <button class="btn btn-outline btn-sm">Deactivate</button>
                </form>
            @elseif ($a->isActive())
                <x-pill tone="ok">Active</x-pill>
            @else
                <x-pill tone="info">Inactive</x-pill>
            @endif
        </div>
    @empty
        <p style="padding:16px 20px;color:var(--muted)">Not activated yet. Enter the key above in your installation to activate it.</p>
    @endforelse
    <p style="padding:14px 20px;color:var(--muted);font-size:12.5px">
        @if ($license->allow_reactivation)
            Moving to a new domain? Deactivate the old installation here, then activate the key on the new one. Local and staging copies (localhost, *.test, *.local) don't use an installation slot.
        @else
            To move this licence to a new domain, please contact support.
        @endif
    </p>
</div>
@endsection
