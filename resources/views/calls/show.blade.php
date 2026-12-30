@extends('layouts.app')
@section('title', $booking->status === 'cancelled' ? 'Call cancelled' : 'Your call')
@section('robots', 'noindex, nofollow')
@section('content')
@php
    $active = $booking->canBeCancelled();
    $hello = 'Hello, this is '.$booking->name.'. I booked a call for '.$booking->timeFor($booking->timezone).($booking->product ? ' about '.$booking->product->title : '').'.';
@endphp
<div class="container" style="max-width:640px;padding-top:clamp(28px,5vw,56px);padding-bottom:60px">
    <h1 style="font-size:clamp(26px,4vw,36px);letter-spacing:-0.035em;font-weight:800;line-height:1.15">{{ $active ? 'Your call is booked' : ($booking->status === 'cancelled' ? 'This call is cancelled' : 'This call has passed') }}</h1>
    @if ($active)
        <div class="card card-pad" style="margin-top:22px;display:grid;gap:20px">
            <dl class="call-facts">
                <div><dt>When</dt><dd>{{ $booking->timeFor($booking->timezone) }}</dd></div>
                <div><dt>How</dt><dd>{{ $booking->howItHappens() }}</dd></div>
                <div><dt>Length</dt><dd>{{ $booking->minutes }} minutes, free</dd></div>
            </dl>
            <div style="display:flex;flex-wrap:wrap;gap:9px">
                @if ($whatsapp = \App\Support\Contact::whatsappUrl($hello))<a href="{{ $whatsapp }}" target="_blank" rel="noopener noreferrer" class="btn btn-whatsapp" style="height:44px">Say hello on WhatsApp</a>@endif
                <a href="{{ $booking->googleCalendarUrl() }}" target="_blank" rel="noopener noreferrer" class="btn btn-outline" style="height:44px">Add to Google Calendar</a>
                <a href="{{ $booking->link('calls.calendar') }}" class="btn btn-outline" style="height:44px">Apple or Outlook</a>
            </div>
        </div>
        <form method="POST" action="{{ $booking->link('calls.cancel') }}" style="margin-top:16px">
            @csrf
            <span style="font-size:13.5px;color:var(--muted)">Can't make it?</span> <button type="submit" style="background:none;border:0;padding:8px 2px;color:var(--bad-text);font-size:13.5px;text-decoration:underline;cursor:pointer">Cancel this call</button>
        </form>
        <div style="margin-top:22px;font-size:14.5px;line-height:1.6;color:var(--muted)">While you wait, you can <a href="{{ route('demos') }}" style="font-weight:650">try the live demos</a>.</div>
    @else
        <p style="margin:14px 0 22px;font-size:15.5px;line-height:1.6;color:var(--muted)">You can book another time whenever it suits you.</p>
        <a href="{{ route('calls.create') }}" class="btn btn-dark">Book another call</a>
    @endif
</div>
@endsection
