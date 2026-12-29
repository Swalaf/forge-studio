@extends('layouts.dashboard')
@section('title', 'Coupons')
@section('content')
<x-page-head eyebrow="Marketplace" title="Coupons" subtitle="Discount codes for launches, videos and first purchases. The limits and end times buyers see are the real ones." />
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,340px),1fr));gap:20px;align-items:start">
    <form method="POST" action="{{ route('admin.coupons.store') }}" class="card card-pad" style="display:grid;gap:14px">
        @csrf
        <div style="font-weight:750;font-size:15px">New code</div>
        <div class="field"><label for="cp-code">Code</label><input id="cp-code" name="code" value="{{ old('code') }}" maxlength="40" required placeholder="LAUNCH20" style="text-transform:uppercase"></div>
        <div class="field-row">
            <div class="field"><label for="cp-type">Discount type</label>
                <select id="cp-type" name="type"><option value="percent" @selected(old('type') !== 'fixed')>Percent off</option><option value="fixed" @selected(old('type') === 'fixed')>Dollars off</option></select></div>
            <div class="field"><label for="cp-value">Amount</label><input id="cp-value" type="number" name="value" min="1" step="0.01" value="{{ old('value', 20) }}" required></div>
        </div>
        <div class="field"><label for="cp-product">Works on</label>
            <select id="cp-product" name="product_id"><option value="">Every script</option>
                @foreach ($products as $product)<option value="{{ $product->id }}" @selected((string) old('product_id') === (string) $product->id)>{{ $product->title }}</option>@endforeach
            </select></div>
        <div style="display:grid;gap:14px">
            <div class="field"><label for="cp-max">Total uses</label><input id="cp-max" type="number" name="max_uses" min="1" value="{{ old('max_uses') }}" placeholder="No limit"></div>
            <div class="field"><label for="cp-ends">Ends (your local time)</label><input id="cp-ends" type="datetime-local" name="ends_at" style="width:100%;min-width:0" value="{{ old('ends_at') }}"></div>
        </div>
        <input type="hidden" name="timezone" id="cp-tz">
        @foreach (['once_per_customer' => 'One use per customer', 'first_purchase_only' => 'First purchase only', 'is_advertised' => 'Show it on product pages'] as $name => $label)
            <label style="display:flex;gap:9px;align-items:center;font-size:13.5px"><input type="checkbox" name="{{ $name }}" value="1" @checked($errors->any() ? old($name) : $name === 'once_per_customer')> {{ $label }}</label>
        @endforeach
        <p class="field-hint" style="margin:0">Codes come off the licence price, on top of any running sale, and not off support or installation. On another author's script, the discount lowers their share and yours in proportion. Codes do not work on bundles.</p>
        <button type="submit" class="btn btn-dark" style="justify-self:start">Create code</button>
    </form>

    <div style="display:grid;gap:12px">
        @forelse ($coupons as $coupon)
            @php
                $left = $coupon->usesLeft();
                [$state, $tone] = match (true) {
                    ! $coupon->is_active => ['Paused', 'info'],
                    (bool) $coupon->ends_at?->isPast() => ['Ended', 'info'],
                    $left === 0 => ['Used up', 'info'],
                    default => ['Live', 'ok'],
                };
            @endphp
            <div class="card card-pad" style="display:grid;gap:8px">
                <div style="display:flex;justify-content:space-between;gap:10px;align-items:center;flex-wrap:wrap">
                    <strong class="mono" style="font-size:15px">{{ $coupon->code }}</strong><x-pill :tone="$tone">{{ $state }}</x-pill>
                </div>
                <div style="font-size:13px;color:var(--muted);line-height:1.6">
                    {{ $coupon->label() }} on {{ $coupon->product?->title ?? 'every script' }}{{ $coupon->first_purchase_only ? ', first purchase only' : '' }}{{ $coupon->ends_at ? ', ends '.$coupon->ends_at->format('d M Y H:i').' UTC' : '' }}{{ $left !== null ? ', '.$left.' of '.$coupon->max_uses.' left' : '' }}
                </div>
                <div style="font-size:13px"><strong>{{ $coupon->paid_count }}</strong> paid {{ Str::plural('order', $coupon->paid_count) }}, ${{ number_format($coupon->revenue_cents / 100, 2) }} revenue, ${{ number_format($coupon->given_cents / 100, 2) }} given away</div>
                @if (! $coupon->product_id || $coupon->product)
                    <code class="mono" style="font-size:11.5px;overflow-wrap:anywhere;color:var(--muted)">{{ route('market.show', $coupon->product?->slug ?? 'PRODUCT') }}?coupon={{ $coupon->code }}</code>
                @endif
                <form method="POST" action="{{ route('admin.coupons.toggle', $coupon) }}">@csrf<button class="btn btn-outline btn-sm">{{ $coupon->is_active ? 'Pause' : 'Resume' }}</button></form>
            </div>
        @empty
            <div class="card card-pad" style="color:var(--muted);font-size:13.5px">No codes yet. A different code for each YouTube channel shows which one sells.</div>
        @endforelse
    </div>
</div>
<script>try { document.getElementById('cp-tz').value = Intl.DateTimeFormat().resolvedOptions().timeZone; } catch (e) {}</script>
@endsection
