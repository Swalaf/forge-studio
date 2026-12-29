@extends('layouts.dashboard')
@section('title', 'Email marketing')
@section('content')
<x-page-head eyebrow="Marketplace" title="Email marketing" subtitle="The offer that collects emails, and the automatic emails that follow. Everything is off until you switch it on." />
<form method="POST" action="{{ route('admin.emails.offer') }}" class="card card-pad" style="display:grid;gap:14px;max-width:720px;margin-bottom:22px">
    @csrf @method('PUT')
    <div style="font-weight:750;font-size:15px">Email offer</div>
    <div class="field"><label for="lo-title">Headline</label><input id="lo-title" name="lead_offer_title" maxlength="80" value="{{ old('lead_offer_title', $offer['lead_offer_title'] ?? '') }}" placeholder="10% off your first script"></div>
    <div class="field"><label for="lo-text">Short text</label><textarea id="lo-text" name="lead_offer_text" rows="2" maxlength="300">{{ old('lead_offer_text', $offer['lead_offer_text'] ?? '') }}</textarea></div>
    <div class="field"><label for="lo-reward">What they get after confirming</label><textarea id="lo-reward" name="lead_offer_reward" rows="2" maxlength="500" placeholder="Your code is WELCOME10">{{ old('lead_offer_reward', $offer['lead_offer_reward'] ?? '') }}</textarea><span class="field-hint">A coupon code you have created, or a link to a free guide. Shown once they click the link in the confirmation email.</span></div>
    <div class="field"><label for="lo-address">Your business postal address</label><textarea id="lo-address" name="postal_address" rows="2" maxlength="300">{{ old('postal_address', $offer['postal_address'] ?? '') }}</textarea><span class="field-hint">Printed at the bottom of every email below. The law in the US and other countries requires it.</span></div>
    <label style="display:flex;gap:9px;align-items:center;font-size:13.5px"><input type="checkbox" name="lead_offer_enabled" value="1" @checked($errors->any() ? old('lead_offer_enabled') : ($offer['lead_offer_enabled'] ?? '') === '1')> Show the offer to visitors</label>
    <button class="btn btn-dark" style="justify-self:start">Save offer</button>
</form>

<div style="font-weight:750;font-size:17px;margin-bottom:4px">Automatic emails</div>
<p class="field-hint" style="margin:0 0 14px;max-width:75ch">Welcome emails go only to people who confirmed. The others go to people who started or finished an order. Nobody gets more than one a day, the same email twice for one order, or anything after unsubscribing. You can use {name}, {product} and, in “Next script”, {suggestion}.</p>
<div style="display:grid;gap:12px;max-width:720px">
    @foreach ($steps as $step)
        @php [$label, $when] = \App\Models\EmailStep::SEQUENCES[$step->sequence]; @endphp
        <details class="card card-pad">
            <summary style="cursor:pointer;display:flex;justify-content:space-between;gap:12px;align-items:center;flex-wrap:wrap">
                <span><strong style="font-size:14px">{{ $label }}: {{ $step->subject }}</strong><span style="display:block;font-size:12.5px;color:var(--muted);margin-top:3px">{{ $step->delay_hours % 24 === 0 ? $step->delay_hours / 24 .' '.Str::plural('day', $step->delay_hours / 24) : $step->delay_hours.' '.Str::plural('hour', $step->delay_hours) }} {{ $when }}, {{ number_format($step->sends_count) }} sent</span></span>
                <x-pill :tone="$step->is_enabled ? 'ok' : 'info'">{{ $step->is_enabled ? 'On' : 'Off' }}</x-pill>
            </summary>
            <form method="POST" action="{{ route('admin.emails.steps.update', $step) }}" style="display:grid;gap:12px;margin-top:16px">
                @csrf @method('PUT')
                <div class="field"><label for="st-s{{ $step->id }}">Subject</label><input id="st-s{{ $step->id }}" name="subject" maxlength="150" required value="{{ $step->subject }}"></div>
                <div class="field"><label for="st-b{{ $step->id }}">Message (leave an empty line between paragraphs)</label><textarea id="st-b{{ $step->id }}" name="body" rows="8" required>{{ $step->body }}</textarea></div>
                <div class="field-row">
                    <div class="field"><label for="st-n{{ $step->id }}">Button</label><input id="st-n{{ $step->id }}" name="button" maxlength="60" required value="{{ $step->button }}"></div>
                    <div class="field"><label for="st-d{{ $step->id }}">Wait (hours)</label><input id="st-d{{ $step->id }}" type="number" name="delay_hours" min="1" max="8760" required value="{{ $step->delay_hours }}"></div>
                </div>
                <label style="display:flex;gap:9px;align-items:center;font-size:13.5px"><input type="checkbox" name="is_enabled" value="1" @checked($step->is_enabled)> Send this email automatically</label>
                <button class="btn btn-dark" style="justify-self:start">Save</button>
            </form>
            <form method="POST" action="{{ route('admin.emails.steps.test', $step) }}" style="margin-top:10px">@csrf<button class="btn btn-outline btn-sm">Send a test to {{ auth()->user()->email }}</button></form>
        </details>
    @endforeach
</div>
@endsection
