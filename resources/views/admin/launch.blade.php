@extends('layouts.dashboard')
@section('title', 'Launch checklist')
@section('content')
<x-page-head eyebrow="Marketplace" title="Launch checklist" subtitle="Each line ticks itself when it is done." />
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,380px),1fr));gap:20px;align-items:start">
    @foreach ([['Your site', $site, false], ['One script', $productList, true]] as [$heading, $groups, $pick])
        @php $all = collect($groups)->flatten(1); @endphp
        <div class="card card-pad">
            <div style="display:flex;justify-content:space-between;gap:10px;align-items:center;flex-wrap:wrap"><strong style="font-size:16px">{{ $heading }}</strong><span style="font-size:13px;color:var(--muted)">{{ $all->where('done', true)->count() }} of {{ $all->count() }} done</span></div>
            @if ($pick && $product)
                <form method="GET" style="margin-top:12px"><select name="product" aria-label="Script" onchange="this.form.submit()" style="width:100%;height:42px;border:1px solid var(--border);border-radius:11px;padding:0 11px">@foreach ($products as $option)<option value="{{ $option->id }}" @selected($product->is($option))>{{ $option->title }}</option>@endforeach</select></form>
            @endif
            @foreach ($groups as $group => $items)
                <div style="font-size:13px;font-weight:700;margin:18px 0 4px">{{ $group }}</div>
                @foreach ($items as $item)
                    <a href="{{ $item['url'] }}" style="display:flex;gap:11px;padding:9px 0;border-bottom:1px solid var(--border-soft);font-size:14px;line-height:1.45;color:{{ $item['done'] ? 'var(--muted)' : 'inherit' }}"><span aria-hidden="true" style="flex:none;width:16px">{{ $item['done'] ? '✓' : '○' }}</span><span>{{ $item['label'] }}<span class="sr-only" style="position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%)">{{ $item['done'] ? ', done' : ', to do' }}</span></span></a>
                @endforeach
            @endforeach
        </div>
    @endforeach
</div>
@endsection
