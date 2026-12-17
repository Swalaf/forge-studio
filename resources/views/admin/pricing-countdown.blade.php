@extends('layouts.dashboard')
@section('title', 'Countdown pricing')
@section('content')
<x-page-head eyebrow="Marketplace" title="Countdown pricing" subtitle="Set the anchor and sale countdown for every product at once." />

<div style="display:grid;grid-template-columns:minmax(0,560px) minmax(0,1fr);gap:24px;align-items:start" class="pricing-grid">
    <form method="POST" action="{{ route('admin.pricing.apply') }}" class="card card-pad" style="display:grid;gap:16px">
        @csrf
        <div>
            <div style="font-weight:750;font-size:15px">How it works</div>
            <p class="field-hint" style="margin:4px 0 0">Each product gets prices worked out from <b>its own regular price</b>. Buyers see the anchor price with a countdown, then the sale price with a second countdown, then the regular price for good. This replaces any countdown already set on those products.</p>
        </div>

        <div class="field-row">
            <div class="field">
                <label for="pc-scope">Apply to</label>
                <select id="pc-scope" name="scope" onchange="document.getElementById('pc-cat').style.display = this.value === 'category' ? '' : 'none'">
                    <option value="all" @selected(old('scope', 'all') === 'all')>All live products ({{ $products->count() }})</option>
                    <option value="category" @selected(old('scope') === 'category')>One category</option>
                </select>
            </div>
            <div class="field" id="pc-cat" style="{{ old('scope') === 'category' ? '' : 'display:none' }}">
                <label for="pc-category">Category</label>
                <select id="pc-category" name="category_id">
                    @foreach ($categories as $category)
                        <option value="{{ $category->id }}" @selected((string) old('category_id') === (string) $category->id)>{{ $category->name }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <div class="field" style="max-width:280px">
            <label for="pc-start">Start (your local time)</label>
            <input id="pc-start" type="datetime-local" name="starts_at" value="{{ old('starts_at') }}">
            <span class="field-hint">Leave empty to start now.</span>
        </div>

        <div style="border:1px solid var(--border);border-radius:12px;padding:14px;display:grid;gap:10px">
            <div style="font-weight:700;font-size:13.5px">1 · Anchor price (cheapest)</div>
            <div class="field-row">
                <div class="field"><label for="pc-apct">% off regular price</label><input id="pc-apct" type="number" min="1" max="95" name="anchor_pct" value="{{ old('anchor_pct', 50) }}" data-preview></div>
                <div class="field"><label for="pc-ah">Runs for (hours)</label><input id="pc-ah" type="number" min="1" max="8760" name="anchor_hours" value="{{ old('anchor_hours', 24) }}" data-preview></div>
            </div>
        </div>

        <div style="border:1px solid var(--border);border-radius:12px;padding:14px;display:grid;gap:10px">
            <div style="font-weight:700;font-size:13.5px">2 · Sale price</div>
            <div class="field-row">
                <div class="field"><label for="pc-spct">% off regular price</label><input id="pc-spct" type="number" min="1" max="95" name="sale_pct" value="{{ old('sale_pct', 25) }}" data-preview></div>
                <div class="field"><label for="pc-sh">Runs for (hours)</label><input id="pc-sh" type="number" min="1" max="8760" name="sale_hours" value="{{ old('sale_hours', 48) }}" data-preview></div>
            </div>
            <span class="field-hint" style="margin:0">Leave a stage's two boxes empty to skip it.</span>
        </div>

        <div id="pc-preview" class="field-hint" style="margin:0;background:var(--border-soft);border-radius:10px;padding:10px 12px;color:var(--ink)"></div>

        <input type="hidden" name="timezone" id="pc-tz" value="{{ old('timezone') }}">
        <button type="submit" class="btn btn-dark" style="justify-self:start">Apply countdown</button>
    </form>

    <div style="display:grid;gap:16px">
        <div class="dt-main" style="flex:none">
            <div style="padding:14px 18px;font-weight:750">Current prices</div>
            <div class="dt-head" style="grid-template-columns:minmax(140px,2fr) 80px minmax(120px,1.4fr) minmax(110px,1.2fr);min-width:480px"><span>Product</span><span>Regular</span><span>Now</span><span>Countdown</span></div>
            @forelse ($products as $product)
                <div class="dt-row" style="grid-template-columns:minmax(140px,2fr) 80px minmax(120px,1.4fr) minmax(110px,1.2fr);min-width:480px">
                    <a class="dt-title" href="{{ route('admin.products.edit', $product) }}">{{ $product->title }}</a>
                    <span>{{ $product->regularPriceFormatted() }}</span>
                    <span style="font-weight:700">
                        {{ $product->priceFormatted() }}
                        @if ($product->pricePhase() === 'anchor') <span class="pill">Anchor</span>
                        @elseif ($product->pricePhase() === 'sale') <span class="pill">Sale</span>
                        @elseif ($product->promo_starts_at && $product->promo_starts_at->isFuture()) <span class="pill">Starts {{ $product->promo_starts_at->diffForHumans() }}</span>
                        @endif
                    </span>
                    <span>@if ($product->priceEndsAt())<x-sale-countdown :product="$product" compact />@else <span style="color:var(--muted)">—</span>@endif</span>
                </div>
            @empty
                <div class="dt-empty">No live products yet.</div>
            @endforelse
        </div>

        <form method="POST" action="{{ route('admin.pricing.clear') }}" class="card card-pad" style="display:grid;gap:10px" onsubmit="return confirm('Remove countdown pricing and go back to regular prices?')">
            @csrf
            <div style="font-weight:750">Stop all countdowns</div>
            <p class="field-hint" style="margin:0">Removes anchor and sale prices so products go straight back to their regular prices.</p>
            <input type="hidden" name="scope" value="all">
            <button type="submit" class="btn btn-outline" style="justify-self:start">Clear countdown on all products</button>
        </form>
    </div>
</div>
<style>@media (max-width: 980px) { .pricing-grid { grid-template-columns: 1fr !important; } }</style>
<script>
(function () {
    try { document.getElementById('pc-tz').value ||= Intl.DateTimeFormat().resolvedOptions().timeZone; } catch (e) {}
    var example = {{ (int) ($products->first()?->price_cents ?? 2000) }}, name = @json($products->first()?->title ?? 'a $20 product');
    function money(c) { return '$' + (c / 100).toFixed(c % 100 === 0 ? 0 : 2); }
    function v(id) { return parseInt(document.getElementById(id).value, 10) || 0; }
    function render() {
        var a = v('pc-apct'), ah = v('pc-ah'), s = v('pc-spct'), sh = v('pc-sh'), parts = [];
        if (a && ah) parts.push(money(Math.round(example * (100 - a) / 100)) + ' for ' + ah + 'h');
        if (s && sh) parts.push(money(Math.round(example * (100 - s) / 100)) + ' for ' + sh + 'h');
        parts.push(money(example) + ' after that');
        document.getElementById('pc-preview').innerHTML = '<b>Example — ' + name.replace(/</g, '&lt;') + ':</b> ' + parts.join(' → ');
    }
    document.querySelectorAll('[data-preview]').forEach(function (el) { el.addEventListener('input', render); });
    render();
})();
</script>
@endsection
