@extends('layouts.dashboard')
@section('title', 'Listings')
@section('content')
<x-page-head eyebrow="Marketplace" title="Listings" subtitle="Where to list your scripts and partner programme, with the text ready to copy. You sign up and submit each one yourself." />
@php $kit = 'display:grid;grid-template-columns:minmax(90px,120px) minmax(0,1fr) auto;gap:12px;align-items:start;padding:11px 0;border-top:1px solid var(--border-soft)'; @endphp
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,380px),1fr));gap:20px;align-items:start;margin-bottom:28px">
    <div class="card card-pad">
        <div style="display:flex;justify-content:space-between;gap:10px;align-items:center;margin-bottom:12px;flex-wrap:wrap"><strong style="font-size:15px">Script details</strong>
            <form method="GET"><select name="product" aria-label="Script" onchange="this.form.submit()" style="height:38px;border:1px solid var(--border);border-radius:10px;padding:0 10px;max-width:220px">@foreach ($products as $option)<option value="{{ $option->id }}" @selected($product?->is($option))>{{ $option->title }}</option>@endforeach</select></form></div>
        @foreach ($productKit as $label => $value)
            <div style="{{ $kit }}"><span style="font-size:12.5px;color:var(--muted)">{{ $label }}</span><span data-copy-source style="font-size:13.5px;line-height:1.55;overflow-wrap:anywhere;white-space:pre-line">{{ $value }}</span><button type="button" class="btn btn-ghost btn-sm" data-copy>Copy</button></div>
        @endforeach
    </div>
    <div class="card card-pad">
        <strong style="font-size:15px;display:block;margin-bottom:12px">Partner programme details</strong>
        @forelse ($programmeKit as $label => $value)
            <div style="{{ $kit }}"><span style="font-size:12.5px;color:var(--muted)">{{ $label }}</span><span data-copy-source style="font-size:13.5px;line-height:1.55;overflow-wrap:anywhere">{{ $value }}</span><button type="button" class="btn btn-ghost btn-sm" data-copy>Copy</button></div>
        @empty
            <p style="font-size:13.5px;color:var(--muted)">No live script pays a commission yet.</p>
        @endforelse
    </div>
</div>
@foreach (\App\Support\ListingPlaces::GROUPS as $group => $heading)
    <h2 style="font-size:17px;font-weight:750;margin:0 0 10px">{{ $heading }}</h2>
    <div class="card" style="margin-bottom:26px">
        @foreach (\App\Support\ListingPlaces::ALL as $key => $place)
            @continue($place['group'] !== $group)
            @php $submission = $submissions[$key] ?? null; @endphp
            <form method="POST" action="{{ route('admin.submissions.update', $key) }}" style="display:flex;flex-wrap:wrap;gap:14px;align-items:center;padding:15px 18px;border-bottom:1px solid var(--border-soft)">
                @csrf @method('PUT')
                <div style="flex:2 1 280px;min-width:0"><a href="{{ $place['url'] }}" target="_blank" rel="noopener" style="font-weight:700;font-size:14.5px">{{ $place['name'] }}</a>
                    <div style="font-size:13px;line-height:1.5;margin-top:3px">{{ $place['cost'] }}</div><div style="font-size:13px;color:var(--muted);line-height:1.5">{{ $place['tip'] }}</div></div>
                <input type="url" name="listing_url" aria-label="Address of your listing on {{ $place['name'] }}" placeholder="Your listing's address" value="{{ $submission?->listing_url }}" style="flex:1 1 170px;min-width:0;height:38px;border:1px solid var(--border);border-radius:10px;padding:0 11px">
                <select name="status" aria-label="Status for {{ $place['name'] }}" style="height:38px;border:1px solid var(--border);border-radius:10px;padding:0 10px">@foreach (\App\Models\Submission::STATUSES as $status => $label)<option value="{{ $status }}" @selected(($submission?->status ?? 'todo') === $status)>{{ $label }}</option>@endforeach</select>
                <button class="btn btn-outline btn-sm">Save</button>
            </form>
        @endforeach
    </div>
@endforeach
<p style="font-size:13px;color:var(--muted);line-height:1.55">Prices and rules were looked up on {{ \Illuminate\Support\Carbon::parse(\App\Support\ListingPlaces::CHECKED_ON)->format('d M Y') }} and can change, so check them before you sign up. Listings you mark as “Listed” with an address are added to Backlinks.</p>
@include('partials.copy-script')
@endsection
