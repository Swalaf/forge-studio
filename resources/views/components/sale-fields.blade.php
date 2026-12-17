@props(['product'])
@php
    // Stages that already ended are not shown again, so saving the form clears them.
    $phase = $product->exists ? $product->pricePhase() : null;
    $notStarted = $product->promo_starts_at && $product->promo_starts_at->isFuture();
    $anchorLive = $product->anchor_price_cents !== null && ($product->anchor_ends_at === null || $product->anchor_ends_at->isFuture());
    $saleLive = $product->sale_price_cents !== null && ($product->sale_ends_at === null || $product->sale_ends_at->isFuture());
    $iso = fn ($dt, $show) => $show && $dt ? $dt->toIso8601String() : '';
    $fid = $product->id ?? 'new';
@endphp
<div class="sale-fields" style="border:1px dashed var(--border);border-radius:14px;padding:16px;display:grid;gap:14px">
    <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:10px;flex-wrap:wrap">
        <div>
            <div style="font-weight:700;font-size:14px">Countdown pricing</div>
            <div class="field-hint" style="margin:2px 0 0;max-width:560px">Optional. Buyers first get the <b>anchor price</b> (cheapest) with a countdown, then the <b>sale price</b> with a second countdown, then the regular price for good until you set a new countdown. Fill only the sale price for a single-stage sale.</div>
        </div>
        @if ($phase === 'anchor')
            <span class="pill" style="background:var(--ok-bg);color:var(--ok-text)">Anchor price running · {{ $product->saleDiscountPct() }}% off</span>
        @elseif ($phase === 'sale')
            <span class="pill" style="background:var(--ok-bg);color:var(--ok-text)">Sale price running · {{ $product->saleDiscountPct() }}% off</span>
        @elseif ($notStarted)
            <span class="pill">Starts {{ $product->promo_starts_at->diffForHumans() }}</span>
        @endif
    </div>

    <div class="field" style="max-width:300px">
        <label for="promo-start-{{ $fid }}">Start (your local time)</label>
        <input id="promo-start-{{ $fid }}" type="datetime-local" name="promo_starts_at" value="{{ old('promo_starts_at') }}" data-local-from-utc="{{ old('promo_starts_at') ? '' : $iso($product->promo_starts_at, $notStarted) }}">
        <span class="field-hint">Leave empty to start as soon as you save.</span>
    </div>

    <div class="field-row">
        <div class="field">
            <label for="anchor-price-{{ $fid }}">1 · Anchor price (cents)</label>
            <input id="anchor-price-{{ $fid }}" type="number" min="0" name="anchor_price_cents" value="{{ old('anchor_price_cents', $anchorLive ? $product->anchor_price_cents : null) }}" placeholder="e.g. 1000 for $10.00">
        </div>
        <div class="field">
            <label for="anchor-ends-{{ $fid }}">Anchor price ends</label>
            <input id="anchor-ends-{{ $fid }}" type="datetime-local" name="anchor_ends_at" value="{{ old('anchor_ends_at') }}" data-local-from-utc="{{ old('anchor_ends_at') ? '' : $iso($product->anchor_ends_at, $anchorLive) }}">
        </div>
    </div>

    <div class="field-row">
        <div class="field">
            <label for="sale-price-{{ $fid }}">2 · Sale price (cents)</label>
            <input id="sale-price-{{ $fid }}" type="number" min="0" name="sale_price_cents" value="{{ old('sale_price_cents', $saleLive ? $product->sale_price_cents : null) }}" placeholder="e.g. 1500 for $15.00">
        </div>
        <div class="field">
            <label for="sale-ends-{{ $fid }}">Sale price ends</label>
            <input id="sale-ends-{{ $fid }}" type="datetime-local" name="sale_ends_at" value="{{ old('sale_ends_at') }}" data-local-from-utc="{{ old('sale_ends_at') ? '' : $iso($product->sale_ends_at, $saleLive) }}">
        </div>
    </div>
    <input type="hidden" name="sale_timezone" value="{{ old('sale_timezone') }}" data-sale-timezone>

    <span class="field-hint" style="margin:0">Applies to the regular licence. Anchor price &lt; sale price &lt; regular price, and the sale must end after the anchor price ends. Leave an end time empty to keep that price until you remove it. Clear a price to switch that stage off.</span>
</div>
<script>
(function () {
    try { var zone = Intl.DateTimeFormat().resolvedOptions().timeZone; document.querySelectorAll('[data-sale-timezone]').forEach(function (el) { if (!el.value) el.value = zone; }); } catch (e) {}
    document.querySelectorAll('[data-local-from-utc]').forEach(function (el) {
        var iso = el.getAttribute('data-local-from-utc');
        if (!iso || el.value) return;
        var d = new Date(iso), p = function (n) { return String(n).padStart(2, '0'); };
        el.value = d.getFullYear() + '-' + p(d.getMonth() + 1) + '-' + p(d.getDate()) + 'T' + p(d.getHours()) + ':' + p(d.getMinutes());
    });
})();
</script>
