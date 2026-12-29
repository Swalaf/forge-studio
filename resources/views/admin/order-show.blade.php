@extends('layouts.dashboard')
@section('title', $order->order_number)
@section('content')
<x-page-head eyebrow="Commerce" :title="$order->order_number" :subtitle="$order->customer->name.' · '.$order->created_at->format('d M Y')">
    <x-slot:actions>
        <form method="POST" action="{{ route('admin.orders.test', $order) }}">@csrf<button class="btn btn-outline">{{ $order->is_test ? 'Not a test order' : 'Mark as test' }}</button></form>
        @if ($order->status === 'paid')
            <form method="POST" action="{{ route('admin.orders.refund', $order) }}"><input type="hidden" name="_token" value="{{ csrf_token() }}"><button class="btn btn-outline">Refund</button></form>
        @endif
    </x-slot:actions>
</x-page-head>
@if ($order->is_test)
<div class="card card-pad" style="margin-bottom:16px;font-size:14px"><strong>Test order.</strong> It does not count as revenue or a sale. Its licence and download keep working.</div>
@endif

<div class="card" style="overflow:hidden">
    @foreach ($order->items as $item)
        <div style="padding:14px 20px;border-bottom:1px solid var(--border-soft);display:flex;justify-content:space-between">
            <span>{{ $item->description }}</span>
            <span class="mono">${{ number_format($item->totalCents() / 100, 2) }}</span>
        </div>
    @endforeach
    <div style="padding:14px 20px;display:flex;justify-content:space-between;font-weight:700">
        <span>Total @if ($order->discountNote())<small style="display:block;font-weight:500;color:var(--muted);margin-top:2px">{{ $order->discountNote() }}</small>@endif</span><span>{{ $order->totalFormatted() }}</span>
    </div>
    @if ($order->traffic_source)
        <div style="padding:14px 20px;border-top:1px solid var(--border-soft);display:flex;justify-content:space-between;gap:14px;font-size:13px">
            <span style="color:var(--muted)">Came from</span>
            <span>{{ $order->traffic_source }} / {{ $order->traffic_medium }}{{ $order->traffic_campaign ? ' · '.$order->traffic_campaign : '' }}{{ $order->traffic_content ? ' · '.$order->traffic_content : '' }}</span>
        </div>
    @endif
</div>
@endsection
