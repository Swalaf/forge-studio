@extends('layouts.app')
@section('title', 'Live demos: try our scripts free')
@section('meta_description', 'Try our PHP and Laravel scripts in a live demo before you buy. Demo logins are included, and you do not need an account.')
@section('canonical', route('demos'))
@section('content')
<div class="container" style="padding-top:clamp(22px,4vw,44px)">
    <h1 style="font-size:clamp(28px,4vw,42px);letter-spacing:-0.04em;font-weight:800;line-height:1.12">Try it free before you buy</h1>
    <p style="margin-top:12px;font-size:16.5px;line-height:1.65;color:#4A5262;max-width:62ch">Open a demo, sign in with the login shown and look around for as long as you like. You do not need an account here. Demos are shared, so do not type anything private into them.</p>
    <div class="demos">
        @forelse ($products as $product)
            <article class="card demo">
                <a href="{{ route('market.show', $product) }}" class="product-shot" aria-label="{{ $product->title }}"><x-product-image :product="$product" /></a>
                <div class="demo-body">
                    <h2>{{ $product->title }}</h2>
                    <p>{{ $product->tagline }}</p>
                    @if ($product->demo_credentials)
                        <x-demo-login :product="$product" />
                    @else
                        <p>This one has no demo login yet. <a href="{{ route('calls.create', ['script' => $product->slug, 'topic' => 'demo']) }}">Book a call</a> and we will show you around inside.</p>
                    @endif
                    <div class="demo-actions">
                        <a href="{{ $product->demo_url }}" target="_blank" rel="noopener" class="btn btn-dark">{{ $product->demo_credentials ? 'Open the demo' : 'See it live' }} ↗</a>
                        <a href="{{ route('market.show', $product) }}" class="btn btn-outline">Buy for {{ $product->priceFormatted() }}</a>
                    </div>
                </div>
            </article>
        @empty
            <p style="color:var(--muted)">There are no live demos right now. Book a call and we will show you any script on screen.</p>
        @endforelse
    </div>
    <x-talk-to-us style="margin-top:26px" />
</div>
<div style="height:60px"></div>
@endsection
