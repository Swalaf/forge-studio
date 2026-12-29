@extends('layouts.dashboard')
@section('title', 'Import feedback')
@section('content')
@php $old = old('source', 'csv'); @endphp
<x-page-head eyebrow="Reviews & Ratings" title="Import customer feedback" subtitle="Bring in what earlier customers told you. You check every row before anything is public, and the originals stay private." />
<div class="card card-pad" style="display:grid;gap:18px">
    <div class="import-tabs" role="tablist" aria-label="Source">
        @foreach (['csv' => 'Excel or CSV', 'whatsapp' => 'WhatsApp chat', 'youtube' => 'YouTube comments', 'support' => 'Support tickets', 'manual' => 'Type one in'] as $key => $label)
            <button type="button" role="tab" class="dt-tab {{ $old === $key ? 'is-active' : '' }}" data-import-tab="{{ $key }}" aria-selected="{{ $old === $key ? 'true' : 'false' }}">{{ $label }}</button>
        @endforeach
    </div>
    @foreach (['csv', 'whatsapp', 'youtube', 'support', 'manual'] as $source)
        <form method="POST" action="{{ route('admin.review-imports.store') }}" enctype="multipart/form-data" class="import-form" data-import-form="{{ $source }}" @if ($old !== $source) hidden @endif>
            @csrf
            <input type="hidden" name="source" value="{{ $source }}">
            @if ($source === 'csv')
                <div class="field"><label for="imp-file">File (.xlsx or .csv)</label><input id="imp-file" type="file" name="file" accept=".xlsx,.csv,.txt" required class="file-input"><span class="field-hint">Needs a column named “Review”. Name, Contact, Country, Product, Rating, Date and Title are used when present. <a href="{{ route('admin.review-imports.template') }}">Download a template</a></span></div>
            @elseif ($source === 'whatsapp')
                <div class="field"><label for="imp-chat">Exported chat (.txt or .zip)</label><input id="imp-chat" type="file" name="file" accept=".txt,.zip" required class="file-input"><span class="field-hint">In WhatsApp, open the chat, then More, Export chat, Without media.</span></div>
                <div class="field-row">
                    <div class="field"><label for="imp-own">Your name in the chat</label><input id="imp-own" name="own_names" required maxlength="300" value="{{ old('own_names') }}" placeholder="Swalaf, Support"><span class="field-hint">These messages are left out. Separate several names with commas.</span></div>
                    <div class="field"><label for="imp-order">Dates in the file</label><select id="imp-order" name="date_order"><option value="dmy">Day first (31/12/2024)</option><option value="mdy" @selected(old('date_order') === 'mdy')>Month first (12/31/2024)</option></select></div>
                </div>
            @elseif ($source === 'youtube')
                @if ($hasYouTube)<div class="field"><label for="imp-link">Video link</label><input id="imp-link" name="link" maxlength="300" value="{{ old('link') }}" placeholder="https://youtu.be/…"><span class="field-hint">Reads up to 1,000 comments. Or paste them below instead.</span></div>@endif
                <div class="field"><label for="imp-text">Comments copied from YouTube</label><textarea id="imp-text" name="text" rows="7" @required(! $hasYouTube) placeholder="Select the comments under the video, copy them and paste them here">{{ old('text') }}</textarea><span class="field-hint">@unless ($hasYouTube)To read comments by video link, add a YOUTUBE_API_KEY on the server. @endunless Copied comments have no exact date, so none is shown.</span></div>
            @elseif ($source === 'support')
                <p style="font-size:14px;line-height:1.6;color:var(--muted)">Looks through what customers wrote in support tickets on this site and lists the messages that sound like an opinion. Nothing in the tickets changes.</p>
            @else
                <div class="field"><label for="imp-one">What the customer said, word for word</label><textarea id="imp-one" name="review_text" rows="4" required maxlength="3000">{{ old('review_text') }}</textarea></div>
                <div class="field-row">
                    <div class="field"><label for="imp-name">Customer name</label><input id="imp-name" name="author" maxlength="120" value="{{ old('author') }}"></div>
                    <div class="field"><label for="imp-contact">Contact or link, kept private</label><input id="imp-contact" name="contact" maxlength="200" value="{{ old('contact') }}"></div>
                    <div class="field"><label for="imp-country">Country</label><input id="imp-country" name="country" maxlength="60" value="{{ old('country') }}"></div>
                    <div class="field"><label for="imp-rating">Stars the customer gave</label><select id="imp-rating" name="rating"><option value="">None given</option>@for ($i = 5; $i >= 1; $i--)<option value="{{ $i }}" @selected(old('rating') == $i)>{{ $i }}</option>@endfor</select></div>
                    <div class="field"><label for="imp-date">Date</label><input id="imp-date" type="date" name="date" max="{{ now()->toDateString() }}" value="{{ old('date') }}"></div>
                </div>
            @endif
            <div class="field" style="max-width:340px"><label for="imp-product-{{ $source }}">{{ $source === 'support' ? 'Only tickets about' : 'Script, when the text does not name one' }}</label><select id="imp-product-{{ $source }}" name="product_id"><option value="">{{ $source === 'support' ? 'Every script' : 'I will choose later' }}</option>@foreach ($products as $id => $title)<option value="{{ $id }}" @selected(old('product_id') == $id)>{{ $title }}</option>@endforeach</select></div>
            @if ($source !== 'manual')
                @if ($source !== 'csv')<label class="admin-check"><input type="checkbox" name="keep_all" value="1"> List every message, not only those that sound like an opinion</label>@endif
                @if ($hasAi)<label class="admin-check"><input type="checkbox" name="use_ai" value="1"> Let AI sort the messages, match scripts and fix spelling. Names, numbers, emails and links are removed first. The messages themselves go to the AI service, whose free plans may use them for training.</label>
                @else<p class="field-hint">AI help with sorting and spelling is off. It starts working once a GEMINI_API_KEY or OPENROUTER_API_KEY is set on the server.</p>@endif
            @endif
            <button class="btn btn-dark" style="justify-self:start">{{ $source === 'manual' ? 'Add and check' : 'Read and preview' }}</button>
        </form>
    @endforeach
</div>
<h2 style="font-size:17px;margin:26px 0 12px">Earlier imports</h2>
<div class="card table-scroll">
    @if ($imports->isEmpty())<p style="padding:18px;font-size:14px;color:var(--muted)">None yet.</p>
    @else
        <table class="plain-table"><thead><tr><th>Source</th><th>Added</th><th>To check</th><th>Published</th><th></th></tr></thead><tbody>
            @foreach ($imports as $import)
                <tr><td style="min-width:200px;overflow-wrap:anywhere"><strong>{{ $import->label }}</strong><br><span class="field-hint">{{ \App\Models\ReviewImport::SOURCES[$import->source] }}</span></td><td>{{ $import->created_at->format('d M Y') }}</td><td>{{ $import->status === 'ready' ? $import->waiting_count : Str::ucfirst($import->status) }}</td><td>{{ $import->published_count }}</td><td><a href="{{ route('admin.review-imports.show', $import) }}" class="btn btn-outline btn-sm">Open</a></td></tr>
            @endforeach
        </tbody></table>
    @endif
</div>
<div style="margin-top:14px">{!! $imports->links() !!}</div>
@push('scripts')
<script>
document.querySelectorAll('[data-import-tab]').forEach(function (tab) {
    tab.addEventListener('click', function () {
        document.querySelectorAll('[data-import-tab]').forEach(function (other) { var on = other === tab; other.classList.toggle('is-active', on); other.setAttribute('aria-selected', on ? 'true' : 'false'); });
        document.querySelectorAll('[data-import-form]').forEach(function (form) { form.hidden = form.dataset.importForm !== tab.dataset.importTab; });
    });
});
</script>
@endpush
@endsection
