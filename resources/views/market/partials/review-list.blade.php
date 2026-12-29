@forelse ($reviews as $review)
    <article class="review-card" id="review-{{ $review->id }}">
        <header class="review-head">
            <x-review-avatar :review="$review" />
            <div style="flex:1;min-width:0">
                <div class="review-name">{{ $review->authorName() }} <x-review-origin :review="$review" /></div>
                <div class="review-meta">{{ collect([$review->country, $review->shownDate()?->format('d M Y'), $review->product_version ? 'Version '.$review->product_version : null, $review->edited_at ? 'Edited' : null])->filter()->implode(' · ') }}</div>
            </div>
            @if ($review->rating)<x-stars :rating="$review->rating" size="17" />@endif
        </header>
        @if ($review->title)<h3 class="review-title">{{ $review->title }}</h3>@endif
        <p class="review-body">{{ $review->body }}</p>
        @if ($scores = $review->categoryScores())
            <div class="review-scores">@foreach ($scores as $label => $score)<span>{{ $label }} <strong>{{ $score }}/5</strong></span>@endforeach</div>
        @endif
        @if ($review->media->isNotEmpty())
            <div class="review-shots">@foreach ($review->media as $shot)<a href="{{ $shot->url() }}" target="_blank" rel="noopener"><img src="{{ $shot->url() }}" alt="Screenshot {{ $loop->iteration }} from {{ $review->authorName() }}" loading="lazy"></a>@endforeach</div>
        @endif
        @if ($review->reply_body)
            <div class="review-reply">
                <div class="review-reply-head"><span class="dash-logo">F</span><strong>Developer response</strong>@if ($review->replied_at)<span>{{ $review->replied_at->format('d M Y') }}</span>@endif</div>
                <p>{{ $review->reply_body }}</p>
            </div>
        @endif
        <footer class="review-actions">
            <button type="button" class="review-btn" data-helpful="{{ route('reviews.helpful', $review) }}" aria-pressed="false">Helpful<span data-count>{{ $review->helpful_count ? ' ('.$review->helpful_count.')' : '' }}</span></button>
            <button type="button" class="review-btn review-btn-quiet" data-report="{{ route('reviews.report', $review) }}">Report</button>
        </footer>
    </article>
@empty
    <div class="review-empty"><strong>No reviews match these filters.</strong><span>Try another filter to see more.</span></div>
@endforelse
@if ($reviews->hasMorePages())
    <a href="{{ $reviews->nextPageUrl() }}" class="btn btn-outline" data-more style="justify-self:center">Show more reviews ({{ $reviews->total() - $reviews->lastItem() }} left)</a>
@endif
