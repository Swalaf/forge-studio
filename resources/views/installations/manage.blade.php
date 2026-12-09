@extends('layouts.dashboard')
@section('title', 'Installations')
@section('content')
<x-page-head eyebrow="Services" title="Installation requests" subtitle="Buyers who paid for installation. Their server details are deleted when you mark the job complete." />

<div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:16px">
    @foreach ($tabs as $key => $label)
        <a href="{{ route($routePrefix.'.installations.index', ['tab' => $key]) }}" @class(['btn btn-sm', 'btn-dark' => $tab === $key, 'btn-outline' => $tab !== $key])>{{ $label }}</a>
    @endforeach
</div>

@forelse ($installations as $i)
    <div class="card card-pad" style="display:grid;gap:10px;margin-bottom:16px">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap">
            <div>
                <div style="font-weight:720">{{ $i->product?->title ?? 'Script' }} · {{ $i->customer?->name }}</div>
                <div style="font-size:12.5px;color:var(--muted)">{{ $i->customer?->email }} · ordered {{ $i->created_at->format('d M Y') }}@if ($i->license) · licence <span class="mono">{{ $i->license->license_key }}</span>@endif</div>
            </div>
            <x-pill :tone="$i->statusTone()">{{ $i->statusLabel() }}</x-pill>
        </div>

        @if ($i->site_url)
            <div style="font-size:13.5px"><strong>Site:</strong> <a href="{{ $i->site_url }}" target="_blank" rel="noopener">{{ $i->site_url }}</a></div>
        @endif
        @if ($i->isOpen() && $i->access_details)
            <div style="border:1px solid var(--border);background:var(--border-soft);border-radius:10px;padding:10px 12px">
                <div style="font-size:12px;font-weight:700;color:#39404F">Server access</div>
                <div class="mono" style="font-size:12.5px;white-space:pre-line;overflow-wrap:anywhere;margin-top:4px">{{ $i->access_details }}</div>
            </div>
        @endif
        @if ($i->customer_notes)
            <div style="font-size:13.5px;white-space:pre-line"><strong>Buyer's notes:</strong> {{ $i->customer_notes }}</div>
        @endif
        @if ($i->status === 'awaiting_details')
            <div style="font-size:13px;color:var(--muted)">Waiting for the buyer to send their server details.</div>
        @endif

        @if (in_array($i->status, ['submitted', 'in_progress'], true))
            <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:flex-start">
                @if ($i->status === 'submitted')
                    <form method="POST" action="{{ route($routePrefix.'.installations.start', $i) }}">@csrf<button class="btn btn-outline btn-sm">Start installing</button></form>
                @endif
                <form method="POST" action="{{ route($routePrefix.'.installations.complete', $i) }}" style="display:flex;gap:8px;flex:1;min-width:260px">
                    @csrf
                    <div class="field" style="flex:1"><input type="text" name="owner_notes" placeholder="Message to the buyer (e.g. admin login, what was set up)" aria-label="Message to the buyer"></div>
                    <button class="btn btn-dark btn-sm" onclick="return confirm('Mark as installed? The buyer\'s server details will be deleted.')">Mark installed</button>
                </form>
            </div>
        @elseif ($i->status === 'completed' && $i->owner_notes)
            <div style="font-size:13px;color:var(--muted);white-space:pre-line">Your note: {{ $i->owner_notes }}</div>
        @endif
    </div>
@empty
    <div class="card card-pad" style="color:var(--muted)">No installation requests here.</div>
@endforelse
{{ $installations->links() }}
@endsection
