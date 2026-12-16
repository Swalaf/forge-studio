@props(['product'])
@php
    // An ended sale is not shown again, so saving the form clears it.
    $saleActive = $product->onSale();
    $salePrice = old('sale_price_cents', $saleActive ? $product->sale_price_cents : null);
    $saleEndsIso = $saleActive && $product->sale_ends_at ? $product->sale_ends_at->toIso8601String() : '';
@endphp
<div class="sale-fields" style="border:1px dashed var(--border);border-radius:14px;padding:16px;display:grid;gap:12px">
    <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap">
        <div>
            <div style="font-weight:700;font-size:14px">Discount &amp; countdown</div>
            <div class="field-hint" style="margin:2px 0 0">Optional. Buyers see the old price crossed out and a live countdown until the end time. After it ends, the regular price comes back by itself.</div>
        </div>
        @if ($saleActive)
            <span class="pill" style="background:var(--ok-bg);color:var(--ok-text)">Sale running · {{ $product->saleDiscountPct() }}% off</span>
        @endif
    </div>
    <div class="field-row">
        <div class="field">
            <label for="sale-price-{{ $product->id ?? 'new' }}">Sale price (cents)</label>
            <input id="sale-price-{{ $product->id ?? 'new' }}" type="number" min="0" name="sale_price_cents" value="{{ $salePrice }}" placeholder="e.g. 1500 for $15.00">
        </div>
        <div class="field">
            <label for="sale-ends-{{ $product->id ?? 'new' }}">Sale ends (your local time)</label>
            <input id="sale-ends-{{ $product->id ?? 'new' }}" type="datetime-local" name="sale_ends_at" value="{{ old('sale_ends_at') }}" data-sale-ends-utc="{{ old('sale_ends_at') ? '' : $saleEndsIso }}">
            <input type="hidden" name="sale_timezone" value="{{ old('sale_timezone') }}" data-sale-timezone>
        </div>
    </div>
    <span class="field-hint" style="margin:0">Applies to the regular licence. Must be lower than the regular price. Leave the end time empty for a sale with no countdown; clear the sale price to stop the sale.</span>
</div>
<script>
(function () {
    var tz = document.querySelectorAll('[data-sale-timezone]');
    try { var zone = Intl.DateTimeFormat().resolvedOptions().timeZone; tz.forEach(function (el) { if (!el.value) el.value = zone; }); } catch (e) {}
    document.querySelectorAll('[data-sale-ends-utc]').forEach(function (el) {
        var iso = el.getAttribute('data-sale-ends-utc');
        if (!iso || el.value) return;
        var d = new Date(iso), p = function (n) { return String(n).padStart(2, '0'); };
        el.value = d.getFullYear() + '-' + p(d.getMonth() + 1) + '-' + p(d.getDate()) + 'T' + p(d.getHours()) + ':' + p(d.getMinutes());
    });
})();
</script>
