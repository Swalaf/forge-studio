@extends('layouts.app')
@section('title', 'Order '.$order->order_number)
@section('robots', 'noindex, nofollow')
@if ($order->status === 'paid' && ! session()->has('ga_purchase_'.$order->id))
    @php
        session()->put('ga_purchase_'.$order->id, true);
        $gaItems = $order->items->map(fn ($item) => [
            'item_id' => $item->product?->slug ?? 'item-'.$item->id,
            'item_name' => $item->product?->title ?? $item->description,
            'item_variant' => $item->kind === 'support' ? 'support renewal' : ($item->license_type ?? ''),
            'price' => round($item->totalCents() / 100, 2),
            'quantity' => 1,
        ])->values()->all();
    @endphp
    @push('analytics')
    <script>
        gtag('event', 'purchase', {
            transaction_id: @json($order->order_number),
            currency: 'USD',
            value: {{ round($order->total_cents / 100, 2) }},
            payment_type: @json($order->payment_gateway),
            items: {!! json_encode($gaItems, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!},
        });
    </script>
    @endpush
@endif
@section('content')
<div class="container" style="max-width:560px;padding-top:60px;text-align:center">
    @if ($order->status === 'paid')
        <div style="width:56px;height:56px;border-radius:99px;background:var(--ok-bg);color:var(--ok-text);display:flex;align-items:center;justify-content:center;font-size:26px;margin:0 auto">✓</div>
        <h1 style="margin-top:20px;font-size:24px;font-weight:800">Payment received</h1>
        <p style="color:var(--muted);margin-top:8px">Order {{ $order->order_number }} — {{ $order->totalFormatted() }}</p>
        <a href="{{ route('account.purchases.index') }}" class="btn btn-dark" style="margin-top:24px">View your purchases →</a>
    @else
        <div style="width:56px;height:56px;border-radius:99px;background:var(--wait-bg);color:var(--wait-text);display:flex;align-items:center;justify-content:center;font-size:26px;margin:0 auto">⏳</div>
        <h1 style="margin-top:20px;font-size:24px;font-weight:800">Confirming your payment…</h1>
        <p style="color:var(--muted);margin-top:8px">This usually takes a few seconds. Refresh this page, or check "Purchases" in your account shortly.</p>
        <a href="{{ route('account.purchases.index') }}" class="btn btn-outline" style="margin-top:24px">Go to your account →</a>
    @endif
</div>
<div style="height:80px"></div>
@endsection
