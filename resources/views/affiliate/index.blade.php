@extends('layouts.dashboard')
@section('title', 'Affiliate programme')
@section('content')
<x-page-head eyebrow="Affiliate programme" title="Earn by sharing scripts" :subtitle="'Share your link. When someone buys within '.$cookieDays.' days, you earn the script\'s affiliate commission.'" />

<x-stat-grid :stats="[
    ['k' => 'In refund window', 'v' => '$'.number_format($stats['window'] / 100, 2), 'tone' => 'wait'],
    ['k' => 'Ready to be paid', 'v' => '$'.number_format($stats['ready'] / 100, 2), 'tone' => 'accent'],
    ['k' => 'Paid to you', 'v' => '$'.number_format($stats['paid'] / 100, 2), 'tone' => 'ok'],
    ['k' => 'Referred sales', 'v' => (string) $stats['sales']],
]" />

<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:16px;align-items:start;margin-bottom:16px">
    <div class="card card-pad" style="display:grid;gap:10px">
        <div style="font-weight:720">Your referral link</div>
        <p style="margin:0;color:var(--muted);font-size:13.5px">Works for every script with an affiliate commission. Add <span class="mono">?ref={{ $code }}</span> to any Forge Market page.</p>
        <div style="display:flex;gap:8px;align-items:center">
            <code class="mono" id="aff-home" style="flex:1;min-width:0;overflow-wrap:anywhere;background:var(--border-soft);border-radius:8px;padding:8px 10px;font-size:13px">{{ $homeLink }}</code>
            <button type="button" class="btn btn-outline btn-sm" data-copy="aff-home">Copy</button>
        </div>
        <p style="margin:0;color:var(--muted);font-size:12.5px">Commissions are held for {{ $holdDays }} days in case of refunds, then paid out manually. Refunded sales are cancelled. You can't earn on your own purchases or your own scripts.</p>
    </div>

    <form method="POST" action="{{ route($updateRoute) }}" class="card card-pad" style="display:grid;gap:10px">
        @csrf
        <div style="font-weight:720">Where should we pay you?</div>
        <div class="field">
            <label for="aff-payout">Payout details</label>
            <textarea id="aff-payout" name="affiliate_payout_details" rows="3" placeholder="Bank name, account name and number, or PayPal email" required>{{ old('affiliate_payout_details', $payoutDetails) }}</textarea>
        </div>
        <button class="btn btn-dark btn-sm" style="justify-self:start">Save payout details</button>
    </form>
</div>

<div class="card" style="overflow:hidden;margin-bottom:16px">
    <div style="padding:16px 20px;border-bottom:1px solid var(--border-soft);display:flex;justify-content:space-between;gap:12px;align-items:center;flex-wrap:wrap">
        <div style="font-weight:720">Scripts you can promote</div>
        <form method="GET" style="display:flex;gap:8px">
            <input type="search" name="q" value="{{ $search }}" placeholder="Search scripts" aria-label="Search scripts" style="height:36px;border:1px solid #DCDFE7;border-radius:10px;padding:0 12px">
            <button class="btn btn-outline btn-sm">Search</button>
        </form>
    </div>
    @forelse ($products as $product)
        @php $link = route('market.show', $product).'?ref='.$code; @endphp
        <div style="padding:12px 20px;border-bottom:1px solid var(--border-soft);display:grid;grid-template-columns:minmax(0,1fr) auto;gap:12px;align-items:center">
            <div style="min-width:0">
                <div style="font-weight:650">{{ $product->title }}</div>
                <div style="font-size:12.5px;color:var(--muted)">{{ $product->affiliate_pct }}% commission · earn ${{ number_format($product->currentPriceCents() * $product->affiliate_pct / 10000, 2) }} per regular sale</div>
                <code class="mono" id="aff-p-{{ $product->id }}" style="font-size:11.5px;color:var(--muted-2);overflow-wrap:anywhere">{{ $link }}</code>
            </div>
            <button type="button" class="btn btn-outline btn-sm" data-copy="aff-p-{{ $product->id }}">Copy link</button>
        </div>
    @empty
        <p style="padding:16px 20px;color:var(--muted)">No scripts match.</p>
    @endforelse
    <div style="padding:13px 18px">{{ $products->links() }}</div>
</div>

<div class="card" style="overflow:hidden">
    <div style="padding:16px 20px;border-bottom:1px solid var(--border-soft);font-weight:720">Your commissions</div>
    @forelse ($history as $c)
        <div style="padding:11px 20px;border-bottom:1px solid var(--border-soft);display:flex;justify-content:space-between;gap:12px;align-items:center;font-size:13.5px">
            <div>
                <div style="font-weight:650">{{ $c->product?->title ?? 'Script' }} · ${{ number_format($c->amount_cents / 100, 2) }}</div>
                <div style="font-size:12px;color:var(--muted)">{{ $c->rate_pct }}% of ${{ number_format($c->sale_cents / 100, 2) }} · {{ $c->created_at->format('d M Y') }}@if ($c->status === 'pending' && ! $c->isPayable()) · payable from {{ $c->available_at->format('d M Y') }}@endif</div>
            </div>
            <x-pill :tone="$c->stateTone()">{{ $c->stateLabel() }}</x-pill>
        </div>
    @empty
        <p style="padding:16px 20px;color:var(--muted)">No referred sales yet. Share a link to get started.</p>
    @endforelse
    <div style="padding:13px 18px">{{ $history->links() }}</div>
</div>

<script>
    document.addEventListener('click', function (event) {
        var button = event.target.closest('[data-copy]');
        if (!button) return;
        var source = document.getElementById(button.getAttribute('data-copy'));
        if (!source) return;
        var text = source.textContent.trim();
        var done = function () { var label = button.textContent; button.textContent = 'Copied'; setTimeout(function () { button.textContent = label; }, 1500); };
        if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(text).then(done); return; }
        var area = document.createElement('textarea'); area.value = text; area.style.position = 'fixed'; area.style.opacity = '0';
        document.body.appendChild(area); area.select();
        try { document.execCommand('copy'); done(); } catch (e) {}
        document.body.removeChild(area);
    });
</script>
@endsection
