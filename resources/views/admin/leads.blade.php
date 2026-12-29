@extends('layouts.dashboard')
@section('title', 'Leads')
@section('content')
<x-page-head eyebrow="Marketplace" title="Leads" subtitle="Everyone who left an email, signed up, sent an enquiry or started a checkout. The highest scores are the closest to buying.">
    <x-slot:actions><a href="{{ route('admin.leads.export', request()->only('q', 'status', 'tag')) }}" class="btn btn-outline btn-sm">Export CSV</a></x-slot:actions>
</x-page-head>
<x-stat-grid :stats="[
    ['k' => 'All leads', 'v' => number_format($counts->sum())],
    ['k' => 'New', 'v' => number_format($counts['new'] ?? 0), 'tone' => 'wait'],
    ['k' => 'Customers', 'v' => number_format($counts['customer'] ?? 0), 'tone' => 'ok'],
    ['k' => 'Subscribed to email', 'v' => number_format($subscribed)],
]" />
<form method="GET" style="display:flex;gap:10px;flex-wrap:wrap;margin-bottom:14px" class="field">
    <input type="search" name="q" value="{{ request('q') }}" placeholder="Search name or email" aria-label="Search" style="flex:1 1 200px">
    <select name="status" aria-label="Status" style="flex:0 1 170px">
        <option value="">Every status</option>
        @foreach ([...\App\Models\Lead::STATUSES, 'subscribed'] as $status)<option value="{{ $status }}" @selected(request('status') === $status)>{{ ucfirst($status) }}</option>@endforeach
    </select>
    <input name="tag" value="{{ request('tag') }}" placeholder="Tag" aria-label="Tag" style="flex:0 1 130px">
    <button class="btn btn-dark" style="height:44px">Filter</button>
</form>
<div class="card" style="overflow:hidden">
    @forelse ($leads as $lead)
        <a href="{{ route('admin.leads.show', $lead) }}" style="display:flex;gap:14px;align-items:center;flex-wrap:wrap;padding:13px 18px;border-bottom:1px solid var(--border-soft);color:inherit">
            <strong style="width:34px;font-size:16px" title="Score">{{ $lead->score }}</strong>
            <span style="flex:2 1 200px;min-width:0"><span style="display:block;font-weight:650;font-size:13.5px;overflow-wrap:anywhere">{{ $lead->name ?? $lead->email }}</span><span style="font-size:12.5px;color:var(--muted);overflow-wrap:anywhere">{{ $lead->name ? $lead->email : '' }}</span></span>
            <span style="flex:1 1 130px;font-size:12.5px;color:var(--muted)">{{ $lead->traffic_source ? $lead->traffic_source.' / '.$lead->traffic_medium : 'Source not tracked' }}</span>
            <span style="flex:1 1 120px;font-size:12.5px;color:var(--muted)">{{ $lead->emailStatus() }}</span>
            <x-pill :tone="match ($lead->status) { 'customer' => 'ok', 'qualified' => 'accent', 'new' => 'wait', default => 'info' }">{{ $lead->status }}</x-pill>
        </a>
    @empty
        <p style="padding:30px 18px;text-align:center;color:var(--muted);font-size:13.5px">No leads match. To add your existing customers and enquiries, run <code class="mono">php artisan leads:import</code> on the server.</p>
    @endforelse
</div>
<div style="margin-top:14px">{!! $leads->links() !!}</div>
@endsection
