@extends('layouts.dashboard')
@section('title', $contact->name)
@section('content')
<a href="{{ route('admin.outreach.index') }}" style="font-size:13px;color:var(--muted)">Outreach</a>
<x-page-head :eyebrow="\App\Models\OutreachContact::KINDS[$contact->kind]" :title="$contact->name" />
<div style="display:flex;flex-wrap:wrap;gap:20px;align-items:flex-start">
    <div style="flex:3 1 440px;min-width:0;display:grid;gap:16px">
        @foreach ($contact->messages as $message)
            <div class="card card-pad" style="display:grid;gap:14px">
                <div style="display:flex;justify-content:space-between;gap:10px;align-items:center"><strong style="font-size:15px">{{ $message->kind === 'pitch' ? 'First message' : 'Reminder' }}</strong>
                    @if ($message->sent_at)<x-pill tone="ok">Sent {{ $message->sent_at->format('d M') }}</x-pill>@elseif ($message->approved_at)<x-pill tone="wait">Approved</x-pill>@else<x-pill>Draft</x-pill>@endif</div>
                @if ($message->sent_at)
                    <div style="font-size:14px;font-weight:650">{{ $message->subject }}</div>
                    <div style="font-size:14px;line-height:1.65;white-space:pre-line;color:#4A5262;overflow-wrap:anywhere">{{ $message->body }}</div>
                @else
                    @if ($message->approved_at)
                        <div style="display:grid;gap:10px;background:var(--border-soft);border-radius:12px;padding:14px">
                            <p style="font-size:13.5px;line-height:1.55">Open it in your email, send it, then come back and mark it as sent.</p>
                            <div style="display:flex;gap:8px;flex-wrap:wrap"><a href="{{ $message->gmailUrl() }}" target="_blank" rel="noopener" class="btn btn-dark btn-sm">Open in Gmail</a><a href="{{ $message->mailtoUrl() }}" class="btn btn-outline btn-sm">Open in email app</a>
                                <form method="POST" action="{{ route('admin.outreach.sent', $message) }}">@csrf<button class="btn btn-outline btn-sm">Mark as sent</button></form></div>
                        </div>
                    @endif
                    <form method="POST" action="{{ route('admin.outreach.message', $message) }}" style="display:grid;gap:14px">
                        @csrf @method('PUT')
                        <div class="field"><label for="om-subject">Subject</label><input id="om-subject" name="subject" maxlength="200" required value="{{ old('subject', $message->subject) }}"></div>
                        <div class="field"><label for="om-body">Message</label><textarea id="om-body" name="body" rows="18" required>{{ old('body', $message->body) }}</textarea><div class="field-hint">Replace every part marked [WRITE …].@if ($message->approved_at) Changing the text needs a new approval.@endif</div></div>
                        <div style="display:flex;gap:8px;flex-wrap:wrap"><button class="btn btn-outline">Save draft</button><button class="btn btn-dark" name="approve" value="1">Save and approve</button></div>
                    </form>
                @endif
            </div>
        @endforeach
        @if ($kind = $contact->nextMessageKind())
            <form method="POST" action="{{ route('admin.outreach.draft', $contact) }}" class="card card-pad" style="display:grid;gap:10px">@csrf
                <div style="font-weight:750;font-size:15px">{{ $kind === 'pitch' ? 'Write to them' : 'Send one reminder' }}</div>
                <p style="font-size:13.5px;color:var(--muted);line-height:1.55">{{ $kind === 'pitch' ? 'Starts a draft with your real prices and commission. You add the personal part.' : 'Only if they have not answered. This is the last message they get.' }}</p>
                <button class="btn btn-dark" style="justify-self:start">Start a draft</button>
            </form>
        @endif
        @if ($contact->backlinks->isNotEmpty())
            <div class="card card-pad" style="display:grid;gap:9px"><div style="font-weight:750;font-size:15px">Links from them</div>
                @foreach ($contact->backlinks as $backlink)<div style="font-size:13.5px;overflow-wrap:anywhere"><a href="{{ $backlink->page_url }}" target="_blank" rel="noopener nofollow">{{ $backlink->page_url }}</a> <x-pill>{{ \App\Models\Backlink::STATUSES[$backlink->status] }}</x-pill></div>@endforeach</div>
        @endif
    </div>
    <aside style="flex:1 1 300px;min-width:0;display:grid;gap:16px">
        <form method="POST" action="{{ route('admin.outreach.update', $contact) }}" class="card card-pad" style="display:grid;gap:14px">
            @csrf @method('PUT')
            <div class="field"><label for="oc-status">Status</label><select id="oc-status" name="status">@foreach (\App\Models\OutreachContact::STATUSES as $key => $label)<option value="{{ $key }}" @selected(old('status', $contact->status) === $key)>{{ $label }}</option>@endforeach</select></div>
            <div class="field"><label for="oc-follow">Remind me on</label><input id="oc-follow" type="date" name="follow_up_on" value="{{ old('follow_up_on', $contact->follow_up_on?->toDateString()) }}"></div>
            @include('admin.partials.outreach-fields')
            <div style="display:flex;gap:8px;flex-wrap:wrap"><button class="btn btn-dark">Save</button><a href="{{ $contact->url }}" target="_blank" rel="noopener" class="btn btn-ghost">Visit</a></div>
        </form>
        @if ($partner)
            <div class="card card-pad" style="display:grid;gap:6px"><div style="font-weight:750;font-size:15px">They are a partner</div><p style="font-size:13.5px;color:var(--muted)">Earned {{ \App\Models\Product::money($earned) }} in commission so far.</p></div>
        @endif
        <form method="POST" action="{{ route('admin.outreach.destroy', $contact) }}">@csrf @method('DELETE')<button class="btn btn-ghost btn-sm" style="color:var(--bad-text)" onclick="return confirm('Delete this contact and its messages?')">Delete</button></form>
    </aside>
</div>
@endsection
