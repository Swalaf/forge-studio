@extends('layouts.dashboard')
@section('title', 'Command centre')
@section('content')
@php $money = fn (int $cents) => \App\Models\Product::money($cents); @endphp
<x-page-head eyebrow="Marketplace" title="Command centre" subtitle="How close you are to your goal, and what needs you today." />
<div class="card card-pad" style="margin-bottom:18px">
    <div style="display:flex;justify-content:space-between;gap:14px;flex-wrap:wrap;align-items:baseline">
        <div><span style="font-size:32px;font-weight:800;letter-spacing:-0.03em">{{ $money($goal['earned_cents']) }}</span> <span style="color:var(--muted);font-size:14.5px">of ${{ number_format($goal['goal']) }} in {{ now()->format('F') }}</span></div>
        <strong style="font-size:15px">{{ $goal['pct'] }}%</strong>
    </div>
    <div role="progressbar" aria-label="Progress to your monthly goal" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $goal['pct'] }}" style="height:10px;border-radius:99px;background:var(--border-soft);margin:14px 0 12px;overflow:hidden"><div style="width:{{ $goal['pct'] }}%;height:100%;background:#0B0F19"></div></div>
    <p style="font-size:13.5px;color:var(--muted);line-height:1.6">{{ $goal['orders'] }} paid {{ Str::plural('order', $goal['orders']) }} this month. Last month: {{ $money($goal['last_month_cents']) }}.@if ($goal['forecast_cents'] !== null) If sales continue like this, the month ends at about {{ $money($goal['forecast_cents']) }}.@endif <a href="{{ route('admin.growth.index') }}">See what the goal takes</a></p>
</div>
<x-stat-grid :stats="array_map(fn ($row) => ['k' => $row['label'].' (7 days)', 'v' => $row['money'] ? $money($row['now']) : number_format($row['now']), 'delta' => 'Week before: '.($row['money'] ? $money($row['before']) : number_format($row['before']))], $week)" />
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,360px),1fr));gap:18px;align-items:start;margin-top:18px">
    <div class="card">
        <div style="padding:16px 20px;border-bottom:1px solid var(--border-soft);font-size:15.5px;font-weight:720">Problems</div>
        @forelse ($alerts as $alert)
            <div style="padding:14px 20px;border-bottom:1px solid var(--border-soft);display:grid;gap:7px;justify-items:start">
                <x-pill :tone="$alert['urgent'] ? 'bad' : 'wait'">{{ $alert['urgent'] ? 'Urgent' : 'Check' }}</x-pill>
                <div style="font-size:14px;line-height:1.55">{{ $alert['text'] }}</div>
                @if ($alert['url'])<a href="{{ $alert['url'] }}" style="font-size:13px">Open</a>@endif
            </div>
        @empty
            <p style="padding:16px 20px;color:var(--muted);font-size:13.5px">No problems found.</p>
        @endforelse
    </div>
    <div class="card">
        <div style="padding:16px 20px;border-bottom:1px solid var(--border-soft);font-size:15.5px;font-weight:720">Waiting for you</div>
        @forelse ($waiting as $item)
            <a href="{{ $item['url'] }}" style="padding:14px 20px;border-bottom:1px solid var(--border-soft);display:flex;justify-content:space-between;gap:12px;color:inherit;font-size:14px"><span>{{ $item['label'] }}</span><strong>{{ $item['count'] }}</strong></a>
        @empty
            <p style="padding:16px 20px;color:var(--muted);font-size:13.5px">Nothing is waiting.</p>
        @endforelse
    </div>
    <div class="card card-pad" style="display:grid;gap:14px">
        <form method="POST" action="{{ route('admin.command.update') }}" style="display:grid;gap:14px">
            @csrf @method('PUT')
            <div style="font-size:15.5px;font-weight:720">Goal and reports</div>
            <div class="field"><label for="cc-goal">Monthly goal ($)</label><input id="cc-goal" type="number" name="goal" min="1" max="10000000" required value="{{ old('goal', $goal['goal']) }}"></div>
            <label style="display:flex;gap:9px;align-items:flex-start;font-size:13.5px;line-height:1.5"><input type="checkbox" name="reports" value="1" @checked($recipient) style="margin-top:3px"> <span>Email me a report every Monday, and urgent problems when they start</span></label>
            <div class="field-hint">{{ $recipient ? 'Sent to '.$recipient->email.'.' : 'Sent to '.auth()->user()->email.', and nobody else.' }}</div>
            <button class="btn btn-dark" style="justify-self:start">Save</button>
        </form>
        <form method="POST" action="{{ route('admin.command.report') }}">@csrf<button class="btn btn-outline btn-sm">Send me this week's report now</button></form>
    </div>
</div>
@endsection
