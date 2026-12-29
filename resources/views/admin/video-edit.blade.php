@extends('layouts.dashboard')
@section('title', $video->title)
@section('content')
<a href="{{ route('admin.videos.index') }}" style="font-size:13px;color:var(--muted)">YouTube</a>
<x-page-head :eyebrow="$video->channel?->name ?? 'Video'" :title="$video->title" />
<div style="display:flex;flex-wrap:wrap;gap:20px;align-items:flex-start">
    <form method="POST" action="{{ route('admin.videos.update', $video) }}" class="card card-pad" style="flex:3 1 420px;min-width:0;display:grid;gap:16px">
        @csrf @method('PUT')
        <div class="field-row">
            <div class="field"><label for="vd-product">Script it is about</label><select id="vd-product" name="product_id"><option value="">None, send people to the marketplace</option>@foreach ($products as $product)<option value="{{ $product->id }}" @selected(old('product_id', $video->product_id) == $product->id)>{{ $product->title }}</option>@endforeach</select></div>
            <div class="field"><label for="vd-coupon">Discount code for viewers</label><select id="vd-coupon" name="coupon_id"><option value="">None</option>@foreach ($coupons as $coupon)<option value="{{ $coupon->id }}" @selected(old('coupon_id', $video->coupon_id) == $coupon->id)>{{ $coupon->code }}, {{ $coupon->label() }}</option>@endforeach</select></div>
        </div>
        <label style="display:flex;gap:9px;align-items:center;font-size:13.5px"><input type="checkbox" name="show_on_product" value="1" @checked($errors->any() ? old('show_on_product') : $video->show_on_product)> Show this video on the script's page</label>
        <div class="field"><label for="vd-transcript">Transcript</label><textarea id="vd-transcript" name="transcript" rows="12">{{ old('transcript', $video->transcript) }}</textarea><div class="field-hint">Optional. On YouTube, open the video's description and choose “Show transcript”, then paste it here. Articles written from it will say what you said.</div></div>
        <div style="display:flex;gap:8px;flex-wrap:wrap"><button class="btn btn-dark">Save</button><a href="{{ $video->watchUrl() }}" target="_blank" rel="noopener" class="btn btn-ghost">Watch on YouTube</a></div>
    </form>
    <aside style="flex:1 1 300px;min-width:0;display:grid;gap:16px">
        <div class="card card-pad" style="display:grid;gap:12px">
            <div style="font-weight:750;font-size:15px">Paste into YouTube</div>
            <p style="font-size:13.5px;color:var(--muted);line-height:1.55">Put this at the top of the video's description, and in a pinned comment.</p>
            <div style="display:grid;gap:10px">
                <div class="mono" data-copy-source style="white-space:pre-wrap;overflow-wrap:anywhere;background:var(--border-soft);border-radius:10px;padding:11px 13px;font-size:12.5px;line-height:1.6">{{ $video->descriptionBlock() }}</div>
                <button type="button" class="btn btn-outline btn-sm" data-copy style="justify-self:start">Copy</button>
            </div>
        </div>
        <form method="POST" action="{{ route('admin.videos.article', $video) }}" class="card card-pad" style="display:grid;gap:12px">
            @csrf
            <div style="font-weight:750;font-size:15px">Blog post</div>
            @if ($video->article)
                <a href="{{ route('admin.articles.edit', $video->article) }}" style="font-size:14px">{{ $video->article->title }}</a>
            @else
                <div class="field"><label for="vd-keyword">What would someone search for?</label><input id="vd-keyword" name="keyword" maxlength="150" required value="{{ old('keyword', $video->title) }}"></div>
                <button class="btn btn-outline" style="justify-self:start">Add to blog ideas</button>
            @endif
        </form>
    </aside>
</div>
@include('partials.copy-script')
@endsection
