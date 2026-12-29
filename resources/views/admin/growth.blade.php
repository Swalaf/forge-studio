@extends('layouts.dashboard')
@section('title', 'Growth & traffic')
@push('styles')
<style>
    .gr-cols { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 380px), 1fr)); gap: 16px; align-items: start; margin-bottom: 16px; }
    .gr-title { font-size: 15.5px; font-weight: 720; margin-bottom: 14px; }
    .gr-scroll { overflow-x: auto; }
    .gr-table { width: 100%; border-collapse: collapse; font-size: 13px; }
    .gr-table th { text-align: right; font-weight: 600; color: var(--muted); padding: 8px 10px; border-bottom: 1px solid var(--border); white-space: nowrap; }
    .gr-table td { text-align: right; padding: 10px; border-bottom: 1px solid var(--border-soft); font-variant-numeric: tabular-nums; }
    .gr-table th:first-child, .gr-table td:first-child { text-align: left; padding-left: 0; overflow-wrap: anywhere; min-width: 130px; }
    .gr-table tr:last-child td { border-bottom: 0; }
</style>
@endpush
@section('content')
<x-page-head eyebrow="Marketplace" title="Growth & traffic" subtitle="Where buyers come from, how far they get, and the traffic your revenue target needs. Your own admin visits are not counted.">
    <x-slot:actions>
        @foreach ($periods as $period)
            <a href="{{ route('admin.growth.index', ['days' => $period]) }}" class="btn btn-sm {{ $period === $days ? 'btn-dark' : 'btn-outline' }}" @if ($period === $days) aria-current="page" @endif>{{ $period }} days</a>
        @endforeach
    </x-slot:actions>
</x-page-head>
<x-stat-grid :stats="$stats" />

<div class="gr-cols">
    <div class="card card-pad">
        <div class="gr-title">From visit to sale</div>
        <div style="display:grid;gap:14px">
            @foreach ($funnel as $step)
                <div>
                    <div style="display:flex;justify-content:space-between;gap:10px;font-size:13px">
                        <span style="font-weight:650">{{ $step['label'] }}</span>
                        <span style="color:var(--muted)">{{ number_format($step['count']) }} · {{ $step['pct'] }}%</span>
                    </div>
                    <div style="height:8px;border-radius:99px;background:var(--border-soft);margin-top:6px;overflow:hidden"><div style="width:{{ $step['pct'] }}%;height:100%;background:#0B0F19"></div></div>
                </div>
            @endforeach
        </div>
    </div>

    <div class="card card-pad">
        <div class="gr-title">What $5k to $10k a month takes</div>
        <form method="GET" action="{{ route('admin.growth.index') }}" class="field-row" style="align-items:end;margin-bottom:12px">
            <input type="hidden" name="days" value="{{ $days }}">
            <div class="field"><label for="gr-value">Average order ($)</label><input id="gr-value" type="number" name="order_value" min="1" step="0.01" value="{{ $orderValue }}"></div>
            <div class="field"><label for="gr-rate">Visits that buy (%)</label><input id="gr-rate" type="number" name="conversion" min="0.01" max="100" step="0.01" value="{{ $conversion }}"></div>
            <button type="submit" class="btn btn-dark">Work it out</button>
        </form>
        <div class="gr-scroll">
            <table class="gr-table">
                <thead><tr><th>Monthly revenue</th><th>Orders</th><th>Visits</th></tr></thead>
                <tbody>
                    @foreach ($targets as $target)
                        <tr><td>${{ number_format($target['revenue']) }}</td><td>{{ number_format($target['orders']) }}</td><td>{{ number_format($target['visits']) }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <p class="field-hint" style="margin:10px 0 0">You are at about {{ number_format($monthlyVisits) }} visits a month. @unless ($hasReliableRate) Until there are enough visits to measure your own rate, the starting figure is a 1% assumption. @endunless Revenue is before gateway fees, author shares and affiliate commissions.</p>
    </div>
</div>

@foreach ([['Traffic sources', $sources, 'No visits yet in this period.'], ['Campaigns and links', $campaigns, 'No campaign links yet. Add ?utm_source=youtube&utm_medium=video&utm_campaign=VIDEO-NAME to the links in your video descriptions and each video shows up here.']] as [$heading, $rows, $empty])
    <div class="card card-pad" style="margin-bottom:16px">
        <div class="gr-title">{{ $heading }}</div>
        @if ($rows->isEmpty())
            <p style="color:var(--muted);font-size:13px;overflow-wrap:anywhere">{{ $empty }}</p>
        @else
            <div class="gr-scroll">
                <table class="gr-table">
                    <thead><tr><th>Source</th><th>Visits</th><th>Leads</th><th>Orders</th><th>Revenue</th></tr></thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr><td style="font-weight:650">{{ $row['label'] }}</td><td>{{ number_format($row['visits']) }}</td><td>{{ number_format($row['leads']) }}</td><td>{{ number_format($row['orders']) }}</td><td>${{ number_format($row['revenue_cents'] / 100, 2) }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
@endforeach

<div class="card card-pad">
    <div class="gr-title">Top landing pages</div>
    @forelse ($landingPages as $page)
        <div style="display:flex;justify-content:space-between;gap:14px;font-size:13px;padding:8px 0;border-bottom:1px solid var(--border-soft)">
            <span style="overflow-wrap:anywhere">{{ $page->landing_path }}</span><span style="color:var(--muted)">{{ number_format($page->total) }}</span>
        </div>
    @empty
        <p style="color:var(--muted);font-size:13px">No visits yet in this period.</p>
    @endforelse
</div>
@endsection
