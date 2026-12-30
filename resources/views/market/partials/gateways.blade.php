{{-- Payment method choice, shared by product and bundle checkout. --}}
@php
    $gateways = ['stripe' => (bool) config('services.stripe.secret'),
        'paystack' => config('services.paystack.secret_key') && strtoupper((string) config('services.paystack.currency')) === 'USD',
        'bachs' => (bool) config('services.bachs.secret_key')];
    if (! in_array(true, $gateways, true)) { $gateways['stripe'] = true; }
    $defaultGateway = old('gateway', $gateways['bachs'] ? 'bachs' : ($gateways['stripe'] ? 'stripe' : 'paystack'));
@endphp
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
                                <span class="co-opt-desc">Cards and local payment methods across Africa.</span>
                            </span>
                        </label>
                    @endif
                </div>
