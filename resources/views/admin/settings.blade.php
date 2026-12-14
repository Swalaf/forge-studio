@extends('layouts.dashboard')
@section('title', 'Settings')
@section('content')
<x-page-head eyebrow="Operations" title="Settings" subtitle="Marketplace-wide defaults." />
<form method="POST" action="{{ route('admin.settings.update') }}" class="card card-pad" style="display:grid;gap:16px;max-width:520px">
    @csrf @method('PUT')
    @foreach ($fields as $key => $label)
        <div class="field">
            <label>{{ $label }}</label>
            <input type="text" name="{{ $key }}" value="{{ old($key, $values[$key]) }}" @if ($key === 'google_analytics_id') placeholder="G-XXXXXXXXXX" @endif>
            @if ($key === 'google_analytics_id')
                <div class="field-hint">From Google Analytics → Admin → Data streams → your web stream. Leave empty to switch tracking off. Admin visits are not tracked.</div>
            @endif
        </div>
    @endforeach
    <button type="submit" class="btn btn-dark" style="justify-self:start">Save settings</button>
</form>
@endsection
