{{-- Only things a buyer can check for themselves. --}}
@php $months = (int) config('support.free_months', 1); @endphp
<section class="container home-section" aria-labelledby="confidence-title">
    <div class="section-head"><div><div class="eyebrow eyebrow-accent">Before you pay</div><h2 id="confidence-title">See it working first, then decide</h2></div><a href="{{ route('demos') }}" class="btn btn-outline">Open the live demos</a></div>
    <ul class="confidence">
        <li><strong>Try it free</strong><span>Open a live demo and sign in with the login we show you. You do not need an account here.</span></li>
        <li><strong>Pay once, from any country</strong><span>Prices are in US dollars, with no monthly fee to us. Your card details go straight to the payment provider.</span></li>
        <li><strong>Get help setting it up</strong><span>{{ $months }} {{ Str::plural('month', $months) }} of support comes with every script. Where a script offers installation, we can put it on your server for you.</span></li>
        @if (isset(\App\Models\LegalPage::published()['refunds']))
            <li><strong>14-day refund policy</strong><span>If a script does not work as described and we cannot fix it, you can ask for your money back. <a href="{{ route('legal.show', 'refunds') }}">Read the policy</a></span></li>
        @endif
    </ul>
</section>
