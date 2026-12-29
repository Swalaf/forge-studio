@props(['review', 'size' => 44])
@if ($review->avatarUrl())
    <img src="{{ $review->avatarUrl() }}" alt="" width="{{ $size }}" height="{{ $size }}" loading="lazy" class="review-avatar" style="width:{{ $size }}px;height:{{ $size }}px">
@else
    <span class="review-avatar review-avatar-{{ $review->id % 5 }}" aria-hidden="true" style="width:{{ $size }}px;height:{{ $size }}px;font-size:{{ round($size * .36) }}px">{{ $review->authorInitials() }}</span>
@endif
