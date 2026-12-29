@extends('layouts.app')
@section('title', 'Checkout — '.$bundle->title)
@section('robots', 'noindex, nofollow')
@include('market.partials.checkout-styles')
@push('analytics')
<script>gtag('event', 'begin_checkout', { currency: 'USD', value: {{ round($bundle->price_cents / 100, 2) }}, items: [{ item_id: @json($bundle->slug), item_name: @json($bundle->title) }] });</script>
@endpush
@section('content')
<div class="container co-wrap">
    <nav class="co-crumbs" aria-label="Breadcrumb"><a href="{{ route('bundles.show', $bundle) }}">← Back to {{ $bundle->title }}</a></nav>
    <div class="co-head"><h1>Complete your purchase</h1></div>
    @if ($errors->any())
        <div class="alert alert-error">{{ $errors->first() }}</div>
    @endif
    <form method="POST" action="{{ route('bundles.checkout.store', $bundle) }}" class="co-grid">
        @csrf
        <div class="card">
            <section class="co-step">
                <div class="co-step-head">
                    <div>
                        <div class="co-step-title">Payment method</div>
                        <div class="co-step-sub">All prices are in US dollars. You'll finish paying on the provider's secure page.</div>
                    </div>
                </div>
                @include('market.partials.gateways')
            </section>
        </div>
        <aside class="card co-summary">
            <div class="co-lines">
                @foreach ($bundle->products as $product)
                    <div class="co-line"><span>{{ $product->title }}, regular licence</span><strong>{{ $product->priceFormatted() }}</strong></div>
                @endforeach
                <div class="co-line free"><span>Bundle saving</span><strong>-{{ \App\Models\Product::money($bundle->savingCents()) }}</strong></div>
            </div>
            <div class="co-total">
                <div class="co-total-label">Total<small>USD · one-time payment</small></div>
                <div class="co-total-amount">${{ number_format($bundle->price_cents / 100, 2) }}</div>
            </div>
            <div class="co-pay">
                <button type="submit" class="btn btn-dark btn-block">Continue to payment</button>
                <p class="co-fine">By continuing you agree to the licence terms for each product.</p>
            </div>
        </aside>
    </form>
</div>
@endsection
