@extends('layouts.dashboard')
@section('title', 'Calls')
@section('content')
@php $ownTime = fn ($booking) => $booking->starts_at->copy()->setTimezone($schedule['timezone'])->format('D j M Y, H:i'); @endphp
<x-page-head eyebrow="Marketplace" title="Calls" subtitle="Calls that visitors booked on your site. Times below are in {{ str_replace('_', ' ', $schedule['timezone']) }}. Each visitor sees their own time zone.">
    <x-slot:actions><a href="{{ route('calls.create') }}" class="btn btn-outline btn-sm">Open the booking page</a></x-slot:actions>
</x-page-head>
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,340px),1fr));gap:20px;align-items:start">
    <div style="display:grid;gap:12px;min-width:0">
        @forelse ($upcoming as $booking)
            <div class="card card-pad" style="display:grid;gap:9px">
                <strong style="font-size:15.5px">{{ $ownTime($booking) }}</strong>
                <div style="font-size:14px;line-height:1.6;overflow-wrap:anywhere"><strong>{{ $booking->name }}</strong>, {{ $booking->email }}<br>
                    {{ \App\Models\Booking::TOPICS[$booking->topic] }}{{ $booking->product ? ' ('.$booking->product->title.')' : '' }}<br>
                    <span style="color:var(--muted)">Their time zone: {{ str_replace('_', ' ', $booking->timezone) }}</span></div>
                @if ($booking->message)<p style="font-size:13.5px;line-height:1.6;color:var(--muted);white-space:pre-line;overflow-wrap:anywhere">{{ $booking->message }}</p>@endif
                <div style="display:flex;gap:8px;flex-wrap:wrap">
                    @if ($booking->phone)<a href="https://wa.me/{{ $booking->phone }}" target="_blank" rel="noopener noreferrer" class="btn btn-dark btn-sm">WhatsApp +{{ $booking->phone }}</a>@endif
                    @if ($booking->meeting_url)<a href="{{ $booking->meeting_url }}" target="_blank" rel="noopener noreferrer" class="btn btn-outline btn-sm">Join the call</a>@endif
                    <form method="POST" action="{{ route('admin.calls.update', $booking) }}">@csrf @method('PUT')<button name="status" value="cancelled" class="btn btn-danger btn-sm">Cancel</button></form>
                </div>
            </div>
        @empty
            <div class="card card-pad" style="color:var(--muted);font-size:14px">No calls are booked yet.</div>
        @endforelse
        @if ($past->isNotEmpty())
            <div class="card" style="overflow:hidden">
                <div style="padding:15px 18px;font-weight:700;font-size:14.5px">Earlier and cancelled</div>
                @foreach ($past as $booking)
                    <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;padding:12px 18px;border-top:1px solid var(--border-soft);font-size:13.5px">
                        <span style="flex:1 1 200px;min-width:0;overflow-wrap:anywhere"><strong>{{ $booking->name }}</strong>, {{ $booking->email }}<br><span style="color:var(--muted)">{{ $ownTime($booking) }}</span></span>
                        @if ($booking->status === 'booked')
                            <form method="POST" action="{{ route('admin.calls.update', $booking) }}" style="display:flex;gap:7px">@csrf @method('PUT')<button name="status" value="done" class="btn btn-outline btn-sm">We talked</button><button name="status" value="missed" class="btn btn-ghost btn-sm">Missed</button></form>
                        @else
                            <x-pill :tone="match ($booking->status) { 'done' => 'ok', 'missed' => 'wait', default => 'info' }">{{ $booking->status }}</x-pill>
                        @endif
                    </div>
                @endforeach
            </div>
            {!! $past->links() !!}
        @endif
    </div>

    <form method="POST" action="{{ route('admin.calls.settings') }}" class="card card-pad" style="display:grid;gap:15px">
        @csrf @method('PUT')
        <div style="font-weight:750;font-size:15px">When you take calls</div>
        <label class="admin-check"><input type="checkbox" name="enabled" value="1" @checked($errors->any() ? old('enabled') : $schedule['enabled'])> Visitors can book calls</label>
        <div class="field"><label for="cs-tz">Your time zone</label><select id="cs-tz" name="timezone">@foreach (timezone_identifiers_list() as $zone)<option value="{{ $zone }}" @selected(old('timezone', $schedule['timezone']) === $zone)>{{ str_replace('_', ' ', $zone) }}</option>@endforeach</select></div>
        <fieldset style="border:0;padding:0;margin:0"><legend style="font-size:12px;font-weight:650;color:#39404F;margin-bottom:8px">Days</legend>
            <div style="display:flex;flex-wrap:wrap;gap:8px 14px">@foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $i => $day)<label class="admin-check"><input type="checkbox" name="days[]" value="{{ $i + 1 }}" @checked(in_array($i + 1, old('days', $schedule['days'])))> {{ $day }}</label>@endforeach</div>
        </fieldset>
        <div class="field-row" style="grid-template-columns:1fr 1fr">
            <div class="field"><label for="cs-from">From</label><input id="cs-from" type="time" name="from" required value="{{ old('from', $schedule['from']) }}"></div>
            <div class="field"><label for="cs-until">Until</label><input id="cs-until" type="time" name="until" required value="{{ old('until', $schedule['until']) }}"></div>
        </div>
        <div class="field"><label for="cs-min">Length of a call</label><select id="cs-min" name="minutes">@foreach ([15, 30, 45, 60] as $minutes)<option value="{{ $minutes }}" @selected((int) old('minutes', $schedule['minutes']) === $minutes)>{{ $minutes }} minutes</option>@endforeach</select></div>
        <div class="field-row" style="grid-template-columns:1fr 1fr">
            <div class="field"><label for="cs-notice">Hours of notice</label><input id="cs-notice" type="number" name="notice_hours" min="0" max="168" required value="{{ old('notice_hours', $schedule['notice_hours']) }}"></div>
            <div class="field"><label for="cs-ahead">Days ahead</label><input id="cs-ahead" type="number" name="days_ahead" min="1" max="60" required value="{{ old('days_ahead', $schedule['days_ahead']) }}"></div>
        </div>
        <div class="field"><label for="cs-url">Meeting link (optional)</label><input id="cs-url" type="url" name="meeting_url" maxlength="255" placeholder="https://meet.google.com/…" value="{{ old('meeting_url', $schedule['meeting_url']) }}">
            <div class="field-hint">A Google Meet or Zoom link that you always use. Without one, visitors give their WhatsApp number and you call them there.</div></div>
        <button class="btn btn-dark" style="justify-self:start">Save</button>
    </form>
</div>
@endsection
