@extends('layouts.app')
@section('title', 'Review '.$product->title)
@section('robots', 'noindex, nofollow')
@section('content')
<div class="container invite-wrap">
    <div class="card invite-card">
        <div class="invite-product">
            <div class="dt-thumb"><x-product-image :product="$product" loading="eager" /></div>
            <div><div class="eyebrow">{{ $review ? 'Your review' : 'Tell other buyers' }}</div><h1>How is {{ $product->title }}?</h1></div>
        </div>
        @if ($review)
            <p class="invite-note">{{ $review->status === 'published' ? 'Your review is live. You can change it here.' : 'We have your review. You can change it here.' }}</p>
        @else
            <p class="invite-note">It takes about a minute and you don't need to sign in. Honest criticism is as welcome as praise.</p>
        @endif
        @include('market.partials.review-form', ['action' => request()->fullUrl(), 'name' => \App\Models\Review::shortName($invite->customer?->name ?? $invite->name)])
    </div>
    <p class="invite-foot">This link is personal, so please don't share it.@unless ($unsubscribed) <a href="{{ \App\Notifications\SequenceEmail::unsubscribeUrl($invite->email) }}">Stop emails like this</a>@endunless</p>
</div>
@include('partials.reviews-script')
@endsection
