@extends('layouts.dashboard')
@section('title', $lead->name ?? $lead->email)
@section('content')
<x-page-head eyebrow="Leads" :title="$lead->name ?? $lead->email" :subtitle="$lead->email.' · score '.$lead->score.' · '.$lead->emailStatus()">
    <x-slot:actions><a href="mailto:{{ $lead->email }}" class="btn btn-dark btn-sm">Email</a><a href="{{ route('admin.leads.index') }}" class="btn btn-outline btn-sm">All leads</a></x-slot:actions>
</x-page-head>
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,320px),1fr));gap:16px;align-items:start">
    <form method="POST" action="{{ route('admin.leads.update', $lead) }}" class="card card-pad" style="display:grid;gap:14px">
        @csrf @method('PUT')
        <div class="field"><label for="ld-status">Status</label><select id="ld-status" name="status">@foreach (\App\Models\Lead::STATUSES as $status)<option value="{{ $status }}" @selected(old('status', $lead->status) === $status)>{{ ucfirst($status) }}</option>@endforeach</select></div>
        <div class="field"><label for="ld-tags">Tags, separated by commas</label><input id="ld-tags" name="tags" value="{{ old('tags', implode(', ', $lead->tags ?? [])) }}"></div>
        <div class="field"><label for="ld-notes">Notes</label><textarea id="ld-notes" name="notes" rows="5">{{ old('notes', $lead->notes) }}</textarea></div>
        <button class="btn btn-dark" style="justify-self:start">Save</button>
    </form>
    <div class="card card-pad" style="display:grid;gap:12px;font-size:13.5px">
        <div style="font-weight:720;font-size:15px">History</div>
        <div>Added {{ $lead->created_at->format('d M Y') }} from {{ match ($lead->origin) { 'offer' => 'the email offer', 'signup' => 'creating an account', 'enquiry' => 'an enquiry', 'checkout' => 'a checkout', default => 'unsubscribing' } }}</div>
        <div>Came from {{ $lead->traffic_source ? collect([$lead->traffic_source, $lead->traffic_medium, $lead->traffic_campaign, $lead->traffic_content])->filter()->implode(' / ') : 'an untracked source' }}</div>
        @foreach ($orders as $order)
            <a href="{{ route('admin.orders.show', $order) }}">{{ $order->created_at->format('d M Y') }}: order {{ $order->order_number }}, {{ $order->totalFormatted() }}, {{ $order->status }}</a>
        @endforeach
        @foreach ($enquiries as $enquiry)
            <div>{{ $enquiry->created_at->format('d M Y') }}: {{ Str::limit($enquiry->message, 160) }}</div>
        @endforeach
        @foreach ($sends as $send)
            <div style="color:var(--muted)">{{ $send->created_at->format('d M Y') }}: emailed “{{ $send->subject }}”</div>
        @endforeach
    </div>
</div>
@endsection
