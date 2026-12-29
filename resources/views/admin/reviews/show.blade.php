@extends('layouts.dashboard')
@section('title', 'Review by '.$review->authorName())
@section('content')
<x-page-head :eyebrow="$review->product->title" :title="'Review by '.$review->authorName()">
    <x-slot:actions>
        @if ($review->status === 'published')<a href="{{ route('market.show', $review->product) }}#review-{{ $review->id }}" class="btn btn-outline btn-sm">See it on the site</a>@endif
        <a href="{{ route('admin.reviews.index', $review->isImported() ? ['tab' => 'imported'] : []) }}" class="btn btn-outline btn-sm">All reviews</a>
    </x-slot:actions>
</x-page-head>
<div class="admin-two">
    <div style="display:grid;gap:16px;min-width:0">
        <article class="review-card">
            <header class="review-head">
                <x-review-avatar :review="$review" />
                <div style="flex:1;min-width:0"><div class="review-name">{{ $review->authorName() }} <x-review-origin :review="$review" /></div>
                    <div class="review-meta">{{ collect([$review->country, $review->shownDate()?->format('d M Y') ?? 'Date unknown', $review->product_version ? 'Version '.$review->product_version : null])->filter()->implode(' · ') }}</div></div>
                @if ($review->rating)<x-stars :rating="$review->rating" size="18" />@endif
            </header>
            @if ($review->title)<h2 class="review-title">{{ $review->title }}</h2>@endif
            <p class="review-body">{{ $review->body }}</p>
            @if ($scores = $review->categoryScores())<div class="review-scores">@foreach ($scores as $label => $score)<span>{{ $label }} <strong>{{ $score }}/5</strong></span>@endforeach</div>@endif
            @if ($review->media->isNotEmpty())<div class="review-shots">@foreach ($review->media as $shot)<a href="{{ $shot->url() }}" target="_blank" rel="noopener"><img src="{{ $shot->url() }}" alt="Screenshot {{ $loop->iteration }}"></a>@endforeach</div>@endif
        </article>

        @if ($review->reports->whereNull('resolved_at')->isNotEmpty())
            <div class="card card-pad" style="display:grid;gap:10px">
                <strong>Reports</strong>
                @foreach ($review->reports->whereNull('resolved_at') as $report)<div style="font-size:14px;line-height:1.55">{{ \App\Models\ReviewReport::REASONS[$report->reason] ?? $report->reason }}@if ($report->details): {{ $report->details }}@endif <span class="field-hint">{{ $report->created_at->diffForHumans() }}</span></div>@endforeach
                <form method="POST" action="{{ route('admin.reviews.reports.resolve', $review) }}">@csrf<button class="btn btn-outline btn-sm">Keep the review and close the reports</button></form>
            </div>
        @endif

        <form method="POST" action="{{ route('admin.reviews.reply', $review) }}" class="card card-pad" style="display:grid;gap:12px">
            @csrf
            <div class="field"><label for="reply">Developer response</label><textarea id="reply" name="reply_body" rows="4" maxlength="2000" placeholder="Shown publicly under the review">{{ old('reply_body', $review->reply_body) }}</textarea></div>
            <button class="btn btn-dark btn-sm" style="justify-self:start">Save response</button>
        </form>

        @if ($review->isImported())
            <form method="POST" action="{{ route('admin.reviews.update', $review) }}" class="card card-pad" style="display:grid;gap:12px">
                @csrf @method('PUT')
                <strong>Edit the imported text</strong>
                <div class="field-row">
                    <div class="field"><label for="ed-product">Script</label><select id="ed-product" name="product_id">@foreach (\App\Models\Product::software()->orderBy('title')->pluck('title', 'id') as $id => $title)<option value="{{ $id }}" @selected($review->product_id === $id)>{{ $title }}</option>@endforeach</select></div>
                    <div class="field"><label for="ed-name">Name shown</label><input id="ed-name" name="display_name" required maxlength="60" value="{{ old('display_name', $review->display_name) }}"></div>
                    <div class="field"><label for="ed-country">Country</label><input id="ed-country" name="country" maxlength="60" value="{{ old('country', $review->country) }}"></div>
                </div>
                <div class="field"><label for="ed-title">Title</label><input id="ed-title" name="title" maxlength="120" value="{{ old('title', $review->title) }}"></div>
                <div class="field"><label for="ed-body">Text</label><textarea id="ed-body" name="body" rows="4" maxlength="3000" required>{{ old('body', $review->body) }}</textarea><span class="field-hint">Fix spelling or remove private details. Keep the meaning.</span></div>
                <button class="btn btn-outline btn-sm" style="justify-self:start">Save text</button>
            </form>
        @endif
        @if ($row = $review->importRow)
            <details class="card card-pad"><summary style="cursor:pointer;font-weight:700">Private source record</summary>
                <p class="review-body">{{ $row->source_text }}</p>
                <div class="review-meta" style="margin-top:10px;overflow-wrap:anywhere">{{ collect([$row->author_name, $row->contact, $row->import?->label])->filter()->implode(' · ') }}</div>
                <p class="field-hint">Only admins see this. It is stored encrypted.</p>
            </details>
        @endif
    </div>
    <div style="display:grid;gap:16px;min-width:0">
        <div class="card card-pad" style="display:grid;gap:13px">
            <div style="display:flex;justify-content:space-between;align-items:center"><strong>Decision</strong><x-pill :tone="['published' => 'ok', 'pending' => 'wait', 'rejected' => 'bad'][$review->status]">{{ \App\Models\Review::STATUSES[$review->status] }}</x-pill></div>
            @if ($review->flag_reason)<div class="admin-note">Held for you: {{ Str::lower($review->flag_reason) }}</div>@endif
            @if ($review->moderation_reason)<p class="field-hint">{{ \App\Models\Review::REJECT_REASONS[$review->moderation_reason] ?? $review->moderation_reason }}{{ $review->moderation_note ? ': '.$review->moderation_note : '' }}</p>@endif
            @if ($review->status !== 'published')<form method="POST" action="{{ route('admin.reviews.publish', $review) }}">@csrf<button class="btn btn-dark btn-block">Publish</button></form>
            @else<form method="POST" action="{{ route('admin.reviews.feature', $review) }}">@csrf<button class="btn btn-outline btn-block">{{ $review->is_featured ? 'Stop featuring' : 'Feature on the homepage' }}</button></form>@endif
            @if ($review->status !== 'rejected')
                <details @if ($errors->has('reason')) open @endif><summary style="cursor:pointer;font-size:14px;font-weight:650">Reject…</summary>
                    <form method="POST" action="{{ route('admin.reviews.reject', $review) }}" style="display:grid;gap:11px;margin-top:12px">
                        @csrf
                        <div class="field"><label for="rej">Which rule does it break?</label><select id="rej" name="reason" required><option value="">Choose…</option>@foreach (\App\Models\Review::REJECT_REASONS as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></div>
                        <div class="field"><label for="rej-note">Private note</label><input id="rej-note" name="note" maxlength="500"></div>
                        <button class="btn btn-danger btn-sm">Reject this review</button>
                    </form>
                </details>
            @endif
        </div>
        <div class="card card-pad">
            <strong>Proof</strong>
            <div class="admin-facts">
                <div><span>Source</span><b>{{ $review->sourceLabel() }}</b></div>
                <div><span>Paid order</span><b>@if ($review->is_verified && $review->license?->orderItem)<a href="{{ route('admin.orders.show', $review->license->orderItem->order_id) }}">Order {{ $review->license->orderItem->order_id }}</a>@else{{ $review->is_verified ? 'Yes' : 'None found' }}@endif</b></div>
                @if ($review->customer)<div><span>Account</span><b><a href="{{ route('admin.customers.show', $review->customer) }}">{{ $review->customer->name }}</a></b></div>@endif
                <div><span>Helpful votes</span><b>{{ $review->helpful_count }}</b></div>
                <div><span>Sent</span><b>{{ $review->created_at->format('d M Y, H:i') }}</b></div>
            </div>
        </div>
        <div class="card card-pad"><strong>History</strong>
            <div class="admin-facts">@forelse ($history as $entry)<div><span>{{ Str::ucfirst(str_replace('_', ' ', Str::after($entry->action, 'review.'))) }}<br>{{ $entry->created_at->format('d M Y, H:i') }}</span><b>{{ $entry->actor?->name ?? 'Customer or system' }}</b></div>@empty<p class="field-hint">No changes yet.</p>@endforelse</div>
        </div>
    </div>
</div>
@endsection
