@props(['product'])
<a href="{{ route('market.show', $product) }}" class="product-card">
    <div class="product-shot">
        <x-product-image :product="$product" />
        @if ($product->is_studio_original)
            <span class="badge-corner">Studio original</span>
        @endif
        @if ($product->onSale())
            <span class="sale-badge" style="position:absolute;top:10px;right:10px">-{{ $product->saleDiscountPct() }}%</span>
        @endif
    </div>
    <div class="product-body">
        <div class="product-cat">{{ $product->category?->name ?? 'Uncategorized' }}</div>
        <div class="product-title">{{ $product->title }}</div>
        <div class="product-foot">
            <span>@if ($product->rating_count)<strong style="color:var(--ink)">★ {{ number_format($product->rating_avg, 1) }}</strong> &nbsp; @endif{{ $product->sales_count }} sales</span>
            <span class="product-price">
                @if ($product->onSale())<span class="price-was" style="font-size:12px;margin-right:4px">{{ $product->regularPriceFormatted() }}</span>@endif{{ $product->priceFormatted() }}
            </span>
        </div>
        @if ($product->onSale() && $product->priceEndsAt())
            <div style="margin-top:8px"><x-sale-countdown :product="$product" compact /></div>
        @endif
    </div>
</a>
