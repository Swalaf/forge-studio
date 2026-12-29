@extends('layouts.app')
@php
    $published = $article->isPublished();
    $product = $article->product?->isLive() ? $article->product : null;
    $list = $article->isComparison() ? ['Comparisons', route('compare.index')] : ['Blog', route('blog.index')];
    $rows = $article->isComparison() ? $article->comparisonRows() : [];
    $image = \App\Support\Seo::absolute($product?->banner?->url());
    $publisher = ['@type' => 'Organization', 'name' => \App\Support\Seo::siteName(), 'url' => url('/')];
@endphp
@section('title', $article->title)
@section('meta_description', \App\Support\Seo::describe($article->excerpt))
@section('canonical', $article->url())
@section('og_type', 'article')
@if ($image) @section('og_image', $image) @endif
@if (! $published) @section('robots', 'noindex, nofollow') @endif
@if ($published)
@push('jsonld')
<script type="application/ld+json">{!! json_encode(array_filter(['@context' => 'https://schema.org', '@type' => $article->isComparison() ? 'Article' : 'BlogPosting', 'headline' => $article->title, 'description' => $article->excerpt, 'url' => $article->url(), 'mainEntityOfPage' => $article->url(), 'image' => $image, 'datePublished' => $article->publish_at->toAtomString(), 'dateModified' => $article->lastChangedAt()->toAtomString(), 'author' => $publisher, 'publisher' => $publisher]), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
<script type="application/ld+json">{!! json_encode(['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => [
    ['@type' => 'ListItem', 'position' => 1, 'name' => $list[0], 'item' => $list[1]],
    ['@type' => 'ListItem', 'position' => 2, 'name' => $article->title, 'item' => $article->url()],
]], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
@endpush
@endif
@section('content')
<div class="container" style="padding-top:clamp(20px,4vw,40px);padding-bottom:60px">
    @if (! $published)
        <div class="alert alert-error">Preview. Only admins can see this page. <a href="{{ route('admin.articles.edit', $article) }}" style="text-decoration:underline">Back to editing</a></div>
    @endif
    <div style="display:flex;flex-wrap:wrap;gap:40px;align-items:flex-start">
        <article style="flex:3 1 480px;min-width:0;max-width:760px">
            <a href="{{ $list[1] }}" style="font-size:13px;color:var(--muted)">{{ $list[0] }}</a>
            <h1 style="margin:8px 0 10px;font-size:clamp(28px,4vw,40px);line-height:1.15;letter-spacing:-0.04em;font-weight:800">{{ $article->title }}</h1>
            @if ($published)
                <p style="font-size:13px;color:var(--muted);margin-bottom:24px">Published <time datetime="{{ $article->publish_at->toDateString() }}">{{ $article->publish_at->format('d M Y') }}</time>@if (! $article->lastChangedAt()->isSameDay($article->publish_at)), updated {{ $article->lastChangedAt()->format('d M Y') }}@endif</p>
            @endif
            @if ($article->video)<div style="margin-bottom:28px"><x-video-player :video="$article->video" /></div>@endif
            @if ($rows)
                <div class="card table-scroll" style="margin-bottom:10px">
                    <table class="plain-table">
                        <thead><tr><th></th><th>{{ $product?->title ?? 'Ours' }}</th><th>{{ $article->competitor }}</th></tr></thead>
                        <tbody>
                            @foreach ($rows as $row)
                                <tr><td style="font-weight:650">{{ $row['feature'] }}</td><td>{{ $row['ours'] }}</td><td>{{ $row['theirs'] }}@if ($row['source']) <a href="{{ $row['source'] }}" rel="nofollow noopener" target="_blank" style="font-size:12.5px;color:var(--muted);text-decoration:underline">source</a>@endif</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p style="font-size:13px;color:var(--muted);margin-bottom:28px">@if ($article->checked_on)Facts about {{ $article->competitor }} checked on {{ $article->checked_on->format('d M Y') }}. @endif We make {{ $product?->title ?? 'one of these products' }}, so check the sources and decide for yourself.</p>
            @endif
            <div class="prose">{!! $article->bodyHtml() !!}</div>
            <x-faq-list :faqs="$article->faqList()" />
            @if ($published)<x-link-to-this :title="$article->title" :url="$article->url()" />@endif
        </article>
        <aside style="flex:1 1 280px;min-width:0;max-width:380px;display:grid;gap:16px">
            @if ($product)<x-product-mention :product="$product" />@endif
            @if ($more->isNotEmpty())
                <div class="card card-pad" style="display:grid;gap:11px">
                    <div style="font-weight:720">Read next</div>
                    @foreach ($more as $other)
                        <a href="{{ $other->url() }}" style="font-size:14px;line-height:1.45">{{ $other->title }}</a>
                    @endforeach
                </div>
            @endif
        </aside>
    </div>
</div>
@endsection
