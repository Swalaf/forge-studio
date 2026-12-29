@extends('layouts.dashboard')
@section('title', 'YouTube')
@section('content')
<x-page-head eyebrow="Marketplace" title="YouTube" subtitle="Connect each video to the script it sells, and see which videos bring visitors and sales." />
<x-stat-grid :stats="$totals" />
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,320px),1fr));gap:20px;align-items:start;margin:20px 0 26px">
    <div class="card card-pad" style="display:grid;gap:14px">
        <div style="font-weight:750;font-size:15px">Your channels</div>
        @foreach ($channels as $channel)
            <div style="display:flex;gap:10px;justify-content:space-between;align-items:center">
                <div style="min-width:0"><strong style="font-size:14px">{{ $channel->name ?? $channel->youtube_id }}</strong>
                    <div style="font-size:12.5px;color:{{ $channel->sync_error ? 'var(--bad-text)' : 'var(--muted)' }}">{{ $channel->sync_error ?? $channel->videos_count.' '.Str::plural('video', $channel->videos_count).', checked '.($channel->synced_at?->diffForHumans() ?? 'never') }}</div></div>
                <form method="POST" action="{{ route('admin.videos.channels.destroy', $channel) }}">@csrf @method('DELETE')<button class="btn btn-ghost btn-sm">Remove</button></form>
            </div>
        @endforeach
        <form method="POST" action="{{ route('admin.videos.channels.store') }}" style="display:grid;gap:10px">
            @csrf
            <div class="field"><label for="yt-channel">Channel ID</label><input id="yt-channel" name="channel" required placeholder="UC…" value="{{ old('channel') }}"><div class="field-hint">In YouTube, open Settings, then Advanced settings. New videos are added twice a day.</div></div>
            <button class="btn btn-dark" style="justify-self:start">Add channel</button>
        </form>
    </div>
    <form method="POST" action="{{ route('admin.videos.store') }}" class="card card-pad" style="display:grid;gap:14px">
        @csrf
        <div style="font-weight:750;font-size:15px">Add an older video</div>
        <p style="font-size:13.5px;color:var(--muted);line-height:1.55">YouTube only lists each channel's latest videos. Add older ones by their link.</p>
        <div class="field"><label for="yt-video">Video link</label><input id="yt-video" name="video" required placeholder="https://youtu.be/…" value="{{ old('video') }}"></div>
        @if ($errors->has('title'))<div class="field"><label for="yt-title">Title</label><input id="yt-title" name="title" maxlength="200" value="{{ old('title') }}"></div>@endif
        <button class="btn btn-outline" style="justify-self:start">Add video</button>
    </form>
</div>
<div class="card table-scroll">
    @if ($videos->isEmpty())
        <p style="padding:16px 18px;font-size:13.5px;color:var(--muted)">No videos yet. Add a channel to start.</p>
    @else
        <table class="plain-table">
            <thead><tr><th>Video</th><th>Script</th><th>Views</th><th>Visits</th><th>Orders</th><th>Sales</th></tr></thead>
            <tbody>
                @foreach ($videos as $video)
                    @php $sale = $sales[$video->tag()] ?? null; @endphp
                    <tr>
                        <td style="min-width:240px"><a href="{{ route('admin.videos.edit', $video) }}" style="font-weight:650">{{ $video->title }}</a><br><span style="font-size:12.5px;color:var(--muted)">{{ collect([$video->channel?->name, $video->published_at?->format('d M Y')])->filter()->join(', ') }}</span></td>
                        <td>@if ($video->product){{ $video->product->title }}@else<a href="{{ route('admin.videos.edit', $video) }}" class="btn btn-outline btn-sm">Choose</a>@endif</td>
                        <td>{{ $video->views === null ? '—' : number_format($video->views) }}</td>
                        <td>{{ number_format($visits[$video->tag()] ?? 0) }}</td>
                        <td>{{ number_format($sale->orders ?? 0) }}</td>
                        <td>{{ \App\Models\Product::money((int) ($sale->cents ?? 0)) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</div>
<p style="font-size:13px;color:var(--muted);margin-top:12px;line-height:1.55">Visits, orders and sales are counted per video only when people use that video's own link. Other YouTube links count in the totals above.</p>
<div style="margin-top:14px">{!! $videos->links() !!}</div>
@endsection
