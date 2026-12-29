@props(['review'])
@if ($review->is_verified)
    <span class="review-verified" title="We checked that this person paid for this script on this site"><svg viewBox="0 0 20 20" width="14" height="14" aria-hidden="true"><path fill="currentColor" d="M10 1l2.2 1.7 2.8-.2 1 2.6 2.4 1.5-.8 2.7.8 2.7-2.4 1.5-1 2.6-2.8-.2L10 17.600l-2.200-1.700-2.800.200-1-2.600L1.600 12l.800-2.700L1.600 6.600 4 5.100l1-2.600 2.800.200z"/><path d="M6.600 9.400l2.300 2.300 4.500-4.600" fill="none" stroke="#fff" stroke-width="1.800" stroke-linecap="round" stroke-linejoin="round"/></svg>Verified purchase</span>
@else
    <span class="review-origin" title="This purchase was not checked by this site">{{ $review->sourceLabel() }}</span>
@endif
@if ($review->isTestimonial())<span class="review-origin">Testimonial</span>@endif
