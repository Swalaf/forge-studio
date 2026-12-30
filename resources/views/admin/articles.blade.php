@extends('layouts.dashboard')
@section('title', 'Blog & keywords')
@section('content')
<x-page-head eyebrow="Marketplace" title="Blog & keywords" subtitle="Plan what to write, review drafts, and see which articles bring visitors and sales. Drafts wait for your approval unless you switch on publishing by itself." />
@php $box = 'display:flex;justify-content:space-between;gap:12px;align-items:center;flex-wrap:wrap;padding:14px 18px;border-bottom:1px solid var(--border-soft);color:inherit'; @endphp

<h2 style="font-size:17px;font-weight:750;margin-bottom:10px">Waiting for your approval</h2>
<div class="card" style="margin-bottom:28px">
    @forelse ($drafts as $article)
        <a href="{{ route('admin.articles.edit', $article) }}" style="{{ $box }}">
            <span style="min-width:0;flex:1 1 260px"><strong style="font-size:14.5px">{{ $article->title }}</strong><br><span style="font-size:13px;color:var(--muted)">{{ $article->keyword }}</span></span>
            <span style="font-size:13px;color:var(--muted)">{{ number_format($article->wordCount()) }} words</span>
            @if ($article->ai_drafted_at) <x-pill>Written by AI</x-pill> @endif
            <x-pill tone="wait">Review</x-pill>
        </a>
    @empty
        <p style="padding:16px 18px;font-size:13.5px;color:var(--muted)">No drafts to review.</p>
    @endforelse
</div>

<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,340px),1fr));gap:20px;align-items:start;margin-bottom:28px">
    <div>
        <h2 style="font-size:17px;font-weight:750;margin-bottom:10px">Ideas</h2>
        <div class="card">
            @forelse ($ideas as $article)
                <div style="{{ $box }}">
                    <a href="{{ route('admin.articles.edit', $article) }}" style="min-width:0;flex:1 1 200px;color:inherit"><strong style="font-size:14px">{{ $article->title }}</strong><br><span style="font-size:12.5px;color:var(--muted)">{{ \App\Models\Article::TYPES[$article->type] }}{{ $article->product ? ', '.$article->product->title : '' }}</span>
                        @if ($article->draft_error)<br><span style="font-size:12.5px;color:var(--bad-text)">{{ $article->draft_error }}</span>@endif</a>
                    @if ($article->draft_requested_at)
                        <x-pill tone="wait">Writing</x-pill>
                    @elseif ($writerReady && ! $article->isComparison())
                        <form method="POST" action="{{ route('admin.articles.draft', $article) }}">@csrf<button class="btn btn-outline btn-sm">Write a draft</button></form>
                    @else
                        <a href="{{ route('admin.articles.edit', $article) }}" class="btn btn-outline btn-sm">Write</a>
                    @endif
                </div>
            @empty
                <p style="padding:16px 18px;font-size:13.5px;color:var(--muted)">No ideas yet. Add what your buyers search for, or start from your own scripts.</p>
            @endforelse
        </div>
    </div>
    <div style="display:grid;gap:16px">
        <form method="POST" action="{{ route('admin.articles.keywords') }}" class="card card-pad" style="display:grid;gap:14px">
            @csrf
            <div style="font-weight:750;font-size:15px">Add keywords</div>
            <div class="field"><label for="kw-list">What people search for (one per line)</label><textarea id="kw-list" name="keywords" rows="5" required placeholder="self hosted bulk email script&#10;mailchimp alternative&#10;swiftdesk vs zendesk">{{ old('keywords') }}</textarea><div class="field-hint">Google Search Console shows what already brings people to you.</div></div>
            <div class="field"><label for="kw-product">Script it is about</label><select id="kw-product" name="product_id"><option value="">None</option>@foreach ($products as $product)<option value="{{ $product->id }}" @selected(old('product_id') == $product->id)>{{ $product->title }}</option>@endforeach</select></div>
            <button class="btn btn-dark" style="justify-self:start">Add to ideas</button>
        </form>
        <form method="POST" action="{{ route('admin.articles.suggest') }}" class="card card-pad" style="display:grid;gap:10px">
            @csrf
            <div style="font-weight:750;font-size:15px">Start from your scripts</div>
            <p style="font-size:13.5px;color:var(--muted);line-height:1.55">Adds setup, cost and buying-guide ideas for what you sell. They are starting points, with no search numbers behind them.</p>
            <button class="btn btn-outline" style="justify-self:start">Suggest ideas</button>
        </form>
        <div class="card card-pad" style="display:grid;gap:10px">
            <div style="font-weight:750;font-size:15px">AI drafts</div>
            @if ($writerPaused)<p style="font-size:13.5px;color:var(--bad-text)">Paused for a few hours: the free limit is used up or the service is not answering.</p>@endif
            @if ($writerReady)
                <form method="POST" action="{{ route('admin.articles.weekly') }}" style="display:grid;gap:10px">
                    @csrf @method('PUT')
                    <div class="field"><label for="kw-weekly">Drafts to write by itself each week</label><input id="kw-weekly" type="number" name="drafts_per_week" min="0" max="7" value="{{ old('drafts_per_week', $weekly) }}"><div class="field-hint">0 means only when you ask. It pauses while {{ \App\Services\Blog\DraftWriter::MAX_WAITING }} drafts wait for you.</div></div>
                    <label style="display:flex;gap:8px;font-size:13.5px;line-height:1.5"><input type="checkbox" name="auto_publish" value="1" @checked($autoPublish)> <span>Publish each one by itself when it passes the checks, and keep the keyword list filled from your scripts.</span></label>
                    <button class="btn btn-outline" style="justify-self:start">Save</button>
                </form>
            @else
                <p style="font-size:13.5px;color:var(--muted);line-height:1.55">Off. To have first drafts written for you, add a free Google Gemini key to the server's .env file as <code>GEMINI_API_KEY</code>.</p>
            @endif
        </div>
    </div>
</div>

<h2 style="font-size:17px;font-weight:750;margin-bottom:10px">On the site</h2>
<div class="card table-scroll">
    @if ($live->isEmpty())
        <p style="padding:16px 18px;font-size:13.5px;color:var(--muted)">Nothing published yet.</p>
    @else
        <table class="plain-table">
            <thead><tr><th>Article</th><th>Published</th><th>Visits that started here</th><th>Orders</th><th>Sales</th></tr></thead>
            <tbody>
                @foreach ($live as $article)
                    <tr>
                        <td><a href="{{ route('admin.articles.edit', $article) }}" style="font-weight:650">{{ $article->title }}</a>
                            @if ($article->isComparison() && $article->checked_on?->lt(today()->subDays(\App\Services\Blog\ArticleChecker::FACTS_VALID_DAYS)))<br><span style="font-size:12.5px;color:var(--bad-text)">Check the facts again</span>@endif</td>
                        <td style="white-space:nowrap">@if ($article->isScheduled())<x-pill tone="wait">Scheduled</x-pill> @endif{{ $article->publish_at->format('d M Y') }}</td>
                        <td>{{ number_format($results[$article->id]['visits']) }}</td>
                        <td>{{ number_format($results[$article->id]['orders']) }}</td>
                        <td>{{ \App\Models\Product::money($results[$article->id]['cents']) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</div>
@endsection
