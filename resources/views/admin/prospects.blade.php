@extends('layouts.dashboard')
@section('title', 'Business leads')
@section('content')
@php($statuses = \App\Models\Prospect::STATUSES)
<x-page-head eyebrow="Marketplace" title="Business leads" subtitle="Businesses that may need one of your apps. {{ $autoApprove ? 'Messages go out by themselves, a few each day.' : 'You approve each message, then the site sends it slowly.' }}" />
<x-stat-grid :stats="[['k' => 'Waiting for you', 'v' => (string) $waiting], ['k' => 'Sent today', 'v' => $sentToday.' of '.$limit], ['k' => 'Replied', 'v' => (string) ($counts['replied'] ?? 0)], ['k' => 'Customers', 'v' => (string) ($counts['customer'] ?? 0)]]" />
@if ($paused)<div class="card card-pad" style="margin-top:18px;font-size:14px;line-height:1.6;color:var(--bad-text)"><strong>Sending stopped.</strong> {{ $paused }}</div>@endif
<div style="display:flex;flex-wrap:wrap;gap:20px;align-items:flex-start;margin-top:20px">
    <div style="flex:3 1 440px;min-width:0;display:grid;grid-template-columns:minmax(0,1fr);gap:14px">
        <form method="GET" style="display:flex;gap:8px;flex-wrap:wrap">
            <select name="view" aria-label="Show" style="height:40px;border:1px solid var(--border);border-radius:11px;padding:0 10px">@foreach (\App\Http\Controllers\Admin\ProspectController::VIEWS as $key => $label)<option value="{{ $key }}" @selected($view === $key)>{{ $label }}</option>@endforeach</select>
            <select name="app" aria-label="App" style="height:40px;border:1px solid var(--border);border-radius:11px;padding:0 10px"><option value="">Every app</option>@foreach (config('prospects.apps') as $key => $label)<option value="{{ $key }}" @selected($app === $key)>{{ $label }}</option>@endforeach</select>
            <select name="country" aria-label="Country" style="height:40px;border:1px solid var(--border);border-radius:11px;padding:0 10px"><option value="">Every country</option>@foreach (config('prospects.markets') as $key => $market)<option value="{{ $key }}" @selected($country === $key)>{{ $market['name'] }}</option>@endforeach</select>
            <button class="btn btn-outline">Show</button>
        </form>
        @if ($messages?->isEmpty() || $closed?->isEmpty())
            <div class="card card-pad" style="font-size:13.5px;color:var(--muted);line-height:1.6">Nothing here yet.@if ($view === 'waiting') Use "Search now" to look for businesses.@endif</div>
        @endif
        @if ($view === 'waiting' && $messages->isNotEmpty())
            <form id="approve-form" method="POST" action="{{ route('admin.prospects.approve') }}" class="card card-pad" style="display:flex;gap:12px;align-items:center;flex-wrap:wrap">@csrf
                <button class="btn btn-dark">Approve ticked messages</button><span style="font-size:13px;color:var(--muted)">Read each one first. Our current discount and call booking link (SwiftForge only), the address and an unsubscribe link are added at the bottom.</span>
            </form>
        @endif
        @foreach ($messages ?? [] as $message)
            <div class="card card-pad" style="display:grid;grid-template-columns:minmax(0,1fr);gap:12px">
                <div style="display:flex;justify-content:space-between;gap:10px;align-items:flex-start">
                    <label style="display:flex;gap:10px;align-items:flex-start;min-width:0">
                        @if ($view === 'waiting')<input type="checkbox" name="messages[]" value="{{ $message->id }}" form="approve-form" style="margin-top:4px">@endif
                        <span style="min-width:0"><strong style="font-size:15px">{{ $message->prospect->name }}</strong><br><span style="font-size:12.5px;color:var(--muted);overflow-wrap:anywhere">{{ ucfirst($message->prospect->category) }}{{ $message->prospect->city ? ', '.$message->prospect->city : '' }}, {{ $message->prospect->countryName() }} · {{ $message->prospect->email }}</span></span>
                    </label>
                    <x-pill tone="info">{{ $message->prospect->appName() }}</x-pill>
                </div>
                @if ($message->error)<p style="font-size:13px;color:var(--bad-text)">{{ $message->error }}</p>@endif
                <div style="font-size:14px;font-weight:650">{{ $message->kind === 'follow_up' ? 'Reminder: ' : '' }}{{ $message->subject }}</div>
                <div style="font-size:14px;line-height:1.6;white-space:pre-line;overflow-wrap:anywhere;color:#4A5262">{{ $message->body }}</div>
                @unless ($message->sent_at)
                    <details><summary style="cursor:pointer;font-size:13.5px">Change the text</summary>
                        <form method="POST" action="{{ route('admin.prospects.message', $message) }}" style="display:grid;gap:12px;margin-top:12px">@csrf @method('PUT')
                            <div class="field"><label for="ps-{{ $message->id }}">Subject</label><input id="ps-{{ $message->id }}" name="subject" maxlength="200" required value="{{ $message->subject }}"></div>
                            <div class="field"><label for="pb-{{ $message->id }}">Message</label><textarea id="pb-{{ $message->id }}" name="body" rows="14" required>{{ $message->body }}</textarea></div>
                            <div style="display:flex;gap:8px;flex-wrap:wrap"><button class="btn btn-outline btn-sm">Save</button><button class="btn btn-dark btn-sm" name="approve" value="1">Save and approve</button></div>
                        </form>
                    </details>
                @endunless
                <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;font-size:13px">
                    @if ($message->sent_at)<span style="color:var(--muted)">Sent {{ $message->sent_at->format('d M') }}</span>@endif
                    <a href="{{ $message->prospect->source_url }}" target="_blank" rel="noopener">Where we found it</a>
                    @if ($message->prospect->website)<a href="{{ $message->prospect->website }}" target="_blank" rel="noopener nofollow">Website</a>@endif
                    @if ($message->prospect->status !== 'do_not_contact')
                        <form method="POST" action="{{ route('admin.prospects.status', $message->prospect) }}" style="display:flex;gap:6px;margin-left:auto">@csrf @method('PUT')
                            @if ($message->sent_at)
                                <select name="status" aria-label="Status of {{ $message->prospect->name }}" style="height:34px;border:1px solid var(--border);border-radius:9px;padding:0 8px">@foreach ($statuses as $key => $label)<option value="{{ $key }}" @selected($message->prospect->status === $key)>{{ $label }}</option>@endforeach</select><button class="btn btn-outline btn-sm">Save</button>
                            @else<button class="btn btn-ghost btn-sm" name="status" value="skipped">Skip this business</button>@endif
                        </form>
                    @else<x-pill>Unsubscribed</x-pill>@endif
                </div>
            </div>
        @endforeach
        @foreach ($closed ?? [] as $prospect)
            <div class="card card-pad" style="display:flex;justify-content:space-between;gap:10px;font-size:14px"><span style="min-width:0;overflow-wrap:anywhere"><strong>{{ $prospect->name }}</strong><br><span style="font-size:12.5px;color:var(--muted)">{{ $prospect->appName() }} · {{ $prospect->email }}</span></span><x-pill>{{ $statuses[$prospect->status] }}</x-pill></div>
        @endforeach
        <div>{!! ($messages ?? $closed)->links() !!}</div>
    </div>
    <aside style="flex:1 1 280px;min-width:0;display:grid;gap:16px">
        <form method="POST" action="{{ route('admin.prospects.find') }}" class="card card-pad" style="display:grid;gap:10px">@csrf
            <div style="font-weight:750;font-size:15px">Find businesses</div>
            <p style="font-size:13.5px;color:var(--muted);line-height:1.55">Looks on OpenStreetMap for businesses that publish their own email address, in {{ collect(config('prospects.markets'))->pluck('name')->join(', ', ' and ') }}. Each search covers one country or US state, and the next search takes the next one. It only writes drafts.</p>
            <button class="btn btn-dark" style="justify-self:start">Search now</button>
        </form>
        <form method="POST" action="{{ route('admin.prospects.settings') }}" class="card card-pad" style="display:grid;gap:14px">@csrf @method('PUT')
            <div style="font-weight:750;font-size:15px">Automation</div>
            @if ($problem)<p style="font-size:13.5px;line-height:1.55;color:var(--bad-text)">{{ $problem }}</p>@endif
            <label style="display:flex;gap:9px;font-size:14px"><input type="checkbox" name="find_enabled" value="1" @checked($findEnabled)> Search every day</label>
            <label style="display:flex;gap:9px;font-size:14px"><input type="checkbox" name="send_enabled" value="1" @checked($sendEnabled)> Send messages</label>
            <label style="display:flex;gap:9px;font-size:14px;align-items:flex-start"><input type="checkbox" name="auto_approve" value="1" @checked($autoApprove) style="margin-top:3px"> <span>Do not ask me first<span class="field-hint" style="display:block">Drafts go out by themselves. Untick to approve each one.</span></span></label>
            <div class="field"><label for="p-limit">Most messages per day</label><input id="p-limit" type="number" name="daily_limit" min="1" max="{{ config('prospects.max_daily_limit') }}" required value="{{ $limit }}"><div class="field-hint">Weekdays, {{ config('prospects.send_from_hour') }}:00 to {{ config('prospects.send_until_hour') }}:00 in the business's own country. Start small so your mailbox is not marked as spam.</div></div>
            @foreach (\App\Support\OutreachMailboxes::all() as $mailer => $from)
                <div class="field-hint">Sends from {{ $from }}@if ($why = \App\Support\OutreachMailboxes::problem($mailer)) <span style="color:var(--bad-text)">(resting after an error: {{ $why }})</span>@endif</div>
            @endforeach
            <button class="btn btn-dark" style="justify-self:start">Save</button>
        </form>
        <p style="font-size:12px;color:var(--muted)">Business data © <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap contributors</a></p>
    </aside>
</div>
@endsection
