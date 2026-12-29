@extends('layouts.dashboard')
@section('title', $article->title)
@section('content')
<a href="{{ route('admin.articles.index') }}" style="font-size:13px;color:var(--muted)">Blog & keywords</a>
<x-page-head eyebrow="{{ \App\Models\Article::TYPES[$article->type] }}" :title="$article->title" subtitle="" />
<div style="display:flex;flex-wrap:wrap;gap:20px;align-items:flex-start">
    <form method="POST" action="{{ route('admin.articles.update', $article) }}" class="card card-pad" style="flex:3 1 460px;min-width:0;display:grid;gap:16px">
        @csrf @method('PUT')
        <div class="field"><label for="ar-title">Title</label><input id="ar-title" name="title" maxlength="150" required value="{{ old('title', $article->title) }}"></div>
        <div class="field-row">
            <div class="field"><label for="ar-keyword">Search it should answer</label><input id="ar-keyword" name="keyword" maxlength="150" required value="{{ old('keyword', $article->keyword) }}"></div>
            <div class="field"><label for="ar-product">Script it is about</label><select id="ar-product" name="product_id"><option value="">None</option>@foreach ($products as $product)<option value="{{ $product->id }}" @selected(old('product_id', $article->product_id) == $product->id)>{{ $product->title }}</option>@endforeach</select></div>
        </div>
        @unless ($article->approved_at)
            <div class="field-row">
                <div class="field"><label for="ar-type">Kind of page</label><select id="ar-type" name="type">@foreach (\App\Models\Article::TYPES as $key => $label)<option value="{{ $key }}" @selected(old('type', $article->type) === $key)>{{ $label }}</option>@endforeach</select></div>
                <div class="field"><label for="ar-slug">Page address</label><input id="ar-slug" name="slug" maxlength="170" required value="{{ old('slug', $article->slug) }}"><div class="field-hint">Fixed once you approve the article.</div></div>
            </div>
        @endunless
        <div class="field"><label for="ar-excerpt">Summary for search results</label><textarea id="ar-excerpt" name="excerpt" rows="2" maxlength="300">{{ old('excerpt', $article->excerpt) }}</textarea><div class="field-hint">Up to about 155 characters is shown.</div></div>
        <fieldset data-comparison style="border:1px solid var(--border);border-radius:12px;padding:14px;display:grid;gap:14px">
            <legend style="font-size:12px;font-weight:650;padding:0 4px">Comparison</legend>
            <div class="field-row">
                <div class="field"><label for="ar-competitor">Other product</label><input id="ar-competitor" name="competitor" maxlength="100" value="{{ old('competitor', $article->competitor) }}"></div>
                <div class="field"><label for="ar-checked">Facts checked on</label><input id="ar-checked" type="date" name="checked_on" max="{{ today()->toDateString() }}" value="{{ old('checked_on', $article->checked_on?->toDateString()) }}"></div>
            </div>
            <div class="field"><label for="ar-rows">Rows: feature | yours | theirs | link to the source</label><textarea id="ar-rows" name="comparison" rows="6" placeholder="Price | $85 once | $19 per agent a month | https://example.com/pricing">{{ old('comparison', $article->comparison) }}</textarea></div>
        </fieldset>
        <div class="field"><label for="ar-body">Article</label><textarea id="ar-body" name="body" rows="24" style="font-family:var(--font-mono);font-size:13px">{{ old('body', $article->body) }}</textarea><div class="field-hint">Use ## for a heading, **bold**, - for a list and [text](https://address) for a link.</div></div>
        <div class="field"><label for="ar-faqs">Questions and answers</label><textarea id="ar-faqs" name="faqs" rows="7" placeholder="Q: Do I need my own server?&#10;A: Yes. Any host with PHP works.">{{ old('faqs', $article->faqs) }}</textarea></div>
        <div style="display:flex;gap:8px;flex-wrap:wrap"><button class="btn btn-dark">Save</button><a href="{{ $article->url() }}" target="_blank" class="btn btn-ghost">{{ $article->isPublished() ? 'View' : 'Preview' }}</a></div>
    </form>
    <aside style="flex:1 1 280px;min-width:0;display:grid;gap:16px">
        <div class="card card-pad" style="display:grid;gap:12px">
            @if ($article->status === 'approved')
                <div style="font-weight:750;font-size:15px">{{ $article->isPublished() ? 'Live' : 'Scheduled' }}</div>
                <p style="font-size:13.5px;color:var(--muted)">{{ $article->publish_at->format('d M Y, H:i') }} UTC</p>
                <form method="POST" action="{{ route('admin.articles.unpublish', $article) }}">@csrf<button class="btn btn-outline btn-block">Take off the site</button></form>
            @else
                <div style="font-weight:750;font-size:15px">Approve</div>
                @if ($article->ai_drafted_at)<p style="font-size:13.5px;color:var(--muted);line-height:1.55">AI wrote the first draft. Read it all and check every fact before approving.</p>@endif
                @if ($problems)
                    <p style="font-size:13.5px">Fix these first, then save:</p>
                    <ul style="font-size:13.5px;line-height:1.55;padding-left:18px;display:grid;gap:7px">@foreach ($problems as $problem)<li>{{ $problem }}</li>@endforeach</ul>
                @else
                    <form method="POST" action="{{ route('admin.articles.approve', $article) }}" style="display:grid;gap:12px">
                        @csrf
                        <div class="field"><label for="ar-when">Publish on (UTC)</label><input id="ar-when" type="datetime-local" name="publish_at" value="{{ old('publish_at') }}"><div class="field-hint">Leave empty to publish now.</div></div>
                        <button class="btn btn-dark btn-block">Approve and publish</button>
                    </form>
                @endif
            @endif
        </div>
        @if ($article->video)
            <div class="card card-pad" style="display:grid;gap:8px"><div style="font-weight:750;font-size:15px">Video</div><a href="{{ route('admin.videos.edit', $article->video) }}" style="font-size:13.5px;line-height:1.5">{{ $article->video->title }}</a>@if (! $article->video->transcript)<p style="font-size:13px;color:var(--muted);line-height:1.5">Add its transcript for a better draft.</p>@endif</div>
        @endif
        @if ($article->status === 'idea' && $writerReady)
            <form method="POST" action="{{ route('admin.articles.draft', $article) }}" class="card card-pad" style="display:grid;gap:10px">@csrf
                <div style="font-weight:750;font-size:15px">Write a draft for me</div>
                @if ($article->draft_requested_at)<p style="font-size:13.5px;color:var(--muted)">On its way.</p>@else<p style="font-size:13.5px;color:var(--muted);line-height:1.55">It goes to your drafts for review. {{ $article->isComparison() ? 'Save the comparison rows first so it works from checked facts.' : '' }}</p><button class="btn btn-outline">Write a draft</button>@endif
            </form>
        @endif
        @if ($article->status !== 'approved')
            <form method="POST" action="{{ route('admin.articles.destroy', $article) }}">@csrf @method('DELETE')<button class="btn btn-ghost btn-sm" style="color:var(--bad-text)" onclick="return confirm('Delete this article?')">Delete</button></form>
        @endif
    </aside>
</div>
@push('scripts')
<script>
(function () {
    var type = document.getElementById('ar-type'), box = document.querySelector('[data-comparison]');
    var sync = function () { box.style.display = (type ? type.value : @json($article->type)) === 'post' ? 'none' : 'grid'; };
    if (type) { type.addEventListener('change', sync); }
    sync();
})();
</script>
@endpush
@endsection
