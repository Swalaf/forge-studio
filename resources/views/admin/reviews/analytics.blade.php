@extends('layouts.dashboard')
@section('title', 'Review analytics')
@section('content')
@php $most = max(1, $months->max('count')); $total = max(1, $sources->sum()); @endphp
<x-page-head eyebrow="Reviews & Ratings" title="Review analytics" subtitle="How each script does, and how many customers answer when you ask." />
<x-stat-grid :stats="[
    ['k' => 'Customers asked by email', 'v' => number_format($asked)],
    ['k' => 'Of those, reviewed', 'v' => number_format($answered), 'delta' => $asked ? round($answered / $asked * 100).'% of those asked' : null, 'tone' => 'ok'],
    ['k' => 'Published reviews', 'v' => number_format($sources->sum())],
]" />
<div class="card table-scroll"><table class="plain-table">
    <thead><tr><th>Script</th><th>Score</th><th>Ratings</th><th>1 and 2 stars</th><th>Verified</th><th>Testimonials</th><th>Waiting</th><th>Replied to</th><th>Lowest category</th></tr></thead>
    <tbody>@foreach ($rows as ['product' => $product, 'summary' => $summary])
        @php $lowest = collect($summary['categories'])->sortBy('average')->first(); @endphp
        <tr><td style="min-width:150px"><a href="{{ route('admin.reviews.index', ['product' => $product->id]) }}" style="font-weight:650">{{ $product->title }}</a></td>
            <td style="white-space:nowrap">@if ($summary['ratings'])<strong>{{ number_format($summary['average'], 1) }}</strong> <x-stars :rating="$summary['average']" size="13" style="vertical-align:-2px" />@else<span class="field-hint">None yet</span>@endif</td>
            <td>{{ $summary['ratings'] }}</td><td>{{ $summary['stars'][1]['count'] + $summary['stars'][2]['count'] }}</td><td>{{ $summary['verified'] }}</td><td>{{ $summary['testimonials'] }}</td>
            <td>{{ $pending[$product->id] ?? 0 }}</td><td>{{ $summary['reviews'] ? round(($replied[$product->id] ?? 0) / $summary['reviews'] * 100).'%' : '–' }}</td><td>{{ $lowest ? $lowest['label'].' '.number_format($lowest['average'], 1) : '–' }}</td></tr>
    @endforeach</tbody>
</table></div>
<div class="admin-halves" style="margin-top:18px">
    <div class="card card-pad"><strong>Written on this site, by month</strong><div class="reviews-cats" style="margin-top:14px">@foreach ($months as $month)<div><span>{{ $month['label'] }}</span><span class="reviews-track"><i style="width:{{ $month['count'] / $most * 100 }}%"></i></span><strong>{{ $month['count'] }}</strong></div>@endforeach</div></div>
    <div class="card card-pad"><strong>Where published reviews came from</strong><div class="reviews-cats" style="margin-top:14px">@forelse ($sources as $source => $count)<div><span>{{ in_array($source, ['csv', 'manual'], true) ? \App\Models\ReviewImport::SOURCES[$source] : \App\Models\Review::SOURCES[$source] ?? $source }}</span><span class="reviews-track"><i style="width:{{ $count / $total * 100 }}%"></i></span><strong>{{ $count }}</strong></div>@empty<p class="field-hint">Nothing published yet.</p>@endforelse</div></div>
</div>
@endsection
