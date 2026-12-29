@if ($testimonials->isNotEmpty())
<section class="container home-section" aria-labelledby="testimonials-title">
    <div class="carousel" data-carousel>
        <div class="section-head">
            <div>
                <div class="eyebrow eyebrow-accent">Customer reviews</div>
                <h2 id="testimonials-title">What Our Customers Say</h2>
            </div>
            <div class="carousel-controls">
                <button type="button" class="carousel-btn" data-prev aria-label="Previous reviews">←</button>
                <button type="button" class="carousel-btn carousel-pause" data-pause>Pause</button>
                <button type="button" class="carousel-btn" data-next aria-label="Next reviews">→</button>
            </div>
        </div>
        <ul class="carousel-track" data-track tabindex="0" aria-label="Customer reviews">
            @foreach ($testimonials as $review)
                <li class="review-card carousel-card">
                    @if ($review->rating)<x-stars :rating="$review->rating" size="18" />@endif
                    @if ($review->title)<h3 class="review-title">{{ $review->title }}</h3>@endif
                    <p class="review-body">{{ Str::limit($review->body, 230) }}</p>
                    <div class="carousel-person">
                        <x-review-avatar :review="$review" size="40" />
                        <div style="min-width:0"><div class="review-name">{{ $review->authorName() }}</div><div class="review-name-sub"><x-review-origin :review="$review" /></div></div>
                    </div>
                    <a href="{{ route('market.show', $review->product) }}#reviews" class="carousel-product">{{ $review->product->title }} →</a>
                </li>
            @endforeach
        </ul>
    </div>
</section>
@include('partials.reviews-script')
@endif
