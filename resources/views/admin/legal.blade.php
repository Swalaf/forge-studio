@extends('layouts.dashboard')
@section('title', 'Legal pages')
@section('content')
<x-page-head eyebrow="Operations" title="Legal pages" subtitle="Drafts that describe how your site works. They are a starting point and not legal advice, so ask a lawyer to check them if you can." />
<div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:18px">
    @foreach (\App\Models\LegalPage::PAGES as $slug => $title)
        <a href="{{ route('admin.legal.edit', $slug) }}" class="btn btn-sm {{ $slug === $page->slug ? 'btn-dark' : 'btn-outline' }}" @if ($slug === $page->slug) aria-current="page" @endif>{{ $title }}{{ isset($published[$slug]) ? ' ✓' : '' }}</a>
    @endforeach
</div>
<form method="POST" action="{{ route('admin.legal.update', $page->slug) }}" class="card card-pad" style="display:grid;gap:14px;max-width:900px">
    @csrf @method('PUT')
    <div style="display:flex;justify-content:space-between;gap:10px;align-items:center;flex-wrap:wrap"><strong style="font-size:15px">{{ $page->title() }}</strong>
        <x-pill :tone="$page->published_at ? 'ok' : 'wait'">{{ $page->hasUnpublishedChanges() ? 'Changes not published' : ($page->published_at ? 'Published' : 'Not published') }}</x-pill></div>
    <div class="field"><label for="lp-draft">Text</label><textarea id="lp-draft" name="draft" rows="26" required style="line-height:1.6">{{ old('draft', $page->draft) }}</textarea><div class="field-hint">Replace every part marked [FILL …] with your own rule, and remove anything that is not true for you. Start a heading with ## and a list item with a dash.</div></div>
    <div style="display:flex;gap:8px;flex-wrap:wrap"><button class="btn btn-outline">Save draft</button><button class="btn btn-dark" name="publish" value="1">Save and publish</button>@if ($page->published_at)<a href="{{ route('legal.show', $page->slug) }}" class="btn btn-ghost">View page</a>@endif</div>
</form>
@endsection
