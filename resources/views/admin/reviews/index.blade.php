@extends('layouts.dashboard')
@section('title', 'Reviews & ratings')
@section('content')
<x-page-head eyebrow="Reviews & Ratings" :title="$tab === 'imported' ? 'Historical testimonials' : 'Customer reviews'" subtitle="Check every review against the same rules, whatever its rating. A low rating is never a reason to reject one.">
    <x-slot:actions>
        <a href="{{ route('admin.review-imports.index') }}" class="btn btn-dark btn-sm">Import feedback</a>
        <a href="{{ route('admin.reviews.export', request()->only('tab', 'q', 'product', 'stars')) }}" class="btn btn-outline btn-sm">Export CSV</a>
    </x-slot:actions>
</x-page-head>
<x-stat-grid :stats="$stats" />
<div class="card" style="overflow:hidden">
    <div class="dt-tabs">
        @foreach (\App\Http\Controllers\Admin\CustomerReviewController::TABS as $key => $label)
            <a href="{{ route('admin.reviews.index', ['tab' => $key] + request()->only('q', 'product', 'stars')) }}" class="dt-tab {{ $tab === $key ? 'is-active' : '' }}" @if ($tab === $key) aria-current="page" @endif>{{ $label }}@if ($counts[$key] ?? 0) ({{ $counts[$key] }})@endif</a>
        @endforeach
    </div>
    <form method="GET" class="field admin-filter">
        <input type="hidden" name="tab" value="{{ $tab }}">
        <input type="search" name="q" value="{{ request('q') }}" placeholder="Search text or name" aria-label="Search">
        <select name="product" aria-label="Script"><option value="">Every script</option>@foreach ($products as $id => $title)<option value="{{ $id }}" @selected(request('product') == $id)>{{ $title }}</option>@endforeach</select>
        <select name="stars" aria-label="Stars"><option value="">Every rating</option>@for ($i = 5; $i >= 1; $i--)<option value="{{ $i }}" @selected(request('stars') == $i)>{{ $i }} {{ Str::plural('star', $i) }}</option>@endfor</select>
        <button class="btn btn-dark" style="height:44px">Filter</button>
    </form>
    @if ($reviews->isEmpty())
        <p style="padding:44px 18px;text-align:center;color:var(--muted);font-size:14px">Nothing here. New reviews show up as soon as customers send them.</p>
    @else
        <form method="POST" action="{{ route('admin.reviews.bulk') }}" data-select-form>
            @csrf
            @foreach ($reviews as $review)
                <div class="admin-review">
                    <input type="checkbox" name="reviews[]" value="{{ $review->id }}" aria-label="Select the review by {{ $review->authorName() }}">
                    <x-review-avatar :review="$review" size="38" />
                    <div style="flex:1;min-width:0">
                        <div class="review-name"><a href="{{ route('admin.reviews.show', $review) }}">{{ $review->authorName() }}</a> <x-review-origin :review="$review" /></div>
                        <div class="review-meta">{{ $review->product->title }}{{ $review->shownDate() ? ' · '.$review->shownDate()->format('d M Y') : '' }}{{ $review->media->count() ? ' · '.$review->media->count().' '.Str::plural('screenshot', $review->media->count()) : '' }}</div>
                        <p class="review-body" style="font-size:14px">{{ Str::limit(($review->title ? $review->title.'. ' : '').$review->body, 260) }}</p>
                        @if ($review->flag_reason)<div class="admin-note">Held for you: {{ Str::lower($review->flag_reason) }}</div>@endif
                        @if ($review->open_reports_count)<div class="admin-note">Reported {{ $review->open_reports_count }} {{ Str::plural('time', $review->open_reports_count) }}</div>@endif
                    </div>
                    <div class="admin-review-side">
                        @if ($review->rating)<x-stars :rating="$review->rating" size="15" />@endif
                        <x-pill :tone="['published' => 'ok', 'pending' => 'wait', 'rejected' => 'bad'][$review->status]">{{ \App\Models\Review::STATUSES[$review->status] }}</x-pill>
                        <a href="{{ route('admin.reviews.show', $review) }}" class="btn btn-outline btn-sm">Open</a>
                    </div>
                </div>
            @endforeach
            <div class="admin-bulk field">
                <label class="admin-check"><input type="checkbox" data-select-all> Select all on this page</label>
                <button class="btn btn-dark btn-sm" name="action" value="publish">Publish selected</button>
                <select name="reason" aria-label="Reason for rejecting"><option value="">Reason to reject…</option>@foreach (\App\Models\Review::REJECT_REASONS as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select>
                <button class="btn btn-outline btn-sm" name="action" value="reject">Reject selected</button>
            </div>
        </form>
    @endif
</div>
<div style="margin-top:14px">{!! $reviews->links() !!}</div>
@include('admin.reviews.select-script')
@endsection
