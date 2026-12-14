@extends('layouts.app')
@section('title', 'Customer account needed — '.$product->title)
@section('robots', 'noindex, nofollow')
@section('content')
<div class="container" style="max-width:560px;padding-top:40px;padding-bottom:64px">
    <div class="eyebrow">Checkout</div>
    <h1 style="margin-top:8px;font-size:26px;font-weight:800;letter-spacing:-0.03em">Purchases need a customer account</h1>

    <div class="card card-pad" style="display:grid;gap:12px;margin-top:16px">
        <p style="margin:0;font-size:15px;line-height:1.6">
            You're signed in as <strong>{{ auth()->user()->name }}</strong>, which is {{ in_array($role, ['admin'], true) ? 'an' : 'a' }} <strong>{{ $role }}</strong> account.
            Buying <strong>{{ $product->title }}</strong> needs a customer account, because your licence key, downloads, support and installation requests are kept in the customer's Account area.
        </p>
        <p style="margin:0;font-size:14px;color:var(--muted);line-height:1.6">
            Sign out, then sign in with (or create) a customer account and you'll come straight back to this checkout.
            @if ($role === 'admin')
                To test a purchase as the site owner, use a separate customer account or a private browser window.
            @endif
        </p>
        <div style="display:flex;gap:10px;flex-wrap:wrap">
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <input type="hidden" name="next" value="{{ route('checkout.create', $product, false) }}">
                <button class="btn btn-dark">Sign out and continue as a customer</button>
            </form>
            <a href="{{ route('market.show', $product) }}" class="btn btn-outline">Back to {{ $product->title }}</a>
        </div>
    </div>
</div>
@endsection
