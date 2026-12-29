@extends('layouts.dashboard')
@section('title', $campaign->name)
@section('content')
<x-page-head eyebrow="Review requests" :title="$campaign->name" :subtitle="$campaign->started_at ? 'Started '.$campaign->started_at->format('d M Y, H:i').'.' : 'Nothing has been sent. Check the people and the emails, then start.'">
    <x-slot:actions><a href="{{ route('admin.review-requests.index') }}" class="btn btn-outline btn-sm">Review requests</a></x-slot:actions>
</x-page-head>
@if (! $campaign->started_at && $blocker && $withEmail)<div class="admin-note">{{ $blocker }}</div>@endif
<div class="admin-two">
    <div class="card" style="overflow:hidden;min-width:0"><div style="padding:15px 18px;font-weight:700">{{ $total }} {{ Str::plural('customer', $total) }}{{ $total - $withEmail ? ', '.($total - $withEmail).' on WhatsApp only' : '' }}</div>@include('admin.reviews.request-rows')</div>
    <div style="display:grid;gap:14px;align-content:start;min-width:0">
        @unless ($campaign->started_at)
            <div class="card card-pad" style="display:grid;gap:10px">
                <form method="POST" action="{{ route('admin.review-requests.campaigns.start', $campaign) }}">@csrf<button class="btn btn-dark btn-block" @disabled(! $total || ($blocker && $withEmail))>Start{{ $withEmail ? ' and email '.$withEmail.' '.Str::plural('customer', $withEmail) : '' }}</button></form>
                <form method="POST" action="{{ route('admin.review-requests.campaigns.destroy', $campaign) }}">@csrf @method('DELETE')<button class="btn btn-ghost btn-block">Delete this list</button></form>
            </div>
        @endunless
        @if ($withEmail)
            @foreach ($emails as $index => $email)
                <div class="card card-pad"><div class="eyebrow">{{ $index === 0 ? 'Right after starting' : ($days[$index] - $days[0]).' days later, if there is no review' }}</div><strong style="display:block;margin-top:9px">{{ $email['subject'] }}</strong><p class="review-body" style="font-size:13.5px">{{ $email['body'] }}</p></div>
            @endforeach
        @endif
    </div>
</div>
<div style="margin-top:14px">{!! $requests->links() !!}</div>
@endsection
