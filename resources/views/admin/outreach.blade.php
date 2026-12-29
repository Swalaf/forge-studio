@extends('layouts.dashboard')
@section('title', 'Outreach')
@section('content')
<x-page-head eyebrow="Marketplace" title="Outreach" subtitle="Creators and websites you want to work with. You approve every message and send it from your own email." />
<x-stat-grid :stats="collect(\App\Models\OutreachContact::STATUSES)->only(['found', 'contacted', 'replied', 'agreed'])->map(fn ($label, $key) => ['k' => $label, 'v' => (string) ($counts[$key] ?? 0)])->values()->all()" />
@if ($due->isNotEmpty())
    <div class="card card-pad" style="margin:18px 0;display:grid;gap:8px">
        <div style="font-weight:750;font-size:15px">Time for a reminder</div>
        @foreach ($due as $contact)<a href="{{ route('admin.outreach.show', $contact) }}" style="font-size:14px">{{ $contact->name }}</a>@endforeach
    </div>
@endif
<div style="display:flex;flex-wrap:wrap;gap:20px;align-items:flex-start;margin-top:20px">
    <div style="flex:3 1 440px;min-width:0">
        <form method="GET" style="display:flex;gap:8px;margin-bottom:12px;flex-wrap:wrap">
            <select name="status" aria-label="Status" style="height:40px;border:1px solid var(--border);border-radius:11px;padding:0 10px"><option value="">Every status</option>@foreach (\App\Models\OutreachContact::STATUSES as $key => $label)<option value="{{ $key }}" @selected(request('status') === $key)>{{ $label }}</option>@endforeach</select>
            <select name="kind" aria-label="Kind" style="height:40px;border:1px solid var(--border);border-radius:11px;padding:0 10px"><option value="">Everyone</option>@foreach (\App\Models\OutreachContact::KINDS as $key => $label)<option value="{{ $key }}" @selected(request('kind') === $key)>{{ $label }}</option>@endforeach</select>
            <button class="btn btn-outline">Filter</button>
        </form>
        <div class="card table-scroll">
            @if ($contacts->isEmpty())
                <p style="padding:16px 18px;font-size:13.5px;color:var(--muted);line-height:1.6">Nobody here yet. Start with people who already make videos or articles about the problem your script solves.</p>
            @else
                <table class="plain-table">
                    <thead><tr><th>Name</th><th>Audience</th><th>Script</th><th>Status</th></tr></thead>
                    <tbody>
                        @foreach ($contacts as $contact)
                            <tr><td><a href="{{ route('admin.outreach.show', $contact) }}" style="font-weight:650">{{ $contact->name }}</a><br><span style="font-size:12.5px;color:var(--muted)">{{ \App\Models\OutreachContact::KINDS[$contact->kind] }}</span></td>
                                <td>{{ $contact->audience === null ? '—' : number_format($contact->audience) }}</td><td>{{ $contact->product?->title ?? '—' }}</td>
                                <td><x-pill :tone="match ($contact->status) { 'agreed' => 'ok', 'contacted', 'replied' => 'wait', default => 'info' }">{{ \App\Models\OutreachContact::STATUSES[$contact->status] }}</x-pill></td></tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
        <div style="margin-top:14px">{!! $contacts->links() !!}</div>
    </div>
    <form method="POST" action="{{ route('admin.outreach.store') }}" class="card card-pad" style="flex:1 1 300px;min-width:0;display:grid;gap:14px">
        @csrf
        <div style="font-weight:750;font-size:15px">Add someone</div>
        @include('admin.partials.outreach-fields', ['contact' => null])
        <button class="btn btn-dark" style="justify-self:start">Add</button>
    </form>
</div>
@endsection
