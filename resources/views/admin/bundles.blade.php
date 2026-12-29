@extends('layouts.dashboard')
@section('title', 'Bundles')
@section('content')
@php $picked = array_map('intval', old('products', $editing?->products->modelKeys() ?? [])); @endphp
<x-page-head eyebrow="Marketplace" title="Bundles" subtitle="Sell several scripts together for less than their separate prices." />
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,340px),1fr));gap:20px;align-items:start">
    <form method="POST" action="{{ $editing ? route('admin.bundles.update', $editing) : route('admin.bundles.store') }}" class="card card-pad" style="display:grid;gap:14px">
        @csrf
        @if ($editing) @method('PUT') @endif
        <div style="font-weight:750;font-size:15px">{{ $editing ? 'Edit '.$editing->title : 'New bundle' }}</div>
        <div class="field"><label for="bn-title">Name</label><input id="bn-title" name="title" maxlength="120" required value="{{ old('title', $editing?->title) }}"></div>
        <div class="field"><label for="bn-desc">Who it is for</label><textarea id="bn-desc" name="description" rows="3">{{ old('description', $editing?->description) }}</textarea></div>
        <fieldset style="border:1px solid var(--border);border-radius:12px;padding:12px 14px;display:grid;gap:9px">
            <legend style="font-size:12px;font-weight:650;padding:0 4px">Scripts</legend>
            @foreach ($products as $product)
                <label style="display:flex;gap:9px;align-items:center;font-size:13.5px"><input type="checkbox" name="products[]" value="{{ $product->id }}" @checked(in_array($product->id, $picked, true))> <span style="flex:1">{{ $product->title }}</span><span style="color:var(--muted)">{{ $product->priceFormatted() }}</span></label>
            @endforeach
        </fieldset>
        <div class="field"><label for="bn-price">Bundle price ($)</label><input id="bn-price" type="number" name="price" min="1" step="0.01" required value="{{ old('price', $editing ? $editing->price_cents / 100 : '') }}"></div>
        <label style="display:flex;gap:9px;align-items:center;font-size:13.5px"><input type="checkbox" name="is_live" value="1" @checked($errors->any() ? old('is_live') : $editing?->is_live)> Show it in the store</label>
        <div style="display:flex;gap:8px"><button type="submit" class="btn btn-dark">Save bundle</button>@if ($editing)<a href="{{ route('admin.bundles.index') }}" class="btn btn-ghost">Cancel</a>@endif</div>
    </form>
    <div style="display:grid;gap:12px">
        @forelse ($bundles as $bundle)
            <div class="card card-pad" style="display:grid;gap:8px">
                <div style="display:flex;justify-content:space-between;gap:10px;align-items:center;flex-wrap:wrap">
                    <strong style="font-size:15px">{{ $bundle->title }}</strong>
                    @if ($bundle->isAvailable()) <x-pill tone="ok">Live</x-pill> @elseif (! $bundle->is_live) <x-pill>Draft</x-pill> @else <x-pill tone="wait">Hidden</x-pill> @endif
                </div>
                <div style="font-size:13px;color:var(--muted);line-height:1.6">{{ $bundle->products->pluck('title')->join(', ', ' and ') }}</div>
                <div style="font-size:13px"><strong>{{ \App\Models\Product::money($bundle->price_cents) }}</strong> instead of {{ \App\Models\Product::money($bundle->separateCents()) }}</div>
                @if ($bundle->is_live && ! $bundle->isAvailable())
                    <div style="font-size:12.5px;color:var(--muted)">Hidden from buyers because a script is unavailable, or the scripts now cost no more separately.</div>
                @endif
                <div style="display:flex;gap:8px"><a href="{{ route('admin.bundles.edit', $bundle) }}" class="btn btn-outline btn-sm">Edit</a>@if ($bundle->isAvailable())<a href="{{ route('bundles.show', $bundle) }}" class="btn btn-ghost btn-sm">View</a>@endif</div>
            </div>
        @empty
            <div class="card card-pad" style="color:var(--muted);font-size:13.5px">No bundles yet.</div>
        @endforelse
    </div>
</div>
@endsection
