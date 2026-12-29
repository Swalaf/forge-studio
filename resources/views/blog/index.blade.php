@extends('layouts.app')
@section('title', $heading)
@section('meta_description', $intro)
@if ($articles->isEmpty()) @section('robots', 'noindex, follow') @endif
@if ($articles->currentPage() > 1) @section('canonical', $articles->url($articles->currentPage())) @endif
@section('content')
<div class="container" style="padding-top:clamp(20px,4vw,40px);padding-bottom:60px">
    <h1 style="font-size:clamp(24px,3.2vw,32px);letter-spacing:-0.035em;font-weight:800">{{ $heading }}</h1>
    <p style="margin:8px 0 24px;color:var(--muted);max-width:60ch">{{ $intro }}</p>
    <div class="grid-cards">
        @forelse ($articles as $article)
            <a href="{{ $article->url() }}" class="card card-pad" style="display:grid;gap:9px;color:inherit;align-content:start">
                <h2 style="font-size:18px;font-weight:750;letter-spacing:-0.02em;line-height:1.35">{{ $article->title }}</h2>
                <p style="font-size:14px;color:var(--muted);line-height:1.55">{{ $article->excerpt }}</p>
                <time datetime="{{ $article->publish_at->toDateString() }}" style="font-size:12.5px;color:var(--muted-2)">{{ $article->publish_at->format('d M Y') }}</time>
            </a>
        @empty
            <p style="color:var(--muted)">Nothing here yet. Try our <a href="{{ route('tools.index') }}">free tools</a> or <a href="{{ route('market.browse') }}">browse the scripts</a>.</p>
        @endforelse
    </div>
    <div style="margin-top:24px">{{ $articles->links() }}</div>
</div>
@endsection
