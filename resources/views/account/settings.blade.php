@extends('layouts.dashboard')
@section('title', 'Settings')
@section('content')
<x-page-head eyebrow="Your account" title="Account settings" subtitle="Profile and billing details." />
<form method="POST" action="{{ route('account.settings.update') }}" class="card card-pad" style="display:grid;gap:16px;max-width:520px">
    @csrf @method('PUT')
    <div class="field"><label>Full name</label><input type="text" name="name" value="{{ old('name', auth()->user()->name) }}" required></div>
    <div class="field"><label>Company</label><input type="text" name="company" value="{{ old('company', auth()->user()->company) }}"></div>
    <div class="field"><label>Country</label><input type="text" name="country" value="{{ old('country', auth()->user()->country) }}"></div>
    <label style="display:flex;gap:10px;align-items:flex-start;font-size:14px;line-height:1.5"><input type="checkbox" name="wants_review_emails" value="1" @checked(auth()->user()->wants_review_emails) style="margin-top:3px"><span>Email me to ask how I like the scripts I bought</span></label>
    <button type="submit" class="btn btn-dark" style="justify-self:start">Save changes</button>
</form>
<div class="card card-pad" style="max-width:520px;margin-top:16px;display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap">
    <div><div style="font-weight:700">Email &amp; password</div><div class="field-hint" style="margin:2px 0 0">Signed in as {{ auth()->user()->email }}</div></div>
    <a href="{{ route('security.edit') }}" class="btn btn-outline">Change email or password</a>
</div>
@endsection
