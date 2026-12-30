@extends('layouts.app')
@section('title', 'Book a free call')
@section('meta_description', 'Book a free call with the people who build our scripts. Pick a time in your own time zone, wherever you are.')
@section('canonical', route('calls.create'))
@section('content')
@php $needsPhone = blank($schedule['meeting_url']); @endphp
<div class="container call-wrap">
    <h1 style="font-size:clamp(28px,4vw,42px);letter-spacing:-0.04em;font-weight:800;line-height:1.12">Book a free call</h1>
    <p style="margin:12px 0 24px;font-size:16.5px;line-height:1.65;color:#4A5262;max-width:62ch">Talk to the people who build the scripts. Ask anything, see a demo or tell us what you want changed. It takes {{ $schedule['minutes'] }} minutes, and you do not have to buy anything.</p>

    @if ($errors->any())<div class="alert alert-error" role="alert">{{ $errors->first() }}</div>@endif

    @if (! $open || $slots === [])
        <div class="card card-pad">
            <p style="font-size:15px;line-height:1.6;margin-bottom:16px">There are no free times right now. Send us a message instead, and we will answer as soon as we can.</p>
            @if ($whatsapp = \App\Support\Contact::whatsappUrl('Hello, I would like to arrange a call.'))<a href="{{ $whatsapp }}" target="_blank" rel="noopener noreferrer" class="btn btn-whatsapp">Message us on WhatsApp</a>@else<a href="{{ route('hire-us') }}" class="btn btn-dark">Send us a message</a>@endif
        </div>
    @else
    <form method="POST" action="{{ route('calls.store') }}" class="card card-pad" style="display:grid;gap:20px" id="call-form">
        @csrf
        <input type="hidden" name="timezone" id="call-tz" value="{{ old('timezone') }}">
        <input type="text" name="website" tabindex="-1" autocomplete="off" aria-hidden="true" style="position:absolute;left:-9999px">
        <div class="field" id="call-plain">
            <label for="call-time">Day and time (UTC)</label>
            <select name="starts_at" id="call-time" required>
                <option value="">Pick a time</option>
                @foreach ($slots as $slot)<option value="{{ $slot->format('Y-m-d H:i') }}" @selected(old('starts_at') === $slot->format('Y-m-d H:i'))>{{ $slot->format('D j M, H:i') }}</option>@endforeach
            </select>
        </div>
        <div id="call-picker" class="call-picker" hidden>
            <div class="field"><label for="call-zone">Your time zone</label><select id="call-zone"></select></div>
            <div class="call-days" id="call-days" role="group" aria-label="Day"></div>
            <div class="call-times" id="call-times" role="group" aria-label="Time"></div>
            <p id="call-chosen" role="status" style="font-size:14px;font-weight:650;min-height:21px"></p>
        </div>
        <div class="field-row">
            <div class="field"><label for="call-name">Your name</label><input id="call-name" name="name" required maxlength="100" autocomplete="name" value="{{ old('name', auth()->user()?->name) }}"></div>
            <div class="field"><label for="call-email">Your email</label><input id="call-email" type="email" name="email" required maxlength="255" autocomplete="email" value="{{ old('email', auth()->user()?->email) }}"></div>
        </div>
        <div class="field">
            <label for="call-phone">WhatsApp number{{ $needsPhone ? '' : ' (optional)' }}</label>
            <input id="call-phone" type="tel" name="phone" @required($needsPhone) maxlength="30" autocomplete="tel" placeholder="+1 555 010 9999" value="{{ old('phone') }}">
            <div class="field-hint">Include your country code.{{ $needsPhone ? ' This is where we call you.' : '' }}</div>
        </div>
        <div class="field-row">
            <div class="field"><label for="call-topic">What is it about?</label>
                <select id="call-topic" name="topic">@foreach (\App\Models\Booking::TOPICS as $key => $label)<option value="{{ $key }}" @selected(old('topic', $topic) === $key)>{{ $label }}</option>@endforeach</select></div>
            <div class="field"><label for="call-product">Which script?</label>
                <select id="call-product" name="product_id"><option value="">None, or not sure yet</option>@foreach ($products as $product)<option value="{{ $product->id }}" @selected(old('product_id') ? (string) old('product_id') === (string) $product->id : $selected === $product->slug)>{{ $product->title }}</option>@endforeach</select></div>
        </div>
        <div class="field"><label for="call-message">Anything we should know? (optional)</label><textarea id="call-message" name="message" rows="3" maxlength="2000">{{ old('message') }}</textarea></div>
        <button type="submit" class="btn btn-dark" style="height:50px">Book my call</button>
    </form>
    @endif

    @if ($open && $slots !== [] && $whatsapp = \App\Support\Contact::whatsappUrl('Hello, I have a question.'))
        <p style="margin-top:18px;font-size:14.5px;line-height:1.6;color:var(--muted)">Don't want to wait? <a href="{{ $whatsapp }}" target="_blank" rel="noopener noreferrer" style="font-weight:650">Ask on WhatsApp now</a>.</p>
    @endif
</div>
<div style="height:60px"></div>
@endsection
@if ($open && $slots !== [])
@push('scripts')
<script>
(function () {
    // Without this script the plain list of UTC times still works.
    var select = document.getElementById('call-time'), zone = document.getElementById('call-zone'), field = document.getElementById('call-tz');
    var days = document.getElementById('call-days'), times = document.getElementById('call-times'), chosen = document.getElementById('call-chosen');
    var slots = [].slice.call(select.options).filter(function (o) { return o.value; }).map(function (o) { return { value: o.value, date: new Date(o.value.replace(' ', 'T') + ':00Z') }; });
    var tz = field.value, openDay = null;
    try {
        tz = tz || Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC';
        new Intl.DateTimeFormat('en', { timeZone: tz });
    } catch (e) { return; }
    var zones = Intl.supportedValuesOf ? Intl.supportedValuesOf('timeZone') : [];
    if (zones.indexOf('UTC') < 0) zones.unshift('UTC');
    if (zones.indexOf(tz) < 0) zones.unshift(tz);
    zones.forEach(function (name) { zone.add(new Option(name.replace(/_/g, ' '), name, false, name === tz)); });

    function show(date, options) { options.timeZone = tz; return new Intl.DateTimeFormat(undefined, options).format(date); }
    function dayOf(slot) { return show(slot.date, { weekday: 'short', day: 'numeric', month: 'short' }); }
    function button(text, name, pressed, onClick) {
        var b = document.createElement('button');
        b.type = 'button'; b.className = name; b.textContent = text; b.setAttribute('aria-pressed', pressed);
        b.addEventListener('click', onClick);
        return b;
    }
    function draw() {
        var picked = slots.filter(function (s) { return s.value === select.value; })[0];
        var labels = slots.map(dayOf).filter(function (d, i, all) { return all.indexOf(d) === i; });
        if (labels.indexOf(openDay) < 0) openDay = picked ? dayOf(picked) : labels[0];
        days.replaceChildren.apply(days, labels.map(function (label) {
            return button(label, 'call-day', label === openDay, function () { openDay = label; refocus(days, label); });
        }));
        times.replaceChildren.apply(times, slots.filter(function (s) { return dayOf(s) === openDay; }).map(function (s) {
            var label = show(s.date, { hour: 'numeric', minute: '2-digit' });
            return button(label, 'call-time', s.value === select.value, function () { select.value = s.value; refocus(times, label); });
        }));
        chosen.textContent = picked ? 'Your call: ' + show(picked.date, { weekday: 'long', day: 'numeric', month: 'long', hour: 'numeric', minute: '2-digit' }) : 'Pick a time.';
        field.value = tz;
    }
    // Redrawing replaces the buttons, so give the keyboard its place back.
    function refocus(group, label) {
        draw();
        [].forEach.call(group.children, function (b) { if (b.textContent === label) b.focus({ preventScroll: true }); });
    }
    zone.addEventListener('change', function () { tz = zone.value; openDay = null; draw(); });
    document.getElementById('call-form').addEventListener('submit', function (e) {
        if (!select.value) { e.preventDefault(); chosen.textContent = 'Please pick a time first.'; chosen.style.color = 'var(--bad-text)'; days.scrollIntoView({ block: 'center' }); }
    });
    select.required = false;
    document.getElementById('call-plain').hidden = true;
    document.getElementById('call-plain').style.display = 'none';
    document.getElementById('call-picker').hidden = false;
    draw();
})();
</script>
@endpush
@endif
