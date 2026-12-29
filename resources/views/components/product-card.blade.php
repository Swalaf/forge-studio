@props(['product'])
<a href="{{ route('market.show', $product) }}" class="product-card">
    <div class="product-shot">
        <x-product-image :product="$product" />
        <x-product-badges :product="$product" :limit="(int) \App\Support\ReviewSettings::get('badges_per_card')" class="badges-corner" />
        @if ($product->onSale())
            <span class="sale-badge" style="position:absolute;top:10px;right:10px">-{{ $product->saleDiscountPct() }}%</span>
        @endif
    </div>
    <div class="product-body">
        <div class="product-cat">{{ $product->category?->name ?? 'Uncategorized' }}</div>
        <div class="product-title">{{ $product->title }}</div>
        <x-product-rating :product="$product" style="margin-top:8px" />
        <div class="product-foot">
            <span>{{ $product->salesLabel() ?? ($product->current_version ? 'Version '.$product->current_version : '') }}</span>
            <span class="product-price">
                @if ($product->onSale())<span class="price-was" style="font-size:12px;margin-right:4px">{{ $product->regularPriceFormatted() }}</span>@endif{{ $product->priceFormatted() }}
            </span>
        </div>
        @if ($product->onSale() && $product->priceEndsAt())
            <div style="margin-top:8px"><x-sale-countdown :product="$product" compact /></div>
        @endif
    </div>
</a>
