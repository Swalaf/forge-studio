@props(['product'])
<a href="{{ route('market.show', $product) }}" class="card card-pad" style="display:grid;gap:12px;color:inherit">
    @if ($product->banner)<div style="aspect-ratio:16/9;border-radius:10px;overflow:hidden"><x-product-image :product="$product" /></div>@endif
    <div>
        <div style="font-size:16px;font-weight:750">{{ $product->title }}</div>
        <div style="font-size:13.5px;color:var(--muted);line-height:1.5;margin-top:4px">{{ $product->tagline }}</div>
    </div>
    <span class="btn btn-dark btn-block">See {{ Str::limit($product->title, 18) }}, {{ $product->priceFormatted() }}</span>
</a>
