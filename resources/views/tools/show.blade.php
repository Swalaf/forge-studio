@extends('layouts.app')
@section('title', $tool['title'])
@section('meta_description', $tool['description'])
@section('canonical', route('tools.show', $slug))
@push('jsonld')
<script type="application/ld+json">{!! json_encode(['@context' => 'https://schema.org', '@type' => 'WebApplication', 'name' => $tool['title'], 'description' => $tool['description'], 'url' => route('tools.show', $slug), 'applicationCategory' => 'BusinessApplication', 'operatingSystem' => 'Any', 'offers' => ['@type' => 'Offer', 'price' => '0', 'priceCurrency' => 'USD']], JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
@endpush
@section('content')
<div class="container" style="padding-top:clamp(20px,4vw,40px);padding-bottom:60px">
    <div style="display:flex;flex-wrap:wrap;gap:40px;align-items:flex-start">
        <div style="flex:3 1 480px;min-width:0;max-width:760px">
            <a href="{{ route('tools.index') }}" style="font-size:13px;color:var(--muted)">Free tools</a>
            <h1 style="margin:8px 0 10px;font-size:clamp(28px,4vw,40px);line-height:1.15;letter-spacing:-0.04em;font-weight:800">{{ $tool['title'] }}</h1>
            <p style="font-size:16px;line-height:1.6;color:var(--muted);margin-bottom:22px">{{ $tool['description'] }}</p>
            <div class="card card-pad" data-tool="{{ $slug }}" style="display:grid;gap:16px">@include('tools.partials.'.$slug)</div>
            <x-faq-list :faqs="$tool['faqs']" />
            <x-link-to-this :title="$tool['title']" :url="route('tools.show', $slug)" />
        </div>
        @if ($product)
            <aside style="flex:1 1 280px;min-width:0;max-width:380px"><x-product-mention :product="$product" /></aside>
        @endif
    </div>
</div>
@endsection
@push('scripts')
<script src="{{ asset('js/tools.js') }}?v={{ @filemtime(public_path('js/tools.js')) }}"></script>
@endpush
