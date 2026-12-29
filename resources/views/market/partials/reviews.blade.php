<section class="reviews" id="reviews" aria-labelledby="reviews-title">
    <div class="reviews-top">
        <div>
            <div class="eyebrow eyebrow-accent">Customer reviews</div>
            <h2 id="reviews-title">What buyers say about {{ $product->title }}</h2>
        </div>
        @if ($canReview)
            <button type="button" class="btn btn-dark" data-open="review-dialog">{{ $myReview ? 'Edit your review' : 'Write a review' }}</button>
        @elseif ($summary['reviews'])
            <button type="button" class="btn btn-outline" data-open="review-how">Write a review</button>
        @endif
    </div>

    @if ($myReview && $myReview->status === 'pending')
        <div class="alert alert-success" style="margin:0">Your review is waiting to be checked. You can still change it.</div>
    @elseif ($myReview && $myReview->status === 'rejected')
        <div class="alert alert-error" style="margin:0">Your review was not published: {{ Str::lower(\App\Models\Review::REJECT_REASONS[$myReview->moderation_reason] ?? 'it broke a rule') }}. You can edit it and send it again.</div>
    @endif

    @if (! $summary['reviews'])
        <div class="reviews-none">
            <div class="reviews-none-mark" aria-hidden="true">“</div>
            <div>
                <strong>{{ $product->isNewRelease() ? 'This is a new release. Be the first to review it.' : 'Be the first to review '.$product->title.'.' }}</strong>
                <p>Reviews here come from real customers. Until the first one arrives, try it for yourself.</p>
                <div class="reviews-none-actions">
                    @if ($canReview)<button type="button" class="btn btn-dark" data-open="review-dialog">Write the first review</button>@endif
                    @if ($product->demo_url)<a href="{{ $product->demo_url }}" target="_blank" rel="noopener" class="btn btn-outline">View live demo</a>@endif
                    @if ($product->documentation_url)<a href="{{ $product->documentation_url }}" target="_blank" rel="noopener" class="btn btn-outline">Read the documentation</a>@endif
                    @unless ($canReview)<button type="button" class="btn btn-ghost" data-open="review-how">I already use it</button>@endunless
                </div>
            </div>
        </div>
    @else
        <div class="reviews-summary">
            @if ($summary['ratings'])
                <div class="reviews-score">
                    <div class="reviews-score-n">{{ number_format($summary['average'], 1) }}</div>
                    <x-stars :rating="$summary['average']" size="22" />
                    <div class="reviews-score-c">{{ number_format($summary['ratings']) }} {{ Str::plural('rating', $summary['ratings']) }}</div>
                </div>
                <div class="reviews-bars">
                    @foreach ($summary['stars'] as $star => $bar)
                        <button type="button" class="reviews-bar" data-star="{{ $star }}" aria-label="Show {{ $star }} star reviews, {{ $bar['pct'] }}%">
                            <span>{{ $star }} star</span><span class="reviews-track"><i style="width:{{ $bar['pct'] }}%"></i></span><span class="mono">{{ $bar['pct'] }}% ({{ $bar['count'] }})</span>
                        </button>
                    @endforeach
                </div>
            @endif
            @if ($summary['categories'])
                <div class="reviews-cats">
                    @foreach ($summary['categories'] as $category)
                        <div><span>{{ $category['label'] }}</span><span class="reviews-track"><i style="width:{{ $category['average'] * 20 }}%"></i></span><strong>{{ number_format($category['average'], 1) }}</strong></div>
                    @endforeach
                </div>
            @endif
        </div>
        <p class="reviews-basis">
            {{ $summary['verified'] }} of {{ $summary['reviews'] }} {{ $summary['reviews'] === 1 ? 'review is from a verified purchase' : 'reviews are from verified purchases' }}.
            @if ($summary['imported']) {{ $summary['imported'] }} came from earlier customers outside this site and {{ $summary['imported'] === 1 ? 'is' : 'are' }} labelled.@if (! \App\Support\ReviewSettings::get('count_imported')) They do not count towards the score.@endif @endif
            @if ($summary['testimonials']) {{ $summary['testimonials'] }} {{ $summary['testimonials'] === 1 ? 'testimonial has' : 'testimonials have' }} no star rating and {{ $summary['testimonials'] === 1 ? 'does' : 'do' }} not count towards the score.@endif
        </p>

        <form class="reviews-filters" data-review-filters action="{{ route('market.show', $product) }}#reviews">
            <label><span class="visually-hidden">Sort reviews</span><select name="sort">@foreach (\App\Http\Controllers\ReviewController::SORTS as $key => $label)<option value="{{ $key }}" @selected(request('sort') === $key)>{{ $label }}</option>@endforeach</select></label>
            <label><span class="visually-hidden">Stars</span><select name="stars"><option value="">All ratings</option>@for ($i = 5; $i >= 1; $i--)<option value="{{ $i }}" @selected(request('stars') == $i)>{{ $i }} {{ Str::plural('star', $i) }}</option>@endfor</select></label>
            @if ($summary['categories'])
                <label><span class="visually-hidden">Rating category</span><select name="category"><option value="">All categories</option>@foreach ($summary['categories'] as $key => $category)<option value="{{ $key }}" @selected(request('category') === $key)>{{ $category['label'] }}</option>@endforeach</select></label>
            @endif
            @if ($summary['verified'])<label class="chip-check"><input type="checkbox" name="verified" value="1" @checked(request('verified'))><span>Verified purchases</span></label>@endif
            @if ($summary['with_media'])<label class="chip-check"><input type="checkbox" name="photos" value="1" @checked(request('photos'))><span>With screenshots</span></label>@endif
            <noscript><button class="btn btn-outline btn-sm">Apply</button></noscript>
        </form>
        <div class="review-list" data-review-list data-url="{{ route('reviews.index', $product) }}" aria-live="polite">@include('market.partials.review-list')</div>
    @endif
</section>

@if ($canReview)
    <dialog class="review-dialog" id="review-dialog" aria-labelledby="review-dialog-title" @if ($errors->hasAny(['rating', 'body', 'title', 'screenshots', 'screenshots.*', 'avatar', 'country', 'display_name', 'product_version'])) data-open-now @endif>
        <div class="review-dialog-head"><h2 id="review-dialog-title">{{ $myReview ? 'Edit your review of' : 'Review' }} {{ $product->title }}</h2><button type="button" class="review-x" data-close aria-label="Close">×</button></div>
        @include('market.partials.review-form', ['action' => route('reviews.store', $product), 'review' => $myReview, 'name' => \App\Models\Review::shortName(auth()->user()->name), 'stars' => null])
    </dialog>
@else
    <dialog class="review-dialog review-dialog-sm" id="review-how" aria-labelledby="review-how-title">
        <div class="review-dialog-head"><h2 id="review-how-title">Who can write a review?</h2><button type="button" class="review-x" data-close aria-label="Close">×</button></div>
        <p>Only customers can review {{ $product->title }}, so every rating means something. @auth Sign in with the account that holds your licence. @else Sign in with the account you bought it with, and the review button will appear here. @endauth</p>
        <p>Bought it directly from us before? Use the personal review link we send you, or ask us for one.</p>
        @guest<a href="{{ route('login') }}" class="btn btn-dark">Sign in</a>@endguest
    </dialog>
@endif

<dialog class="review-dialog review-dialog-sm" id="review-report" aria-labelledby="review-report-title">
    <div class="review-dialog-head"><h2 id="review-report-title">Report this review</h2><button type="button" class="review-x" data-close aria-label="Close">×</button></div>
    <form data-report-form style="display:grid;gap:14px">
        <div class="field"><label for="rr-reason">What is wrong with it?</label><select id="rr-reason" name="reason" required>@foreach (\App\Models\ReviewReport::REASONS as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></div>
        <div class="field"><label for="rr-details">Details <span class="opt">optional</span></label><textarea id="rr-details" name="details" rows="3" maxlength="500"></textarea></div>
        <div role="status" data-report-note class="field-hint"></div>
        <button class="btn btn-dark" style="justify-self:start">Send report</button>
    </form>
</dialog>
@include('partials.reviews-script')
