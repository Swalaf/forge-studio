@extends('layouts.dashboard')
@section('title', 'Settings')
@section('content')
<x-page-head eyebrow="Operations" title="Settings" subtitle="Marketplace-wide defaults." />
<form method="POST" action="{{ route('admin.settings.update') }}" class="card card-pad" style="display:grid;gap:16px;max-width:520px">
    @csrf @method('PUT')
    @foreach ($fields as $key => $label)
        <div class="field">
            <label>{{ $label }}</label>
            <input type="text" name="{{ $key }}" value="{{ old($key, $values[$key]) }}" @if ($key === 'google_analytics_id') placeholder="G-XXXXXXXXXX" @elseif (in_array($key, ['google_site_verification', 'bing_site_verification'], true)) placeholder="Paste the HTML tag or just the code" @endif>
            @if ($key === 'whatsapp_number')
                <div class="field-hint">Shown as the green chat button at the bottom right of the store. 0901… numbers are turned into 234901… automatically. Leave empty to use the default.</div>
            @endif
            @if ($key === 'site_name')
                <div class="field-hint">Used in page titles, link previews and Google results (e.g. SwiftForge).</div>
            @endif
            @if ($key === 'google_site_verification')
                <div class="field-hint">Search Console → Add property → URL prefix → HTML tag. Paste the whole tag; only the code is kept. Then submit {{ url('/sitemap.xml') }}.</div>
            @endif
            @if ($key === 'bing_site_verification')
                <div class="field-hint">Bing Webmaster Tools → Add site → HTML Meta Tag. Paste the whole tag. ChatGPT search also uses Bing, so this helps there too.</div>
            @endif
            @if ($key === 'google_analytics_id')
                <div class="field-hint">From Google Analytics → Admin → Data streams → your web stream. Leave empty to switch tracking off. Admin visits are not tracked.</div>
            @endif
        </div>
    @endforeach
    <button type="submit" class="btn btn-dark" style="justify-self:start">Save settings</button>
</form>
@endsection
