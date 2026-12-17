@extends('layouts.app')
@section('title', 'Checkout — '.$product->title)
@section('robots', 'noindex, nofollow')

@push('styles')
<style>
    .co-wrap { max-width: 1080px; padding-top: 28px; padding-bottom: 72px; }
    .co-crumbs { display: flex; align-items: center; gap: 8px; font-size: 12.5px; color: var(--muted); }
    .co-crumbs a { color: var(--muted); text-decoration: none; }
    .co-crumbs a:hover { color: var(--ink); }
    .co-head { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: 16px; margin: 14px 0 26px; }
    .co-head h1 { font-size: clamp(24px, 3vw, 30px); font-weight: 800; letter-spacing: -0.03em; line-height: 1.15; }
    .co-secure { display: inline-flex; align-items: center; gap: 7px; font-size: 12.5px; font-weight: 600; color: var(--ok-text); background: var(--ok-bg); padding: 7px 12px; border-radius: 999px; }

    .co-grid { display: grid; grid-template-columns: minmax(0, 1fr) 360px; gap: 28px; align-items: start; }
    @media (max-width: 900px) { .co-grid { grid-template-columns: 1fr; } .co-summary { position: static !important; } }

    .co-step { padding: 22px; }
    .co-step + .co-step { border-top: 1px solid var(--border-soft); }
    .co-step-head { display: flex; align-items: center; gap: 12px; margin-bottom: 14px; }
    .co-step-num { width: 26px; height: 26px; border-radius: 50%; background: var(--ink); color: #fff; font-size: 12.5px; font-weight: 700; display: grid; place-items: center; flex: none; }
    .co-step-title { font-size: 15.5px; font-weight: 750; letter-spacing: -0.01em; }
    .co-step-sub { font-size: 12.5px; color: var(--muted); margin-top: 1px; }

    .co-options { display: grid; gap: 10px; }
    .co-options.two { grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); }
    .co-opt { position: relative; display: flex; align-items: flex-start; gap: 12px; border: 1.5px solid var(--border); border-radius: 14px; padding: 14px 16px; cursor: pointer; background: #fff; transition: border-color .15s, box-shadow .15s, background .15s; }
    .co-opt:hover { border-color: #C9CDD8; }
    .co-opt input { position: absolute; opacity: 0; pointer-events: none; }
    .co-opt:has(input:checked) { border-color: var(--accent); background: var(--accent-soft-bg); box-shadow: 0 0 0 3px oklch(0.52 0.17 268 / .12); }
    .co-opt:has(input:focus-visible) { outline: 2px solid var(--accent); outline-offset: 2px; }
    .co-mark { width: 18px; height: 18px; border-radius: 50%; border: 1.5px solid #C2C7D2; flex: none; margin-top: 1px; display: grid; place-items: center; background: #fff; }
    .co-opt.check .co-mark { border-radius: 5px; }
    .co-opt:has(input:checked) .co-mark { border-color: var(--accent); background: var(--accent); }
    .co-opt:has(input:checked) .co-mark::after { content: ""; width: 6px; height: 6px; border-radius: 50%; background: #fff; }
    .co-opt.check:has(input:checked) .co-mark::after { width: 9px; height: 5px; border-radius: 0; background: none; border: 2px solid #fff; border-top: 0; border-right: 0; transform: rotate(-45deg) translate(1px, -1px); }
    .co-opt-body { flex: 1; min-width: 0; }
    .co-opt-title { font-size: 14px; font-weight: 700; display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
    .co-opt-desc { font-size: 12.5px; color: var(--muted); margin-top: 3px; line-height: 1.5; }
    .co-opt-price { font-size: 14.5px; font-weight: 750; white-space: nowrap; }
    .co-tag { font-size: 10.5px; font-weight: 700; letter-spacing: .04em; text-transform: uppercase; padding: 3px 7px; border-radius: 6px; background: var(--ok-bg); color: var(--ok-text); }
    .co-tag.accent { background: var(--accent-soft-bg); color: var(--accent-soft-text); }

    .co-chips { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 9px; }
    .co-chip { font-size: 11px; font-weight: 650; color: #39404F; background: var(--border-soft); border: 1px solid var(--border); padding: 3px 8px; border-radius: 6px; }
    .co-opt:has(input:checked) .co-chip { background: #fff; }

    .co-summary { position: sticky; top: 88px; overflow: hidden; }
    .co-prod { display: flex; gap: 14px; align-items: center; padding: 20px; border-bottom: 1px solid var(--border-soft); }
    .co-thumb { width: 64px; height: 64px; border-radius: 12px; overflow: hidden; flex: none; background: var(--accent-soft-bg); color: var(--accent-soft-text); display: grid; place-items: center; font-size: 26px; font-weight: 800; }
    .co-thumb img { width: 100%; height: 100%; object-fit: cover; display: block; }
    .co-prod-title { font-size: 15px; font-weight: 750; letter-spacing: -0.01em; line-height: 1.3; }
    .co-prod-meta { font-size: 12px; color: var(--muted); margin-top: 3px; }
    .co-lines { padding: 16px 20px; display: grid; gap: 10px; font-size: 13.5px; }
    .co-line { display: flex; justify-content: space-between; gap: 12px; }
    .co-line span:first-child { color: #4A5262; }
    .co-line strong { font-weight: 650; white-space: nowrap; }
    .co-line.free strong { color: var(--ok-text); }
    .co-total { display: flex; justify-content: space-between; align-items: baseline; padding: 16px 20px; border-top: 1px dashed var(--border); }
    .co-total-label { font-size: 13px; font-weight: 700; }
    .co-total-label small { display: block; font-size: 11.5px; font-weight: 500; color: var(--muted); margin-top: 2px; }
    .co-total-amount { font-size: 28px; font-weight: 800; letter-spacing: -0.03em; }
    .co-pay { padding: 0 20px 20px; }
    .co-pay .btn { height: 52px; font-size: 15px; font-weight: 700; border-radius: 13px; gap: 8px; }
    .co-fine { font-size: 11.5px; color: var(--muted); text-align: center; margin-top: 10px; line-height: 1.5; }
    .co-trust { display: grid; gap: 11px; padding: 18px 20px; background: #FAFBFC; border-top: 1px solid var(--border-soft); }
    .co-trust-item { display: flex; gap: 10px; align-items: flex-start; font-size: 12.5px; color: #4A5262; line-height: 1.45; }
    .co-trust-item svg { flex: none; color: var(--accent); margin-top: 1px; }
    .co-trust-item b { color: var(--ink); font-weight: 650; }
    .co-help { font-size: 12.5px; color: var(--muted); text-align: center; margin-top: 14px; }
    .co-help a { color: var(--ink); font-weight: 600; }
</style>
@endpush

@push('analytics')
<script>
    gtag('event', 'begin_checkout', { currency: 'USD', items: [{ item_id: @json($product->slug), item_name: @json($product->title) }] });
    document.addEventListener('submit', function (e) {
        if (e.target.id !== 'checkout-form') return;
        var g = e.target.querySelector('input[name="gateway"]:checked');
        gtag('event', 'add_payment_info', { currency: 'USD', payment_type: g ? g.value : '', items: [{ item_id: @json($product->slug), item_name: @json($product->title) }] });
    });
</script>
@endpush

@section('content')
@php
    $isAcq = $product->isAcquisition();
    $freeMonths = (int) config('support.free_months', 1);
    $supportPackages = $product->supportPackages();
    $basePrice = $isAcq ? (int) ($product->asking_price_cents ?? $product->price_cents) : $product->currentPriceCents();
    $money = fn (int $cents) => '$'.number_format($cents / 100, 2);
    $gateways = ['stripe' => (bool) config('services.stripe.secret'),
        'paystack' => config('services.paystack.secret_key') && strtoupper((string) config('services.paystack.currency')) === 'USD',
        'bachs' => (bool) config('services.bachs.secret_key')];
    if (! in_array(true, $gateways, true)) { $gateways['stripe'] = true; }
    $defaultGateway = old('gateway', $gateways['bachs'] ? 'bachs' : ($gateways['stripe'] ? 'stripe' : 'paystack'));
@endphp

<div class="container co-wrap">
    <nav class="co-crumbs" aria-label="Breadcrumb">
        <a href="{{ route('market.show', $product) }}">← Back to {{ $product->title }}</a>
    </nav>

    <div class="co-head">
        <div>
            <div class="eyebrow">Secure checkout</div>
            <h1 style="margin-top:6px">Complete your purchase</h1>
        </div>
        <span class="co-secure">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>
            Encrypted &amp; secure payment
        </span>
    </div>

    @if ($errors->any())
        <div class="alert alert-error">{{ $errors->first() }}</div>
    @endif

    @if (! $canPurchase)
        <div class="card card-pad" style="text-align:center;padding:40px 24px">
            <div class="alert alert-error" style="display:inline-block;margin:0">This release is not available for purchase yet. Please contact support.</div>
            <div style="margin-top:18px"><a class="btn btn-outline" href="{{ route('market.show', $product) }}">Back to product</a></div>
        </div>
    @else
    <form method="POST" action="{{ route('checkout.store', $product) }}" id="checkout-form" class="co-grid">
        @csrf

        <div class="card">
            {{-- Step 1: licence --}}
            <section class="co-step">
                <div class="co-step-head">
                    <span class="co-step-num">1</span>
                    <div>
                        <div class="co-step-title">{{ $isAcq ? 'Acquisition' : 'Choose your licence' }}</div>
                        <div class="co-step-sub">{{ $isAcq ? 'You take full ownership of the project.' : 'One licence key activates the script on your domain.' }}</div>
                    </div>
                </div>

                @if ($isAcq)
                    <div class="co-opt" style="cursor:default;border-color:var(--accent);background:var(--accent-soft-bg)">
                        <div class="co-opt-body">
                            <div class="co-opt-title">One-time project acquisition</div>
                            <div class="co-opt-desc">Source code, assets and ownership transfer.</div>
                        </div>
                        <div class="co-opt-price">{{ $product->askingPriceFormatted() }}</div>
                    </div>
                    <input type="hidden" name="license_type" value="acquisition">
                @else
                    <div class="co-options {{ $product->extended_price_cents ? 'two' : '' }}">
                        <label class="co-opt">
                            <input type="radio" name="license_type" value="regular" data-price="{{ $product->currentPriceCents() }}" data-label="Regular licence" @checked(old('license_type', 'regular') === 'regular')>
                            <span class="co-mark"></span>
                            <span class="co-opt-body">
                                <span class="co-opt-title">Regular licence @if ($product->onSale())<span class="sale-badge">-{{ $product->saleDiscountPct() }}%</span>@endif</span>
                                <span class="co-opt-desc">Standard licence key for this script.</span>
                            </span>
                            <span class="co-opt-price">@if ($product->onSale())<span class="price-was" style="font-size:12.5px;margin-right:5px">{{ $money((int) $product->price_cents) }}</span>@endif{{ $money($product->currentPriceCents()) }}</span>
                        </label>
                        @if ($product->extended_price_cents)
                            <label class="co-opt">
                                <input type="radio" name="license_type" value="extended" data-price="{{ (int) $product->extended_price_cents }}" data-label="Extended licence" @checked(old('license_type') === 'extended')>
                                <span class="co-mark"></span>
                                <span class="co-opt-body">
                                    <span class="co-opt-title">Extended licence</span>
                                    <span class="co-opt-desc">Wider usage rights as set by the developer.</span>
                                </span>
                                <span class="co-opt-price">{{ $money((int) $product->extended_price_cents) }}</span>
                            </label>
                        @endif
                    </div>
                @endif
            </section>

            {{-- Step 2: support & installation --}}
            @if (! $isAcq)
            <section class="co-step">
                <div class="co-step-head">
                    <span class="co-step-num">2</span>
                    <div>
                        <div class="co-step-title">Support &amp; extras</div>
                        <div class="co-step-sub">Every purchase includes {{ $freeMonths }} month{{ $freeMonths === 1 ? '' : 's' }} of free developer support.</div>
                    </div>
                </div>

                <div class="co-options">
                    <label class="co-opt">
                        <input type="radio" name="support_package" value="0" data-price="0" data-label="" @checked(old('support_package', '0') == '0')>
                        <span class="co-mark"></span>
                        <span class="co-opt-body">
                            <span class="co-opt-title">{{ $freeMonths }} month free support <span class="co-tag">Included</span></span>
                            <span class="co-opt-desc">Bug fixes and help from the developer.</span>
                        </span>
                        <span class="co-opt-price">$0</span>
                    </label>
                    @foreach ($supportPackages as $months => $cents)
                        <label class="co-opt">
                            <input type="radio" name="support_package" value="{{ $months }}" data-price="{{ $cents }}" data-label="{{ $months }} months support" @checked(old('support_package') == $months)>
                            <span class="co-mark"></span>
                            <span class="co-opt-body">
                                <span class="co-opt-title">Add {{ $months }} months support</span>
                                <span class="co-opt-desc">Developer support for {{ $months }} months instead of {{ $freeMonths }}.</span>
                            </span>
                            <span class="co-opt-price">+{{ $money($cents) }}</span>
                        </label>
                    @endforeach

                    @if ($product->offersInstallation())
                        <label class="co-opt check" style="margin-top:6px">
                            <input type="checkbox" name="installation" value="1" data-price="{{ (int) $product->installation_fee_cents }}" data-label="Installation" @checked(old('installation'))>
                            <span class="co-mark"></span>
                            <span class="co-opt-body">
                                <span class="co-opt-title">Install it for me</span>
                                <span class="co-opt-desc">After payment, send your server details from your account and the developer installs it.</span>
                            </span>
                            <span class="co-opt-price">+{{ $money((int) $product->installation_fee_cents) }}</span>
                        </label>
                    @endif
                </div>
            </section>
            @endif

            {{-- Step 3: payment --}}
            <section class="co-step">
                <div class="co-step-head">
                    <span class="co-step-num">{{ $isAcq ? 2 : 3 }}</span>
                    <div>
                        <div class="co-step-title">Payment method</div>
                        <div class="co-step-sub">All prices are in US dollars. You'll finish paying on the provider's secure page.</div>
                    </div>
                </div>

                <div class="co-options">
                    @if ($gateways['bachs'])
                        <label class="co-opt">
                            <input type="radio" name="gateway" value="bachs" @checked($defaultGateway === 'bachs')>
                            <span class="co-mark"></span>
                            <span class="co-opt-body">
                                <span class="co-opt-title">Card, bank transfer or crypto <span class="co-tag accent">via Bachs</span></span>
                                <span class="co-opt-desc">Pay by card, bank transfer, mobile money or crypto.</span>
                                <span class="co-chips">
                                    <span class="co-chip">Visa</span><span class="co-chip">Mastercard</span><span class="co-chip">Bank</span>
                                    <span class="co-chip">USDT</span><span class="co-chip">USDC</span><span class="co-chip">ETH</span><span class="co-chip">BNB</span><span class="co-chip">SOL</span>
                                </span>
                            </span>
                        </label>
                    @endif
                    @if ($gateways['stripe'])
                    <label class="co-opt">
                        <input type="radio" name="gateway" value="stripe" @checked($defaultGateway === 'stripe')>
                        <span class="co-mark"></span>
                        <span class="co-opt-body">
                            <span class="co-opt-title">Credit or debit card <span class="co-tag accent">via Stripe</span></span>
                            <span class="co-opt-desc">Visa, Mastercard, American Express and more.</span>
                        </span>
                    </label>
                    @endif
                    @if ($gateways['paystack'])
                        <label class="co-opt">
                            <input type="radio" name="gateway" value="paystack" @checked($defaultGateway === 'paystack')>
                            <span class="co-mark"></span>
                            <span class="co-opt-body">
                                <span class="co-opt-title">Card, bank or USSD <span class="co-tag accent">via Paystack</span></span>
                                <span class="co-opt-desc">Popular for buyers in Nigeria and Africa.</span>
                            </span>
                        </label>
                    @endif
                </div>
            </section>
        </div>

        {{-- Order summary --}}
        <aside>
            <div class="card co-summary">
                <div class="co-prod">
                    <div class="co-thumb">
                        @if ($product->banner)
                            <img src="{{ $product->banner->url() }}" alt="">
                        @else
                            {{ mb_strtoupper(mb_substr($product->title, 0, 1)) }}
                        @endif
                    </div>
                    <div style="min-width:0">
                        <div class="co-prod-title">{{ $product->title }}</div>
                        <div class="co-prod-meta">
                            @if ($product->author) by {{ $product->author->name }} @endif
                            @if ($product->current_version) · v{{ $product->current_version }} @endif
                        </div>
                    </div>
                </div>

                @if ($product->onSale() && $product->priceEndsAt() && ! $isAcq)
                    <div style="padding:12px 20px 0"><x-sale-countdown :product="$product" compact /></div>
                @endif
                <div class="co-lines" id="co-lines">
                    <div class="co-line"><span id="co-base-label">{{ $isAcq ? 'Acquisition' : 'Regular licence' }}</span><strong id="co-base-price">{{ $money($basePrice) }}</strong></div>
                    @unless ($isAcq)
                        <div class="co-line free"><span>{{ $freeMonths }} month support</span><strong>Free</strong></div>
                        <div class="co-line" id="co-support-line" hidden><span id="co-support-label"></span><strong id="co-support-price"></strong></div>
                        <div class="co-line" id="co-install-line" hidden><span>Installation</span><strong id="co-install-price"></strong></div>
                    @endunless
                </div>

                <div class="co-total">
                    <div class="co-total-label">Total<small>USD · one-time payment</small></div>
                    <div class="co-total-amount" id="co-total" data-base="{{ $basePrice }}">{{ $money($basePrice) }}</div>
                </div>

                <div class="co-pay">
                    <button type="submit" class="btn btn-dark btn-block">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>
                        Continue to payment
                    </button>
                    <p class="co-fine">By continuing you agree to the licence terms for this product.</p>
                </div>

                <div class="co-trust">
                    <div class="co-trust-item">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12"/><path d="m7 10 5 5 5-5"/><path d="M5 21h14"/></svg>
                        <span><b>Instant download</b> — files and your licence key are ready in your account right after payment.</span>
                    </div>
                    @unless ($isAcq)
                    <div class="co-trust-item">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="8" cy="15" r="4"/><path d="m10.8 12.2 8.2-8.2"/><path d="m16 7 3 3"/></svg>
                        <span><b>Genuine licence</b> — activate on your domain and receive future updates.</span>
                    </div>
                    @endunless
                    <div class="co-trust-item">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3 4 6v6c0 5 3.5 8 8 9 4.5-1 8-4 8-9V6l-8-3Z"/><path d="m9 12 2 2 4-4"/></svg>
                        <span><b>Secure payment</b> — we never see or store your card details.</span>
                    </div>
                </div>
            </div>
            <p class="co-help">Questions before buying? <a href="{{ route('market.show', $product) }}">See product details</a></p>
        </aside>
    </form>

    <script>
    (function () {
        var form = document.getElementById('checkout-form');
        if (!form) return;
        var fmt = function (c) { return '$' + (c / 100).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); };
        var $ = function (id) { return document.getElementById(id); };
        function update() {
            var total = parseInt($('co-total').dataset.base, 10) || 0;
            var lic = form.querySelector('input[name="license_type"]:checked');
            if (lic && lic.dataset.price) {
                total = parseInt(lic.dataset.price, 10);
                $('co-base-label').textContent = lic.dataset.label;
                $('co-base-price').textContent = fmt(total);
            }
            var sup = form.querySelector('input[name="support_package"]:checked');
            if ($('co-support-line')) {
                var sp = sup ? parseInt(sup.dataset.price, 10) : 0;
                $('co-support-line').hidden = !sp;
                if (sp) { $('co-support-label').textContent = sup.dataset.label; $('co-support-price').textContent = fmt(sp); total += sp; }
            }
            var inst = form.querySelector('input[name="installation"]');
            if (inst && $('co-install-line')) {
                $('co-install-line').hidden = !inst.checked;
                if (inst.checked) { var ip = parseInt(inst.dataset.price, 10); $('co-install-price').textContent = fmt(ip); total += ip; }
            }
            $('co-total').textContent = fmt(total);
        }
        form.addEventListener('change', update);
        update();
    })();
    </script>
    @endif
</div>
@endsection
