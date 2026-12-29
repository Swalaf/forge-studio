@extends('layouts.app')
@section('title', 'Partner programme')
@section('meta_description', 'Earn a commission on every PHP or Laravel script sold through your link. See the rate for each script, how tracking works and when you are paid.')
@section('content')
<div class="container" style="padding-top:clamp(20px,4vw,40px);padding-bottom:60px;max-width:900px">
    <h1 style="font-size:clamp(28px,4vw,40px);letter-spacing:-0.04em;font-weight:800;line-height:1.15">Earn by recommending our scripts</h1>
    <p style="margin:12px 0 22px;font-size:16.5px;line-height:1.65;color:#4A5262;max-width:62ch">Share your link. When someone buys within {{ $cookieDays }} days of opening it, you earn a share of the sale.</p>
    <a href="{{ auth()->check() ? match (auth()->user()->role) { 'author' => route('author.affiliate.index'), 'customer' => route('account.affiliate.index'), default => route('admin.affiliates.index') } : route('register') }}" class="btn btn-dark" style="height:48px;padding:0 24px">{{ auth()->check() ? 'Open your partner page' : 'Create a free account' }}</a>

    @if ($products->isNotEmpty())
        <h2 style="font-size:23px;letter-spacing:-0.03em;margin:40px 0 12px">What you earn</h2>
        <div class="card table-scroll">
            <table class="plain-table">
                <thead><tr><th>Script</th><th>Price today</th><th>Your share</th><th>Per sale</th></tr></thead>
                <tbody>
                    @foreach ($products as $product)
                        <tr><td><a href="{{ route('market.show', $product) }}" style="font-weight:650">{{ $product->title }}</a></td><td>{{ $product->priceFormatted() }}</td><td>{{ $product->affiliate_pct }}%</td><td><strong>{{ \App\Models\Product::money(intdiv($product->currentPriceCents() * $product->affiliate_pct, 100)) }}</strong></td></tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <h2 style="font-size:23px;letter-spacing:-0.03em;margin:40px 0 12px">The rules</h2>
    <div class="prose">
        <ul>
            <li>Sales are held for {{ $holdDays }} days in case of refunds, then paid out by hand to the bank or PayPal details you give us.</li>
            <li>A refunded sale earns nothing.</li>
            <li>You cannot earn on your own purchases.</li>
            <li>Tell your audience that your link earns you money. Many countries require it.</li>
            <li>No spam, no false claims, and no made-up reviews.</li>
        </ul>
    </div>
</div>
@endsection
