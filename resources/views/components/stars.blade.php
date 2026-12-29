@props(['rating', 'size' => 16])
@php $starPath = 'M10 1.6l2.6 5.3 5.8.8-4.2 4.1 1 5.8L10 14.9l-5.2 2.7 1-5.8L1.6 7.7l5.8-.8z'; @endphp
<span {{ $attributes->merge(['class' => 'stars', 'style' => '--star:'.(int) $size.'px']) }} role="img" aria-label="{{ rtrim(rtrim(number_format((float) $rating, 1), '0'), '.') }} out of 5 stars">
    <span class="stars-row stars-empty" aria-hidden="true">@for ($i = 0; $i < 5; $i++)<svg viewBox="0 0 20 20"><path d="{{ $starPath }}"/></svg>@endfor</span>
    <span class="stars-row stars-full" aria-hidden="true" style="width:{{ round(min(5, max(0, (float) $rating)) / 5 * 100, 1) }}%">@for ($i = 0; $i < 5; $i++)<svg viewBox="0 0 20 20"><path d="{{ $starPath }}"/></svg>@endfor</span>
</span>
