@extends('layouts.app')
@section('title', 'Production-ready PHP & Laravel scripts you can ship this week')
@section('meta_description', \App\Support\Seo::defaultDescription())
@push('jsonld')
@php
    $seoSite = \App\Support\Seo::siteName();
    $seoGraph = ['@context' => 'https://schema.org', '@graph' => [
        ['@type' => 'Organization', '@id' => url('/').'#org', 'name' => $seoSite, 'url' => url('/'), 'logo' => asset('apple-touch-icon.png'), 'sameAs' => array_values(array_filter([\App\Support\ReviewSettings::get('youtube_url')]))],
        ['@type' => 'WebSite', '@id' => url('/').'#website', 'name' => $seoSite, 'url' => url('/'), 'publisher' => ['@id' => url('/').'#org'],
            'potentialAction' => ['@type' => 'SearchAction', 'target' => ['@type' => 'EntryPoint', 'urlTemplate' => route('market.browse').'?q={search_term_string}'], 'query-input' => 'required name=search_term_string']],
    ]];
@endphp
<script type="application/ld+json">{!! json_encode($seoGraph, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
@endpush
@section('content')

<section class="hero">
    <div class="container" style="padding-top:clamp(44px,7vw,84px);padding-bottom:clamp(40px,6vw,72px)">
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(340px,1fr));gap:56px;align-items:center">
            <div>
                <div class="eyebrow" style="display:inline-flex;align-items:center;gap:8px;padding:6px 12px;border-radius:999px;border:1px solid rgba(255,255,255,0.18);background:rgba(255,255,255,0.06);color:#C9CEDB">
                    Built &amp; vetted by Forge Studio
                </div>
                <h1 style="margin-top:18px">Launch your own software this week.</h1>
                <p>Buy a finished script once and run it under your own name, anywhere in the world. Try the live demos free, then pay in US dollars. If it is not quite right, we change it for you.</p>
                <div style="display:flex;flex-wrap:wrap;gap:10px;margin-top:24px">
                    <a href="{{ route('demos') }}" class="btn btn-light">Try the live demos free</a>
                    <a href="{{ route('calls.create') }}" class="btn btn-on-dark">Book a free call</a>
                </div>

                <form action="{{ route('market.browse') }}" class="hero-search">
                    <input type="text" name="q" placeholder="Search software, scripts, SaaS &amp; solutions…">
                    <button type="submit" class="btn btn-dark">Search</button>
                </form>
            </div>
            <div style="display:grid;gap:14px">
                <div style="background:rgba(255,255,255,0.05);border:1px solid rgba(255,255,255,0.12);border-radius:20px;padding:22px;display:grid;grid-template-columns:repeat(3,1fr);gap:18px">
                    <div><div style="font-size:26px;font-weight:800">{{ $totalLive }}</div><div class="eyebrow">Products</div></div>
                    @if ($marketplace['total_sales'] >= \App\Services\Reviews\MarketplaceStats::MIN_SHOWN)
                        <div><div style="font-size:26px;font-weight:800">{{ number_format($marketplace['total_sales']) }}</div><div class="eyebrow">Sales</div></div>
                    @else
                        <div><div style="font-size:26px;font-weight:800">{{ $categories->where('products_count', '>', 0)->count() }}</div><div class="eyebrow">Categories</div></div>
                    @endif
                    @if ($marketplace['average'])
                        <div><div style="font-size:26px;font-weight:800">{{ number_format($marketplace['average'], 1) }}<span style="color:var(--gold)" aria-hidden="true">★</span></div><div class="eyebrow">{{ number_format($marketplace['ratings']) }} {{ Str::plural('rating', $marketplace['ratings']) }}</div></div>
                    @else
                        <div><div style="font-size:26px;font-weight:800">{{ config('support.free_months', 1) }} mo</div><div class="eyebrow">Free support</div></div>
                    @endif
                    @if ($marketplace['direct_sales'] && $marketplace['total_sales'] >= \App\Services\Reviews\MarketplaceStats::MIN_SHOWN)
                        <div style="grid-column:1/-1;font-size:12.5px;color:rgba(255,255,255,0.65)">{{ $marketplace['direct_sales'] >= $marketplace['total_sales'] ? 'All sales so far' : number_format($marketplace['direct_sales']).' of the sales' }} were made directly before SwiftForge.</div>
                    @endif
                </div>
                <div style="background:#fff;border-radius:20px;padding:20px;color:#0B0F19">
                    <div class="eyebrow eyebrow-accent">Studio service</div>
                    <div style="font-size:19px;font-weight:750;margin-top:8px;line-height:1.3">Buy the product, let us make it yours.</div>
                    <p style="margin:10px 0 16px;font-size:13.5px;line-height:1.6;color:var(--muted)">Customization, white-labeling, installation and deployment — handled by the team that wrote the code.</p>
                    <a href="{{ route('hire-us') }}" class="btn btn-dark btn-block">Get a quote in 24h →</a>
                </div>
            </div>
        </div>
    </div>
</section>

@if ($needs->isNotEmpty())
<section class="container home-section" style="margin-top:clamp(34px,5vw,56px)" aria-labelledby="needs-title">
    <div class="section-head"><div><div class="eyebrow eyebrow-accent">Start here</div><h2 id="needs-title">What do you want to do?</h2></div></div>
    <div class="needs">
        @foreach ($needs as $need)
            <a href="{{ route('market.show', $need['product']) }}" class="card need">
                <strong>{{ $need['want'] }}</strong>
                <span>{{ $need['who'] }}</span>
                <span class="need-foot"><b>{{ $need['product']->title }}</b> {{ $need['product']->priceFormatted() }}, one-time</span>
            </a>
        @endforeach
    </div>
</section>
@endif

<div class="container" style="padding-top:clamp(34px,5vw,56px)">
    <div style="display:flex;align-items:flex-end;justify-content:space-between;gap:24px;margin-bottom:20px;flex-wrap:wrap">
        <div>
            <div class="eyebrow eyebrow-accent">Featured</div>
            <h2 style="margin-top:8px;font-size:clamp(22px,2.8vw,28px);letter-spacing:-0.03em;font-weight:750">Studio originals</h2>
        </div>
        <a href="{{ route('market.browse') }}" class="btn btn-outline">Browse all {{ $totalLive }}</a>
    </div>
    <div class="grid-cards">
        @forelse ($featured as $product)
            <x-product-card :product="$product" />
        @empty
            <p style="color:var(--muted)">No featured products yet — check back soon.</p>
        @endforelse
    </div>
</div>

@include('market.partials.confidence')

@if ($categories->count() > 1)
<div class="container" style="padding-top:clamp(32px,5vw,52px)">
    <h2 style="margin-bottom:18px;font-size:22px;letter-spacing:-0.025em;font-weight:750">Browse by category</h2>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:12px">
        @foreach ($categories as $category)
            <a href="{{ route('market.browse', ['category' => $category->slug]) }}" class="card" style="text-align:left;padding:16px;display:block;color:inherit">
                <div style="width:30px;height:30px;border-radius:9px;background:var(--border-soft);display:flex;align-items:center;justify-content:center;font-size:14px">{{ $category->mark }}</div>
                <div style="font-size:14.5px;font-weight:700;margin-top:12px;letter-spacing:-0.01em">{{ $category->name }}</div>
                <div class="eyebrow" style="margin-top:3px">{{ $category->products_count }} items</div>
            </a>
        @endforeach
    </div>
</div>
@endif

<div class="container" style="padding-top:clamp(32px,5vw,52px);display:grid;grid-template-columns:repeat(auto-fit,minmax(340px,1fr));gap:40px">
    <div>
        <h2 style="margin-bottom:16px;font-size:22px;letter-spacing:-0.025em;font-weight:750">Popular scripts</h2>
        <div class="card" style="overflow:hidden">
            @forelse ($popular as $product)
                <a href="{{ route('market.show', $product) }}" style="display:flex;align-items:center;gap:14px;padding:14px 16px;border-bottom:1px solid var(--border-soft);color:inherit">
                    <div class="dt-thumb" style="width:56px;height:44px"><x-product-image :product="$product" /></div>
                    <div style="flex:1;min-width:0">
                        <div style="font-size:14.5px;font-weight:650;letter-spacing:-0.01em">{{ $product->title }}</div>
                        <div class="eyebrow" style="margin-top:3px">{{ collect([$product->category?->name, $product->salesLabel()])->filter()->implode(' · ') }}</div>
                    </div>
                    <div style="text-align:right">
                        <div style="font-size:14.5px;font-weight:750">@if ($product->onSale())<span class="price-was" style="font-size:12px;margin-right:4px">{{ $product->regularPriceFormatted() }}</span>@endif{{ $product->priceFormatted() }}</div>
                        @if ($product->rating_count)<x-product-rating :product="$product" style="margin-top:4px" />@endif
                    </div>
                </a>
            @empty
                <p style="padding:16px;color:var(--muted)">No scripts yet.</p>
            @endforelse
        </div>
    </div>
    <div>
        <h2 style="margin-bottom:16px;font-size:22px;letter-spacing:-0.025em;font-weight:750">New releases</h2>
        <div style="display:grid;gap:12px">
            @forelse ($releases as $product)
                <a href="{{ route('market.show', $product) }}" class="card" style="padding:16px;display:flex;gap:14px;align-items:center;color:inherit">
                    <div class="dt-thumb" style="width:70px;height:56px"><x-product-image :product="$product" /></div>
                    <div style="flex:1;min-width:0">
                        <span style="font-size:14.5px;font-weight:700;letter-spacing:-0.01em">{{ $product->title }}</span>
                        <div style="font-size:13px;color:var(--muted);margin-top:5px">{{ $product->tagline }}</div>
                    </div>
                    <div style="text-align:right;flex-shrink:0">
                        <div style="font-size:15px;font-weight:750">@if ($product->onSale())<span class="price-was" style="font-size:12px;margin-right:4px">{{ $product->regularPriceFormatted() }}</span>@endif{{ $product->priceFormatted() }}</div>
                        @if ($product->onSale() && $product->priceEndsAt())<div style="margin-top:5px"><x-sale-countdown :product="$product" compact /></div>@endif
                    </div>
                </a>
            @empty
                <p style="color:var(--muted)">No releases yet.</p>
            @endforelse
        </div>
    </div>
</div>

@include('market.partials.testimonials')
@include('market.partials.developers')

<section class="container" style="margin-top:64px">
    <div style="background:linear-gradient(120deg,#0B0F19 0%,#171E33 55%,oklch(0.36 0.13 268) 100%);border-radius:26px;padding:clamp(26px,4.4vw,56px);color:#fff">
        <h2 style="font-size:clamp(27px,3.8vw,42px);line-height:1.12;letter-spacing:-0.035em;font-weight:800;max-width:20ch">Not quite what you need? We will build it your way.</h2>
        <p style="margin-top:16px;font-size:16px;line-height:1.65;color:#B9C0D0;max-width:60ch">New features, your own branding, other languages, integrations or something completely new. You get a fixed price before we start. WhatsApp is the quickest way to reach us.</p>
        <x-contact-buttons style="margin-top:28px" message="Hello, I want something customised or built. Here is what I need: " topic="custom" />
    </div>
</section>

<div style="height:60px"></div>
@endsection
