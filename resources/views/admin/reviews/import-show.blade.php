@extends('layouts.dashboard')
@section('title', 'Check import')
@section('content')
<x-page-head :eyebrow="\App\Models\ReviewImport::SOURCES[$import->source]" :title="$import->label" subtitle="Only you see this page. Publish the rows you are happy with.">
    <x-slot:actions>
        <a href="{{ route('admin.review-imports.index') }}" class="btn btn-outline btn-sm">All imports</a>
        @unless ($counts['published'] ?? 0)<form method="POST" action="{{ route('admin.review-imports.destroy', $import) }}">@csrf @method('DELETE')<button class="btn btn-danger btn-sm">Delete import</button></form>@endunless
    </x-slot:actions>
</x-page-head>
@if (in_array($import->status, ['queued', 'reading'], true))
    <div class="card card-pad" style="text-align:center;padding:44px 20px"><strong>{{ $import->status === 'queued' ? 'Waiting to start' : 'Reading' }}…</strong><p class="field-hint">This usually takes a minute or two. The page refreshes by itself.</p>
        @if ($import->status === 'queued' && $import->created_at->lt(now()->subMinutes(10)))<div class="admin-note" style="margin-top:14px">This is taking too long. The scheduled tasks on the server may not be running.</div>@endif</div>
    @push('scripts')<script>setTimeout(function () { location.reload(); }, 8000);</script>@endpush
@elseif ($import->status === 'failed')
    <div class="alert alert-error">{{ $import->message }}</div>
@else
    @if ($import->message)<div class="admin-note">{{ $import->message }}</div>@endif
    @if ($unchecked && ! $import->message)<div class="admin-note">AI is still checking {{ $unchecked }} {{ Str::plural('row', $unchecked) }}. Reload in a minute.</div>@endif
    @if ($import->skipped_count)<p class="field-hint">{{ number_format($import->skipped_count) }} {{ Str::plural('message', $import->skipped_count) }} left out, because {{ $import->skipped_count === 1 ? 'it did' : 'they did' }} not sound like feedback or {{ $import->skipped_count === 1 ? 'was' : 'were' }} empty.</p>@endif
    <div class="card" style="overflow:hidden">
        <div class="dt-tabs">@foreach (['waiting' => 'To check', 'skipped' => 'Skipped', 'published' => 'Published'] as $key => $label)<a href="{{ route('admin.review-imports.show', [$import, 'status' => $key]) }}" class="dt-tab {{ $status === $key ? 'is-active' : '' }}">{{ $label }} ({{ $counts[$key] ?? 0 }})</a>@endforeach</div>
        @forelse ($rows as $row)
            <div class="admin-review">
                @if ($status !== 'published')<input type="checkbox" form="bulk-form" name="rows[]" value="{{ $row->id }}" aria-label="Select row {{ $row->id }}">@endif
                <div style="flex:1;min-width:0">
                    <div class="review-name">{{ \App\Services\Reviews\Import\ImportPublisher::displayName($row->author_name, 'short') }}
                        @if ($row->rating)<x-stars :rating="$row->rating" size="14" />@else<span class="review-origin">Testimonial, no rating</span>@endif
                        @if ($row->product)<span class="review-origin">{{ $row->product->title }}</span>@else<x-pill tone="wait">Needs a script</x-pill>@endif</div>
                    <div class="review-meta">{{ collect([$row->reviewed_on?->format('d M Y') ?? 'Date unknown', $row->country, $row->duplicate_note, $row->ai_note])->filter()->implode(' · ') }}</div>
                    @if ($row->title)<strong style="display:block;margin-top:9px;font-size:14.5px">{{ $row->title }}</strong>@endif
                    <p class="review-body" style="font-size:14px">{{ $row->body }}</p>
                    @if ($status === 'published')
                        @if ($row->review_id)<a href="{{ route('admin.reviews.show', $row->review_id) }}" class="btn btn-outline btn-sm" style="margin-top:10px">Open review</a>@endif
                    @else
                        <details style="margin-top:10px" @if (old('row_id') == $row->id) open @endif><summary style="cursor:pointer;font-size:13.5px;font-weight:650;color:var(--accent)">Original and edit</summary>
                            <div class="admin-source"><span class="field-hint">Original, private</span><p>{{ $row->source_text }}</p><span class="field-hint" style="overflow-wrap:anywhere">{{ collect([$row->author_name, $row->contact])->filter()->implode(' · ') }}</span></div>
                            <form method="POST" action="{{ route('admin.review-imports.rows.update', [$import, $row]) }}" style="display:grid;gap:12px">
                                @csrf @method('PUT')<input type="hidden" name="row_id" value="{{ $row->id }}">
                                <div class="field"><label for="b{{ $row->id }}">Text to publish</label><textarea id="b{{ $row->id }}" name="body" rows="3" maxlength="3000" required>{{ $row->body }}</textarea></div>
                                <div class="field-row">
                                    <div class="field"><label for="p{{ $row->id }}">Script</label><select id="p{{ $row->id }}" name="product_id"><option value="">Choose…</option>@foreach ($products as $id => $title)<option value="{{ $id }}" @selected($row->product_id === $id)>{{ $title }}</option>@endforeach</select></div>
                                    <div class="field"><label for="r{{ $row->id }}">Stars the customer gave</label><select id="r{{ $row->id }}" name="rating"><option value="">None given</option>@for ($i = 5; $i >= 1; $i--)<option value="{{ $i }}" @selected($row->rating === $i)>{{ $i }}</option>@endfor</select></div>
                                    <div class="field"><label for="c{{ $row->id }}">Country</label><input id="c{{ $row->id }}" name="country" maxlength="60" value="{{ $row->country }}"></div>
                                </div>
                                <div class="field"><label for="t{{ $row->id }}">Title, if the customer wrote one</label><input id="t{{ $row->id }}" name="title" maxlength="120" value="{{ $row->title }}"></div>
                                <label class="admin-check"><input type="checkbox" name="rating_confirmed" value="1"> If I changed the stars: the customer gave this rating</label>
                                <input type="hidden" name="status" value="{{ $row->status }}">
                                <button class="btn btn-outline btn-sm" style="justify-self:start">Save row</button>
                            </form>
                        </details>
                    @endif
                </div>
            </div>
        @empty
            <p style="padding:36px 18px;text-align:center;color:var(--muted);font-size:14px">No rows here.</p>
        @endforelse
        @if ($status !== 'published' && $rows->isNotEmpty())
            <form method="POST" action="{{ route('admin.review-imports.bulk', $import) }}" id="bulk-form" data-select-form class="admin-bulk field">
                @csrf
                <label class="admin-check"><input type="checkbox" data-select-all> Select all on this page</label>
                <select name="product_id" aria-label="Script for the selected rows"><option value="">Script…</option>@foreach ($products as $id => $title)<option value="{{ $id }}">{{ $title }}</option>@endforeach</select>
                <button class="btn btn-outline btn-sm" name="action" value="assign">Set script</button>
                @if ($status === 'waiting')<button class="btn btn-outline btn-sm" name="action" value="skip">Skip</button>@else<button class="btn btn-outline btn-sm" name="action" value="restore">Bring back</button>@endif
                @if ($status === 'waiting')
                    <div class="admin-publish">
                        <div class="field"><label for="names">Show customers as</label><select id="names" name="names">@foreach (\App\Services\Reviews\Import\ImportPublisher::NAMES as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></div>
                        <label class="admin-check"><input type="checkbox" name="permission" value="1"> These are real messages from my customers, and I may publish them</label>
                        <div style="display:flex;gap:9px;flex-wrap:wrap"><button class="btn btn-dark btn-sm" name="action" value="publish">Publish selected</button><button class="btn btn-outline btn-sm" name="action" value="publish_all" @disabled(! $ready)>Publish all {{ $ready }} with a script</button></div>
                        <span class="field-hint">They are labelled with their source and never shown as verified purchases.</span>
                    </div>
                @endif
            </form>
        @endif
    </div>
    <div style="margin-top:14px">{!! $rows->links() !!}</div>
@endif
@include('admin.reviews.select-script')
@endsection
