{{-- Asks a signed-in customer to rate scripts they own and have not reviewed. --}}
@php
    $toReview = \App\Models\Product::software()->live()->with('banner')
        ->whereIn('id', auth()->user()->licenses()->where('status', '!=', 'revoked')->select('product_id'))
        ->whereDoesntHave('reviews', fn ($query) => $query->where('customer_id', auth()->id()))->orderBy('title')->limit(3)->get();
@endphp
@if ($toReview->isNotEmpty())
    <div class="card card-pad" style="display:grid;gap:12px">
        <div><strong style="font-size:15.5px">How do you like {{ $toReview->count() === 1 ? $toReview->first()->title : 'your scripts' }}?</strong><p class="field-hint">Your honest rating helps other buyers. It takes about a minute.</p></div>
        @foreach ($toReview as $product)
            <div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap">
                <div class="dt-thumb"><x-product-image :product="$product" /></div>
                <span style="flex:1 1 130px;min-width:0;font-weight:650;font-size:14px">{{ $product->title }}</span>
                <a href="{{ route('market.show', $product) }}#write-review" class="btn btn-dark btn-sm">Rate it</a>
            </div>
        @endforeach
    </div>
@endif
