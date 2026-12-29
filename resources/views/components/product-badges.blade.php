@props(['product', 'limit' => null])
@php $earned = \App\Services\Reviews\MarketplaceStats::badges($product, $limit); @endphp
@if ($earned)
    <span {{ $attributes->merge(['class' => 'badges']) }}>@foreach ($earned as $badge)<span class="badge-chip badge-{{ $badge['tone'] }}">{{ $badge['label'] }}</span>@endforeach</span>
@endif
