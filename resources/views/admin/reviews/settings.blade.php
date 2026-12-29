@extends('layouts.dashboard')
@section('title', 'Review settings')
@section('content')
<x-page-head eyebrow="Reviews & Ratings" title="Settings and badges" />
<form method="POST" action="{{ route('admin.review-settings.update') }}" style="display:grid;gap:18px">
    @csrf @method('PUT')
    <div class="card card-pad" style="display:grid;gap:14px">
        <strong style="font-size:16px">Reviews</strong>
        <label class="admin-check"><input type="checkbox" name="auto_publish" value="1" @checked($config['auto_publish'])> Publish reviews from verified purchases at once. The rating makes no difference. Anything with links, contact details or blocked words still waits for you.</label>
        <label class="admin-check"><input type="checkbox" name="count_imported" value="1" @checked($config['count_imported'])> Count imported reviews that have a star rating in the score. Search engines are only ever told about reviews written on this site.</label>
    </div>
    <div class="card card-pad" style="display:grid;gap:14px">
        <strong style="font-size:16px">Homepage</strong>
        <label class="admin-check"><input type="checkbox" name="show_testimonials" value="1" @checked($config['show_testimonials'])> Show “What Our Customers Say”. It stays hidden while there are no published reviews.</label>
        <label class="admin-check"><input type="checkbox" name="show_developers" value="1" @checked($config['show_developers'])> Show “Built by Experienced Developers”</label>
        <div class="field"><label for="yt">YouTube channel</label><input id="yt" type="url" name="youtube_url" maxlength="200" value="{{ old('youtube_url', $config['youtube_url']) }}"></div>
    </div>
    <div class="card card-pad" style="display:grid;gap:4px">
        <strong style="font-size:16px">Badges</strong>
        <p class="field-hint">Badges appear and disappear by themselves when a script meets the rule. The first ones in this list win when there is not enough room.</p>
        <div class="field" style="max-width:220px;margin:8px 0"><label for="per">Most badges on one card</label><select id="per" name="badges_per_card">@for ($i = 0; $i <= 3; $i++)<option @selected($config['badges_per_card'] === $i)>{{ $i }}</option>@endfor</select></div>
        @foreach (\App\Services\Reviews\MarketplaceStats::BADGES as $key => [$label, $tone, $explain])
            <div class="admin-badge">
                <label class="admin-check"><input type="checkbox" name="badges[{{ $key }}][on]" value="1" @checked($config['badges'][$key]['on'])><span class="badge-chip badge-{{ $tone }}">{{ $label }}</span></label>
                <span class="field-hint" style="flex:1 1 210px;margin:0">{{ $explain }}</span>
                <div class="admin-badge-rules">@foreach (['min' => in_array($key, ['top_rated', 'most_reviewed'], true) ? 'At least, reviews' : 'At least, sales', 'rating' => 'Score', 'days' => 'Within days'] as $field => $name)@isset($config['badges'][$key][$field])<label>{{ $name }}<input type="number" name="badges[{{ $key }}][{{ $field }}]" value="{{ old("badges.$key.$field", $config['badges'][$key][$field]) }}" min="1" step="{{ $field === 'rating' ? '0.1' : '1' }}" required></label>@endisset @endforeach</div>
            </div>
        @endforeach
    </div>
    <button class="btn btn-dark" style="justify-self:start">Save settings</button>
</form>
@endsection
