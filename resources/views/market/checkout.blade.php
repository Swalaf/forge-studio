@extends('layouts.app')
@section('title', 'Checkout — '.$product->title)
@section('content')
<div class="container" style="max-width:560px;padding-top:40px">
    <div class="eyebrow">Checkout</div>
    <h1 style="margin-top:8px;font-size:26px;font-weight:800;letter-spacing:-0.03em">{{ $product->title }}</h1>

    @if ($errors->any())
        <div class="alert alert-error">{{ $errors->first() }}</div>
    @endif

    @if (! $canPurchase)
        <div class="alert alert-error" style="margin-top:20px">This release is not available for purchase yet. Please contact support.</div>
    @else
    <form method="POST" action="{{ route('checkout.store', $product) }}" class="card card-pad" style="display:grid;gap:18px;margin-top:20px">
        @csrf

        @if ($product->isAcquisition())
            <div class="field">
                <label>Acquisition</label>
                <div style="display:flex;justify-content:space-between;align-items:center;border:1px solid #DCDFE7;border-radius:11px;padding:12px 14px">
                    <span>One-time project acquisition</span>
                    <strong>{{ $product->askingPriceFormatted() }}</strong>
                </div>
                <input type="hidden" name="license_type" value="acquisition">
            </div>
        @else
            <div class="field">
                <label>License</label>
                <div style="display:grid;gap:8px;margin-top:4px">
                    <label style="display:flex;justify-content:space-between;align-items:center;border:1px solid #DCDFE7;border-radius:11px;padding:12px 14px;cursor:pointer">
                        <span><input type="radio" name="license_type" value="regular" checked> Regular license</span>
                        <strong>{{ $product->priceFormatted() }}</strong>
                    </label>
                    @if ($product->extended_price_cents)
                        <label style="display:flex;justify-content:space-between;align-items:center;border:1px solid #DCDFE7;border-radius:11px;padding:12px 14px;cursor:pointer">
                            <span><input type="radio" name="license_type" value="extended"> Extended license</span>
                            <strong>${{ number_format($product->extended_price_cents / 100, 0) }}</strong>
                        </label>
                    @endif
                </div>
            </div>
        @endif

        @if (! $product->isAcquisition())
            <div class="field">
                <label>Support</label>
                <div style="display:grid;gap:8px;margin-top:4px">
                    <label style="display:flex;justify-content:space-between;align-items:center;border:1px solid #DCDFE7;border-radius:11px;padding:12px 14px;cursor:pointer">
                        <span><input type="radio" name="support_package" value="0" @checked(old('support_package', '0') == '0')> {{ config('support.free_months', 1) }} month free support</span>
                        <strong>Included</strong>
                    </label>
                    @foreach ($product->supportPackages() as $months => $cents)
                        <label style="display:flex;justify-content:space-between;align-items:center;border:1px solid #DCDFE7;border-radius:11px;padding:12px 14px;cursor:pointer">
                            <span><input type="radio" name="support_package" value="{{ $months }}" @checked(old('support_package') == $months)> Add {{ $months }} months support</span>
                            <strong>+${{ number_format($cents / 100, 2) }}</strong>
                        </label>
                    @endforeach
                </div>
            </div>

            @if ($product->offersInstallation())
                <label style="display:flex;justify-content:space-between;align-items:center;gap:10px;border:1px solid #DCDFE7;border-radius:11px;padding:12px 14px;cursor:pointer">
                    <span><input type="checkbox" name="installation" value="1" @checked(old('installation'))> Install it for me<br><span style="font-size:12.5px;color:var(--muted)">After payment, send your server details from your account and the developer installs it.</span></span>
                    <strong>+${{ number_format($product->installation_fee_cents / 100, 2) }}</strong>
                </label>
            @endif
        @endif

        <div class="field">
            <label>Pay with</label>
            <div style="display:grid;gap:8px;margin-top:4px">
                <label style="display:flex;align-items:center;gap:10px;border:1px solid #DCDFE7;border-radius:11px;padding:12px 14px;cursor:pointer">
                    <input type="radio" name="gateway" value="stripe" checked> Card via Stripe
                </label>
                @if (config('services.paystack.secret_key') && strtoupper((string) config('services.paystack.currency')) === 'USD')
                    <label style="display:flex;align-items:center;gap:10px;border:1px solid #DCDFE7;border-radius:11px;padding:12px 14px;cursor:pointer">
                        <input type="radio" name="gateway" value="paystack"> Card / bank / USSD via Paystack
                    </label>
                @endif
                @if (config('services.bachs.secret_key'))
                    <label style="display:flex;align-items:center;gap:10px;border:1px solid #DCDFE7;border-radius:11px;padding:12px 14px;cursor:pointer">
                        <input type="radio" name="gateway" value="bachs"> Card, bank transfer, mobile money or crypto (USDT, USDC, ETH, BNB, SOL) via Bachs
                    </label>
                @endif
            </div>
        </div>

        <button type="submit" class="btn btn-dark btn-block" style="height:48px">Continue to payment →</button>
    </form>
    @endif
</div>
<div style="height:60px"></div>
@endsection
