@extends('layouts.dashboard')
@section('title', 'Issue licence')
@section('content')
<x-page-head eyebrow="Commerce" title="Issue a licence" subtitle="Generate a key for a buyer — for sales made outside the marketplace checkout, gifts, or replacements." />

<form method="POST" action="{{ route('admin.licenses.store') }}" class="card card-pad" style="display:grid;gap:16px;max-width:760px">
    @csrf
    @include('admin.partials.license-fields')
    <div style="display:flex;gap:10px">
        <button type="submit" class="btn btn-dark">Generate licence key</button>
        <a href="{{ route('admin.licenses.index') }}" class="btn btn-outline">Cancel</a>
    </div>
</form>
@endsection
