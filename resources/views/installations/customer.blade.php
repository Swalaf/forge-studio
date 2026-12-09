@extends('layouts.dashboard')
@section('title', 'Installations')
@section('content')
<x-page-head eyebrow="Account" title="Installations" subtitle="Send your server details so the developer can install the script for you." />

@forelse ($installations as $i)
    <div class="card card-pad" style="display:grid;gap:12px;margin-bottom:16px">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap">
            <div>
                <div style="font-weight:720">{{ $i->product?->title ?? 'Script' }}</div>
                <div style="font-size:12.5px;color:var(--muted)">Ordered {{ $i->created_at->format('d M Y') }}@if ($i->completed_at) · installed {{ $i->completed_at->format('d M Y') }}@endif</div>
            </div>
            <x-pill :tone="$i->statusTone()">{{ $i->statusLabel() }}</x-pill>
        </div>

        @if (in_array($i->status, ['awaiting_details', 'submitted'], true))
            <form method="POST" action="{{ route('account.installations.update', $i) }}" style="display:grid;gap:10px">
                @csrf @method('PUT')
                <div class="field"><label for="site-{{ $i->id }}">Website address to install on</label><input id="site-{{ $i->id }}" type="url" name="site_url" value="{{ old('site_url', $i->site_url) }}" placeholder="https://yourdomain.com" required></div>
                <div class="field">
                    <label for="access-{{ $i->id }}">Server access</label>
                    <textarea id="access-{{ $i->id }}" name="access_details" rows="4" placeholder="cPanel URL, username and password (or FTP/SSH details), and database details if you've created one" required>{{ old('access_details') }}</textarea>
                    <span class="field-hint">Stored encrypted, visible only to the script's developer, and deleted once the installation is complete. Consider creating a temporary password and changing it afterwards.</span>
                </div>
                <div class="field"><label for="notes-{{ $i->id }}">Notes for the developer (optional)</label><textarea id="notes-{{ $i->id }}" name="customer_notes" rows="2">{{ old('customer_notes', $i->customer_notes) }}</textarea></div>
                <button class="btn btn-dark btn-sm" style="justify-self:start">{{ $i->status === 'submitted' ? 'Update details' : 'Send details' }}</button>
            </form>
        @elseif ($i->owner_notes)
            <div style="font-size:13.5px;white-space:pre-line"><strong>From the developer:</strong> {{ $i->owner_notes }}</div>
        @endif
    </div>
@empty
    <div class="card card-pad" style="color:var(--muted)">No installations yet. You can add installation when buying a script that offers it.</div>
@endforelse
{{ $installations->links() }}
@endsection
