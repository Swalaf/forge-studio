@extends('layouts.app')
@php
    $seoPrice = round(($product->isAcquisition() ? ($product->asking_price_cents ?? $product->price_cents) : $product->currentPriceCents()) / 100, 2);
    $seoImage = \App\Support\Seo::absolute($product->banner?->url());
    $seoDesc = \App\Support\Seo::describe($product->tagline, $product->description);
@endphp
@section('title', $product->title.($product->tagline ? ' — '.\Illuminate\Support\Str::limit($product->tagline, 60, '') : ''))
@section('meta_description', $seoDesc)
@section('whatsapp_topic', $product->title)
@section('canonical', route('market.show', $product))
@section('og_type', 'product')
@if ($seoImage) @section('og_image', $seoImage) @endif
@push('jsonld')
@php
    $seoApp = array_filter([
        '@type' => 'SoftwareApplication',
        'name' => $product->title,
        'description' => \App\Support\Seo::describe($product->description, $product->tagline),
        'url' => route('market.show', $product),
        'image' => $seoImage,
        'applicationCategory' => 'BusinessApplication',
        'applicationSubCategory' => $product->category?->name,
        'operatingSystem' => 'Linux, Windows (PHP web server)',
        'softwareVersion' => $product->current_version,
        'author' => $product->author ? ['@type' => 'Person', 'name' => $product->author->name] : null,
        'offers' => ['@type' => 'Offer', 'price' => number_format($seoPrice, 2, '.', ''), 'priceCurrency' => 'USD',
            'availability' => 'https://schema.org/InStock', 'url' => route('market.show', $product)]
            + ($product->priceEndsAt() ? ['priceValidUntil' => $product->priceEndsAt()->toDateString()] : []),
        'aggregateRating' => (int) $product->rating_count > 0
            ? ['@type' => 'AggregateRating', 'ratingValue' => round((float) $product->rating_avg, 1), 'ratingCount' => (int) $product->rating_count, 'bestRating' => 5, 'worstRating' => 1]
            : null,
    ]);
    $seoCrumbs = ['@type' => 'BreadcrumbList', 'itemListElement' => array_values(array_filter([
        ['@type' => 'ListItem', 'position' => 1, 'name' => 'Marketplace', 'item' => route('market.browse')],
        $product->category ? ['@type' => 'ListItem', 'position' => 2, 'name' => $product->category->name, 'item' => route('market.browse', ['category' => $product->category->slug])] : null,
        ['@type' => 'ListItem', 'position' => $product->category ? 3 : 2, 'name' => $product->title, 'item' => route('market.show', $product)],
    ]))];
@endphp
<script type="application/ld+json">{!! json_encode(['@context' => 'https://schema.org', '@graph' => [$seoApp, $seoCrumbs]], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
@endpush
@push('analytics')
<script>
    gtag('event', 'view_item', { currency: 'USD', value: {{ round(($product->isAcquisition() ? ($product->asking_price_cents ?? $product->price_cents) : $product->currentPriceCents()) / 100, 2) }}, items: [{ item_id: @json($product->slug), item_name: @json($product->title), item_category: @json($product->category?->name), price: {{ round(($product->isAcquisition() ? ($product->asking_price_cents ?? $product->price_cents) : $product->currentPriceCents()) / 100, 2) }} }] });
</script>
@endpush
@section('content')
<div class="container" style="padding-top:22px">
    <div class="eyebrow">Marketplace / {{ $product->category?->name }} / {{ $product->title }}</div>
</div>
<div class="container" style="padding-top:14px;display:flex;flex-wrap:wrap;gap:32px;align-items:flex-start">
    <div style="flex:3 1 460px;min-width:0">
        <div class="card" style="overflow:hidden">
            <div class="product-hero-shot"><x-product-image :product="$product" loading="eager" /></div>
        </div>

        <div style="padding:26px 0 0">
            <h2 style="font-size:22px;letter-spacing:-0.025em;font-weight:750;margin-bottom:12px">{{ $product->tagline }}</h2>
            <p style="font-size:15px;line-height:1.7;color:#4A5262;max-width:75ch;margin-bottom:24px;white-space:pre-line">{{ $product->description }}</p>

            @if ($video)<div style="margin-bottom:24px;max-width:75ch"><x-video-player :video="$video" /></div>@endif

            @php $releases = $product->versions()->where('status', 'approved')->latest('id')->take(10)->get(); @endphp
            @if ($releases->isNotEmpty())
                <div class="card card-pad" style="margin-bottom:24px">
                    <div class="eyebrow">Changelog</div>
                    @foreach ($releases as $release)
                        <div style="margin-top:14px">
                            <div style="font-weight:700;font-size:14px">v{{ $release->version }} <span style="font-weight:400;color:var(--muted);font-size:12.5px">· {{ ($release->reviewed_at ?? $release->created_at)->format('d M Y') }}</span></div>
                            @if ($release->changelog)
                                <p style="margin:4px 0 0;font-size:13.5px;line-height:1.6;color:#4A5262;white-space:pre-line">{{ $release->changelog }}</p>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endif

            @if (!empty($product->tech_stack))
                <div class="card card-pad" style="margin-bottom:16px">
                    <div class="eyebrow">Technologies</div>
                    <div style="display:flex;gap:7px;flex-wrap:wrap;margin-top:12px">
                        @foreach ($product->tech_stack as $tech)
                            <span class="mono" style="font-size:11.5px;background:var(--border-soft);border-radius:7px;padding:6px 10px;color:#39404F">{{ $tech }}</span>
                        @endforeach
                    </div>
                </div>
            @endif

            @if (!empty($product->requirements))
                <div class="card card-pad" style="margin-bottom:24px">
                    <div class="eyebrow">Requirements</div>
                    <div style="display:grid;gap:8px;margin-top:12px">
                        @foreach ($product->requirements as $k => $v)
                            <div style="display:flex;justify-content:space-between;font-size:13.5px;border-bottom:1px solid var(--border-soft);padding-bottom:7px">
                                <span style="color:var(--muted)">{{ $k }}</span><span style="font-weight:650">{{ $v }}</span>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            <div class="card card-pad" style="margin-bottom:14px">
                <div style="display:flex;gap:28px;align-items:center;margin-bottom:14px">
                    <div style="text-align:center;padding-right:28px;border-right:1px solid var(--border-soft)">
                        <div style="font-size:42px;font-weight:800;letter-spacing:-0.03em">{{ number_format($product->rating_avg, 1) }}</div>
                        <div class="mono" style="font-size:11px;color:var(--muted-2);margin-top:4px">{{ $product->rating_count }} reviews</div>
                    </div>
                    <div style="flex:1;display:grid;gap:7px">
                        @foreach ($ratingBars as $b)
                            <div style="display:flex;align-items:center;gap:12px">
                                <span class="mono" style="font-size:11.5px;color:var(--muted);width:14px">{{ $b['stars'] }}</span>
                                <div style="flex:1;height:7px;border-radius:99px;background:var(--border-soft);overflow:hidden"><div style="width:{{ $b['pct'] }}%;height:100%;background:#0B0F19"></div></div>
                                <span class="mono" style="font-size:11.5px;color:var(--muted-2);width:38px;text-align:right">{{ $b['pct'] }}%</span>
                            </div>
                        @endforeach
                    </div>
                </div>

                @auth
                    @if ($canReview)
                        <form method="POST" action="{{ route('reviews.store', $product) }}" style="border-top:1px solid var(--border-soft);padding-top:14px;display:grid;gap:10px">
                            @csrf
                            <div class="field">
                                <label>Your rating</label>
                                <select name="rating" required>
                                    <option value="5">★★★★★ 5</option>
                                    <option value="4">★★★★ 4</option>
                                    <option value="3">★★★ 3</option>
                                    <option value="2">★★ 2</option>
                                    <option value="1">★ 1</option>
                                </select>
                            </div>
                            <div class="field"><label>Review</label><textarea name="body" rows="3" required></textarea></div>
                            <button type="submit" class="btn btn-dark" style="justify-self:start">Post review</button>
                        </form>
                    @endif
                @endauth
            </div>

            <div style="display:grid;gap:12px">
                @forelse ($reviews as $review)
                    <div class="card card-pad">
                        <div style="display:flex;gap:12px;align-items:center">
                            <div class="dt-avatar">{{ $review->customer->initials() }}</div>
                            <div style="flex:1">
                                <div style="font-size:14px;font-weight:650">{{ $review->customer->name }} @if (in_array($review->customer_id, $verifiedBuyerIds, true))<x-pill tone="ok">Verified buyer</x-pill>@endif</div>
                                <div class="mono" style="font-size:11px;color:var(--muted-2);margin-top:2px">{{ $review->created_at->format('d M Y') }}</div>
                            </div>
                            <div style="font-size:13px;font-weight:700">★ {{ $review->rating }}</div>
                        </div>
                        <p style="margin-top:12px;font-size:13.5px;line-height:1.65;color:#4A5262">{{ $review->body }}</p>
                        @if ($review->reply_body)
                            <div style="margin-top:12px;padding:12px;background:var(--border-soft);border-radius:12px;font-size:13px;color:#4A5262">
                                <strong>Author reply:</strong> {{ $review->reply_body }}
                            </div>
                        @endif
                    </div>
                @empty
                    <p style="color:var(--muted)">No reviews yet — be the first.</p>
                @endforelse
            </div>
        </div>
    </div>

    <aside style="display:grid;gap:14px;flex:1 1 320px;min-width:0">
        <div class="card card-pad">
            @if ($product->is_studio_original)
                <span class="pill" style="background:#0B0F19;color:#fff">Studio original</span>
            @endif
            <h1 style="margin:14px 0 0;font-size:clamp(21px,2.6vw,26px);line-height:1.2;letter-spacing:-0.03em;font-weight:800">{{ $product->title }}</h1>
            <div style="display:flex;align-items:center;gap:12px;margin-top:10px;font-size:13px;color:var(--muted)">
                @if ($product->rating_count)
                    <span style="color:var(--ink);font-weight:700">★ {{ number_format($product->rating_avg, 1) }}</span>
                    <span>{{ $product->rating_count }} reviews</span> ·
                @endif
                <span>{{ $product->sales_count }} sales</span>
            </div>
            <div style="display:flex;align-items:baseline;gap:10px;margin:20px 0 4px">
                <span style="font-size:38px;font-weight:800;letter-spacing:-0.035em">{{ $product->priceFormatted() }}</span>
                @if ($was = $product->wasPriceCents())
                    <span class="price-was" style="font-size:16px">{{ \App\Models\Product::money($was) }}</span>
                @endif
                @if ($product->onSale())
                    <span class="sale-badge" style="align-self:center">{{ $product->saleDiscountPct() }}% OFF</span>
                @endif
            </div>
            <x-sale-countdown :product="$product" />
            <div style="font-size:12.5px;color:var(--muted)">Regular license · {{ config('support.free_months', 1) }} month free support · lifetime updates</div>
            @if ($product->supportPackages() || $product->offersInstallation())
                <div style="font-size:12.5px;color:var(--muted);margin-top:4px">
                    @if ($product->supportPackages()) Extended support from ${{ number_format(min($product->supportPackages()) / 100, 2) }}@endif
                    @if ($product->supportPackages() && $product->offersInstallation()) · @endif
                    @if ($product->offersInstallation()) Installation service ${{ number_format($product->installation_fee_cents / 100, 2) }}@endif
                </div>
            @endif
            @if ($recentPurchases['count'])
                <div style="font-size:12.5px;font-weight:600;color:var(--ok-text);margin-top:10px">Bought {{ $recentPurchases['count'] }} {{ Str::plural('time', $recentPurchases['count']) }} in the last 30 days, most recently {{ $recentPurchases['last_at']->diffForHumans() }}</div>
            @endif
            @if ($coupon)
                @php $couponLeft = $coupon->usesLeft(); @endphp
                <div style="margin-top:14px;border:1px dashed var(--accent);background:var(--accent-soft-bg);border-radius:12px;padding:12px 14px;font-size:13px;line-height:1.5">
                    <strong>{{ $coupon->label() }}{{ $coupon->first_purchase_only ? ' your first purchase' : '' }}</strong> with code <strong class="mono">{{ $coupon->code }}</strong>.
                    @if ($coupon->ends_at) Ends {{ $coupon->ends_at->format('d M Y, H:i') }} UTC.@endif
                    @if ($couponLeft !== null) {{ $couponLeft }} {{ Str::plural('use', $couponLeft) }} left.@endif
                </div>
            @endif
            <a href="{{ route('checkout.create', ['product' => $product] + ($coupon ? ['coupon' => $coupon->code] : [])) }}" class="btn btn-dark btn-block" style="height:50px;margin-top:18px">Buy now — {{ $product->priceFormatted() }}</a>
            @if ($product->demo_url)
                <a href="{{ $product->demo_url }}" class="btn btn-outline btn-block" style="height:46px;margin-top:10px" target="_blank" rel="noopener">Live demo ↗</a>
            @endif
            @if ($product->documentation_url)
                <a href="{{ $product->documentation_url }}" class="btn btn-ghost btn-block" style="height:42px;margin-top:8px" target="_blank" rel="noopener">Documentation ↗</a>
            @endif
            @if ($product->demo_credentials)
                <div style="margin-top:12px;border:1px solid var(--border);border-radius:12px;padding:12px 14px;background:var(--border-soft)">
                    <div style="display:flex;justify-content:space-between;align-items:center;gap:8px">
                        <span style="font-size:12px;font-weight:700;color:#39404F">Demo login</span>
                        <button type="button" class="btn btn-outline btn-sm" onclick="(function(b){var t=document.getElementById('demo-login').textContent.trim();var d=function(){b.textContent='Copied';setTimeout(function(){b.textContent='Copy'},1500)};if(navigator.clipboard&&window.isSecureContext){navigator.clipboard.writeText(t).then(d)}else{var a=document.createElement('textarea');a.value=t;document.body.appendChild(a);a.select();try{document.execCommand('copy');d()}catch(e){}document.body.removeChild(a)}})(this)">Copy</button>
                    </div>
                    <div id="demo-login" class="mono" style="margin-top:6px;font-size:12.5px;line-height:1.6;white-space:pre-line;overflow-wrap:anywhere">{{ $product->demo_credentials }}</div>
                </div>
            @endif
        </div>
        @foreach ($bundles as $bundle)
            <a href="{{ route('bundles.show', $bundle) }}" class="card card-pad" style="display:grid;gap:6px;color:inherit">
                <div style="font-weight:720">Save {{ \App\Models\Product::money($bundle->savingCents()) }} with {{ $bundle->title }}</div>
                <div style="font-size:13px;color:var(--muted)">{{ $bundle->products->pluck('title')->join(', ', ' and ') }} for {{ \App\Models\Product::money($bundle->price_cents) }}</div>
            </a>
        @endforeach
        @if ($articles->isNotEmpty())
            <div class="card card-pad" style="display:grid;gap:9px">
                <div style="font-weight:720">Guides and comparisons</div>
                @foreach ($articles as $article)
                    <a href="{{ $article->url() }}" style="font-size:13.5px;line-height:1.45">{{ $article->title }}</a>
                @endforeach
            </div>
        @endif
        @if ($product->affiliate_pct > 0 && ! $product->isAcquisition())
            <div class="card card-pad" style="display:grid;gap:8px">
                <div style="font-weight:720">Earn {{ $product->affiliate_pct }}% by sharing this script</div>
                <div style="font-size:13px;color:var(--muted)">That's ${{ number_format($product->currentPriceCents() * $product->affiliate_pct / 10000, 2) }} for every regular licence sold through your link.</div>
                @auth
                    @if (in_array(auth()->user()->role, ['customer', 'author'], true) && auth()->id() !== $product->author_id)
                        @php $affiliateLink = app(\App\Services\Affiliates\AffiliateService::class)->linkFor(auth()->user(), $product); @endphp
                        <div style="display:flex;gap:8px;align-items:center">
                            <code id="aff-share-link" class="mono" style="flex:1;min-width:0;overflow-wrap:anywhere;background:var(--border-soft);border-radius:8px;padding:7px 9px;font-size:12px">{{ $affiliateLink }}</code>
                            <button type="button" class="btn btn-outline btn-sm" onclick="(function(b){var t=document.getElementById('aff-share-link').textContent.trim();var d=function(){b.textContent='Copied';setTimeout(function(){b.textContent='Copy'},1500)};if(navigator.clipboard&&window.isSecureContext){navigator.clipboard.writeText(t).then(d)}else{var a=document.createElement('textarea');a.value=t;document.body.appendChild(a);a.select();try{document.execCommand('copy');d()}catch(e){}document.body.removeChild(a)}})(this)">Copy</button>
                        </div>
                    @endif
                @else
                    <a href="{{ route('register') }}" class="btn btn-outline btn-sm" style="justify-self:start">Sign up to get your link</a>
                @endauth
            </div>
        @endif
        <div class="card card-pad">
            <div style="display:flex;gap:12px;align-items:center">
                <div class="dash-logo" style="background:#0B0F19;color:#fff">{{ $product->is_studio_original ? 'F' : substr($product->author->name, 0, 1) }}</div>
                <div style="flex:1">
                    <div style="font-size:15px;font-weight:700">{{ $product->is_studio_original ? 'Forge Studio' : $product->author->name }}</div>
                    <div class="mono" style="font-size:10.5px;color:var(--muted);margin-top:2px">{{ $product->author->products()->count() }} products</div>
                </div>
            </div>
        </div>
    </aside>
</div>
<div style="height:60px"></div>
@endsection
