@extends('layouts.dashboard')
@section('title', 'Review requests')
@section('content')
<x-page-head eyebrow="Reviews & Ratings" title="Review requests" subtitle="Ask customers for a review by email. It stops as soon as they review, unsubscribe or get a refund." />
@if ($blocker)<div class="admin-note">{{ $blocker }}</div>@endif
@if ($overlap)<div class="admin-note">The “after purchase” email in <a href="{{ route('admin.emails.index') }}">Email marketing</a> is on too, so new customers would hear from you twice. Consider switching one off.</div>@endif
<div class="admin-two">
    <form method="POST" action="{{ route('admin.review-requests.update') }}" class="card card-pad" style="display:grid;gap:17px">
        @csrf @method('PUT')
        <strong style="font-size:16px">Automatic requests</strong>
        <label class="admin-check"><input type="checkbox" name="requests_enabled" value="1" @checked(old('requests_enabled', $config['requests_enabled']))> Ask every new customer</label>
        <div class="field"><label for="rq-trigger">Count the days from</label><select id="rq-trigger" name="request_trigger"><option value="purchase">The purchase</option><option value="activation" @selected(old('request_trigger', $config['request_trigger']) === 'activation')>The first activation of the licence</option></select></div>
        <div class="field-row">
            @foreach (['First email, day', 'Reminder, day', 'Last reminder, day'] as $index => $label)
                <div class="field"><label for="rq-day-{{ $index }}">{{ $label }}</label><input id="rq-day-{{ $index }}" type="number" min="1" name="days[{{ $index }}]" value="{{ old('days.'.$index, $config['request_days'][$index] ?? '') }}" @required($index === 0)></div>
            @endforeach
        </div>
        <span class="field-hint" style="margin-top:-8px">Leave a reminder empty to skip it.</span>
        @foreach ($config['emails'] as $index => $email)
            <details class="review-more" @if ($index === 0) open @endif><summary>{{ ['First email', 'Reminder', 'Last reminder'][$index] }}</summary>
                <div style="display:grid;gap:12px;margin-top:12px">
                    <div class="field"><label for="rq-s-{{ $index }}">Subject</label><input id="rq-s-{{ $index }}" name="emails[{{ $index }}][subject]" required maxlength="150" value="{{ old("emails.$index.subject", $email['subject']) }}"></div>
                    <div class="field"><label for="rq-b-{{ $index }}">Text</label><textarea id="rq-b-{{ $index }}" name="emails[{{ $index }}][body]" rows="7" required maxlength="3000">{{ old("emails.$index.body", $email['body']) }}</textarea></div>
                    <button class="btn btn-outline btn-sm" form="test-{{ $index }}" style="justify-self:start">Send the saved version to me</button>
                </div>
            </details>
        @endforeach
        <span class="field-hint">{name} and {product} are filled in. The review button, your postal address and the unsubscribe link are added for you. Ask for honest opinions: do not offer a reward for a good one.</span>
        <button class="btn btn-dark" style="justify-self:start">Save</button>
    </form>
    <div style="display:grid;gap:16px;min-width:0;align-content:start">
        <form method="POST" action="{{ route('admin.review-requests.campaigns.store') }}" enctype="multipart/form-data" class="card card-pad" style="display:grid;gap:14px">
            @csrf
            <strong style="font-size:16px">Ask earlier customers</strong>
            <p class="field-hint" style="margin:0">You see the list and the emails first. Nothing is sent until you press Start.</p>
            <div class="field"><label for="cp-name">Name, for you</label><input id="cp-name" name="name" required maxlength="120" value="{{ old('name', 'Earlier customers, '.now()->format('M Y')) }}"></div>
            <div class="field"><label for="cp-aud">Who</label><select id="cp-aud" name="audience" data-audience><option value="buyers">Bought on this site ({{ $eligible }} not asked yet)</option><option value="contacts" @selected(old('audience') === 'contacts')>A file of customers from WhatsApp or elsewhere</option></select></div>
            <div data-contacts style="display:grid;gap:14px" @if (old('audience') !== 'contacts') hidden @endif>
                <div class="field"><label for="cp-file">File (.xlsx or .csv)</label><input id="cp-file" type="file" name="file" accept=".xlsx,.csv,.txt" class="file-input"><span class="field-hint">Columns: Name, Product, and Email or WhatsApp (with country code). People with only a number get a WhatsApp button instead of an email.</span></div>
                <label class="admin-check"><input type="checkbox" name="real_customers" value="1"> These people bought from me and I may contact them</label>
            </div>
            <div class="field"><label for="cp-product">Script</label><select id="cp-product" name="product_id"><option value="">Every script, or as named in the file</option>@foreach ($products as $id => $title)<option value="{{ $id }}">{{ $title }}</option>@endforeach</select></div>
            <button class="btn btn-outline" style="justify-self:start">Make the list</button>
        </form>
        @if ($campaigns->isNotEmpty())
            <div class="card card-pad"><strong>Campaigns</strong><div class="admin-facts">@foreach ($campaigns as $campaign)<div><span><a href="{{ route('admin.review-requests.campaign', $campaign) }}">{{ $campaign->name }}</a><br>{{ $campaign->started_at ? $campaign->sent_count.' of '.$campaign->requests_count.' emailed' : $campaign->requests_count.' on the list, not started' }}</span><b>{{ $campaign->reviewed_count }} reviewed</b></div>@endforeach</div></div>
        @endif
    </div>
</div>
@foreach ($config['emails'] as $index => $email)<form method="POST" action="{{ route('admin.review-requests.test') }}" id="test-{{ $index }}">@csrf<input type="hidden" name="number" value="{{ $index }}"></form>@endforeach
<div class="card" style="overflow:hidden;margin-top:18px">
    <div class="dt-tabs"><a href="{{ route('admin.review-requests.index') }}" class="dt-tab {{ $status ? '' : 'is-active' }}">Everyone asked</a>@foreach (\Illuminate\Support\Arr::except(\App\Models\ReviewRequest::STATUSES, 'draft') as $key => $label)<a href="{{ route('admin.review-requests.index', ['status' => $key]) }}" class="dt-tab {{ $status === $key ? 'is-active' : '' }}">{{ $label }}</a>@endforeach</div>
    @include('admin.reviews.request-rows')
</div>
<div style="margin-top:14px">{!! $requests->links() !!}</div>
@push('scripts')<script>document.querySelector('[data-audience]').addEventListener('change', function () { document.querySelector('[data-contacts]').hidden = this.value !== 'contacts'; });</script>@endpush
@endsection
