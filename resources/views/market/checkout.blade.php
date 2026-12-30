@extends('layouts.app')
@section('title', 'Checkout — '.$product->title)
@section('robots', 'noindex, nofollow')

@include('market.partials.checkout-styles')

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

                @include('market.partials.gateways')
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
                        <div class="co-line free" id="co-coupon-line" hidden><span id="co-coupon-label"></span><strong id="co-coupon-amount"></strong></div>
                        <div class="co-line free"><span>{{ $freeMonths }} month support</span><strong>Free</strong></div>
                        <div class="co-line" id="co-support-line" hidden><span id="co-support-label"></span><strong id="co-support-price"></strong></div>
                        <div class="co-line" id="co-install-line" hidden><span>Installation</span><strong id="co-install-price"></strong></div>
                    @endunless
                </div>

                @unless ($isAcq)
                    <div style="padding:0 20px 16px">
                        <label for="co-coupon" style="font-size:12.5px;font-weight:650">Discount code</label>
                        <div style="display:flex;gap:8px;margin-top:6px">
                            <input id="co-coupon" name="coupon" maxlength="40" autocomplete="off" value="{{ old('coupon', $coupon?->code) }}" style="flex:1;min-width:0;height:40px;border:1px solid #DCDFE7;border-radius:10px;padding:0 12px;font:inherit;font-size:13.5px;text-transform:uppercase">
                            <button type="button" id="co-coupon-apply" class="btn btn-outline" style="height:40px" data-url="{{ route('checkout.coupon', $product) }}">Apply</button>
                        </div>
                        <div id="co-coupon-note" role="status" style="font-size:12.5px;margin-top:6px"></div>
                    </div>
                @endunless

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
            <p class="co-help">Questions before buying? @if ($helpUrl = \App\Support\Contact::whatsappUrl('Hello, I am at the checkout for '.$product->title.' and I have a question.'))<a href="{{ $helpUrl }}" target="_blank" rel="noopener noreferrer">Ask us on WhatsApp</a> or @endif<a href="{{ route('market.show', $product) }}">see product details</a></p>
        </aside>
    </form>

    <script>
    (function () {
        var form = document.getElementById('checkout-form');
        if (!form) return;
        var fmt = function (c) { return '$' + (c / 100).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); };
        var $ = function (id) { return document.getElementById(id); };
        var coupon = null;
        function update() {
            var total = parseInt($('co-total').dataset.base, 10) || 0;
            var lic = form.querySelector('input[name="license_type"]:checked');
            if (lic && lic.dataset.price) {
                total = parseInt(lic.dataset.price, 10);
                $('co-base-label').textContent = lic.dataset.label;
                $('co-base-price').textContent = fmt(total);
            }
            if ($('co-coupon-line')) {
                $('co-coupon-line').hidden = !coupon;
                if (coupon) {
                    // Same rule as the server: the licence never drops below $1.
                    var off = Math.max(0, Math.min(coupon.type === 'percent' ? Math.round(total * coupon.value / 100) : coupon.value, total - 100));
                    $('co-coupon-label').textContent = 'Code ' + coupon.code;
                    $('co-coupon-amount').textContent = '-' + fmt(off);
                    total -= off;
                }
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
        var couponInput = $('co-coupon'), couponButton = $('co-coupon-apply');
        function note(text, ok) { $('co-coupon-note').textContent = text; $('co-coupon-note').style.color = ok ? 'var(--ok-text)' : 'var(--bad-text)'; }
        function applyCoupon() {
            var code = couponInput.value.trim();
            coupon = null; note('', true); update();
            if (!code) return;
            couponButton.disabled = true;
            fetch(couponButton.dataset.url, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': form.querySelector('input[name="_token"]').value },
                body: JSON.stringify({ code: code })
            }).then(function (response) {
                return response.json().then(function (data) {
                    if (couponInput.value.trim() !== code) return;
                    if (response.ok) { coupon = data; note(data.label + ' the licence price', true); update(); }
                    else { note(data.message || 'That code could not be checked.', false); }
                });
            }).catch(function () { note('That code could not be checked. Please try again.', false); })
              .finally(function () { couponButton.disabled = false; });
        }
        if (couponInput) {
            couponButton.addEventListener('click', applyCoupon);
            couponInput.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); applyCoupon(); } });
            couponInput.addEventListener('input', function () { if (coupon) { coupon = null; note('', true); update(); } });
            if (couponInput.value) applyCoupon();
        }
        form.addEventListener('change', update);
        update();
    })();
    </script>
    @endif
</div>
@endsection
