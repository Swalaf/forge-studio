@extends('layouts.app')
@section('title', 'Script bundles')
@section('meta_description', 'Buy PHP and Laravel scripts together for less than buying them one by one. Every script comes with its own licence key and updates.')
@section('content')
<div class="container" style="padding-top:clamp(20px,4vw,40px)">
    <h1 style="font-size:clamp(24px,3.2vw,32px);letter-spacing:-0.035em;font-weight:800">Bundles</h1>
    <p style="margin:8px 0 24px;color:var(--muted);max-width:60ch">Scripts that work well together, for less than buying them one by one.</p>
    <div class="grid-cards">
        @forelse ($bundles as $bundle)
            <a href="{{ route('bundles.show', $bundle) }}" class="card card-pad" style="display:grid;gap:10px;color:inherit;align-content:start">
                <div style="font-size:17px;font-weight:750;letter-spacing:-0.02em">{{ $bundle->title }}</div>
                <div style="font-size:13.5px;color:var(--muted);line-height:1.5">{{ $bundle->products->pluck('title')->join(', ', ' and ') }}</div>
                <div style="display:flex;align-items:baseline;gap:8px;flex-wrap:wrap">
                    <strong style="font-size:22px;letter-spacing:-0.03em">{{ \App\Models\Product::money($bundle->price_cents) }}</strong>
                    <span class="price-was">{{ \App\Models\Product::money($bundle->separateCents()) }}</span>
                    <span class="sale-badge">Save {{ \App\Models\Product::money($bundle->savingCents()) }}</span>
                </div>
            </a>
        @empty
            <p style="color:var(--muted)">No bundles right now. <a href="{{ route('market.browse') }}">Browse all scripts</a>.</p>
        @endforelse
    </div>
</div>
<div style="height:60px"></div>
@endsection
