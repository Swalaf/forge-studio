@extends('layouts.dashboard')
@section('title', 'Backlinks')
@section('content')
<x-page-head eyebrow="Marketplace" title="Backlinks" subtitle="Pages on other sites that link to you. Each one is checked about once a week." />
<x-stat-grid :stats="$stats" />
<form method="POST" action="{{ route('admin.backlinks.store') }}" class="card card-pad" style="display:grid;gap:14px;margin:20px 0">
    @csrf
    <div style="font-weight:750;font-size:15px">Track a page</div>
    <div class="field-row">
        <div class="field"><label for="bl-url">Page that links to you, or should</label><input id="bl-url" type="url" name="page_url" required placeholder="https://" value="{{ old('page_url') }}"></div>
        <div class="field"><label for="bl-contact">From</label><select id="bl-contact" name="outreach_contact_id"><option value="">Nobody in your outreach list</option>@foreach ($contacts as $contact)<option value="{{ $contact->id }}" @selected(old('outreach_contact_id') == $contact->id)>{{ $contact->name }}</option>@endforeach</select></div>
    </div>
    <button class="btn btn-dark" style="justify-self:start">Add and check</button>
</form>
<div class="card table-scroll">
    @if ($backlinks->isEmpty())
        <p style="padding:16px 18px;font-size:13.5px;color:var(--muted);line-height:1.6">No pages yet. Google Search Console lists the sites that already link to you, under Links.</p>
    @else
        <table class="plain-table">
            <thead><tr><th>Page</th><th>Status</th><th>Link</th><th>Checked</th><th></th></tr></thead>
            <tbody>
                @foreach ($backlinks as $backlink)
                    <tr>
                        <td style="min-width:220px;overflow-wrap:anywhere"><a href="{{ $backlink->page_url }}" target="_blank" rel="noopener nofollow" style="font-weight:650">{{ Str::limit(preg_replace('#^https?://(www\.)?#', '', $backlink->page_url), 70) }}</a>@if ($backlink->contact)<br><a href="{{ route('admin.outreach.show', $backlink->contact) }}" style="font-size:12.5px;color:var(--muted)">{{ $backlink->contact->name }}</a>@endif</td>
                        <td><x-pill :tone="match ($backlink->status) { 'live' => 'ok', 'lost' => 'bad', 'unknown' => 'wait', default => 'info' }">{{ \App\Models\Backlink::STATUSES[$backlink->status] }}</x-pill>@if ($backlink->check_error)<div style="font-size:12.5px;color:var(--muted);margin-top:5px;max-width:240px">{{ $backlink->check_error }}</div>@endif</td>
                        <td style="font-size:13.5px">@if ($backlink->target_url)“{{ Str::limit($backlink->anchor, 60) }}”<br><span style="color:var(--muted);font-size:12.5px">{{ $backlink->is_followed ? 'Followed, helps your ranking' : 'Not followed, still brings visitors' }}</span>@else—@endif</td>
                        <td style="white-space:nowrap;font-size:13px;color:var(--muted)">{{ $backlink->checked_at?->diffForHumans() ?? 'Not yet' }}</td>
                        <td style="white-space:nowrap"><form method="POST" action="{{ route('admin.backlinks.check', $backlink) }}" style="display:inline">@csrf<button class="btn btn-outline btn-sm">Check</button></form> <form method="POST" action="{{ route('admin.backlinks.destroy', $backlink) }}" style="display:inline">@csrf @method('DELETE')<button class="btn btn-ghost btn-sm">Remove</button></form></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</div>
<div style="margin-top:14px">{!! $backlinks->links() !!}</div>
@endsection
