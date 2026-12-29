@extends('layouts.app')
@php
    $names = $bundle->products->pluck('title')->join(', ', ' and ');
    $price = \App\Models\Product::money($bundle->price_cents);
    $desc = \App\Support\Seo::describe($bundle->description, $names.' together for '.$price.', '.\App\Models\Product::money($bundle->savingCents()).' less than buying them separately.');
@endphp
@section('title', $bundle->title)
@section('meta_description', $desc)
@section('canonical', route('bundles.show', $bundle))
@section('og_type', 'product')
@section('whatsapp_topic', $bundle->title)
@push('jsonld')
<script type="application/ld+json">{!! json_encode(['@context' => 'https://schema.org', '@type' => 'Product', 'name' => $bundle->title, 'description' => $desc, 'url' => route('bundles.show', $bundle),
    'offers' => ['@type' => 'Offer', 'price' => number_format($bundle->price_cents / 100, 2, '.', ''), 'priceCurrency' => 'USD', 'availability' => 'https://schema.org/InStock', 'url' => route('bundles.show', $bundle)],
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
@endpush
@section('content')
<div class="container" style="padding-top:clamp(20px,4vw,40px);display:flex;flex-wrap:wrap;gap:32px;align-items:flex-start">
    <div style="flex:3 1 460px;min-width:0">
        <a href="{{ route('bundles.index') }}" style="font-size:13px;color:var(--muted)">All bundles</a>
        <h1 style="margin-top:8px;font-size:clamp(26px,3.4vw,36px);letter-spacing:-0.035em;font-weight:800">{{ $bundle->title }}</h1>
        @if ($bundle->description)
            <p style="margin-top:12px;font-size:15px;line-height:1.7;color:#4A5262;max-width:70ch;white-space:pre-line">{{ $bundle->description }}</p>
        @endif
        <div class="card" style="margin-top:22px;overflow:hidden">
            @foreach ($bundle->products as $product)
                <a href="{{ route('market.show', $product) }}" style="display:flex;align-items:center;gap:14px;padding:14px 16px;border-bottom:1px solid var(--border-soft);color:inherit">
                    <div class="dt-thumb" style="width:70px;height:54px;flex:none"><x-product-image :product="$product" /></div>
                    <div style="flex:1;min-width:0">
                        <div style="font-size:14.5px;font-weight:700">{{ $product->title }}</div>
                        <div style="font-size:13px;color:var(--muted);margin-top:3px">{{ $product->tagline }}</div>
                    </div>
                    <div style="font-weight:700">{{ $product->priceFormatted() }}</div>
                </a>
            @endforeach
        </div>
    </div>
    <aside class="card card-pad" style="flex:1 1 300px;min-width:0">
        <div style="display:flex;align-items:baseline;gap:10px;flex-wrap:wrap">
            <span style="font-size:36px;font-weight:800;letter-spacing:-0.035em">{{ $price }}</span>
            <span class="price-was" style="font-size:16px">{{ \App\Models\Product::money($bundle->separateCents()) }}</span>
        </div>
        <p style="font-size:13.5px;color:var(--ok-text);font-weight:650;margin-top:4px">You save {{ \App\Models\Product::money($bundle->savingCents()) }} on today's prices</p>
        <p style="font-size:13px;color:var(--muted);margin-top:8px;line-height:1.55">A regular licence for each script, with {{ config('support.free_months', 1) }} month free support and updates.</p>
        <a href="{{ route('bundles.checkout', $bundle) }}" class="btn btn-dark btn-block" style="height:50px;margin-top:18px">Buy the bundle</a>
    </aside>
</div>
<div style="height:60px"></div>
@endsection
