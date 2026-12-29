@props(['product'])
{{-- A rating when there is one, otherwise something true and useful. Never empty stars. --}}
<span {{ $attributes->merge(['class' => 'rating-line']) }}>
    @if ($product->rating_count)
        <x-stars :rating="$product->rating_avg" size="14" /><strong>{{ number_format($product->rating_avg, 1) }}</strong><span>({{ number_format($product->rating_count) }})</span>
    @elseif ($product->demo_url)
        <span class="rating-alt">View live demo</span>
    @elseif ($product->isNewRelease())
        <span class="rating-alt">Be the first to review</span>
    @else
        <span class="rating-alt">Explore features</span>
    @endif
</span>
