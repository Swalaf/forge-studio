@extends('layouts.dashboard')
@section('title', 'Login & security')
@section('content')
<x-page-head eyebrow="Your account" title="Login &amp; security" subtitle="Change the email and password you sign in with." />

<div style="display:grid;gap:16px;max-width:560px">
    <form method="POST" action="{{ route('security.email') }}" class="card card-pad" style="display:grid;gap:14px">
        @csrf @method('PUT')
        <div>
            <div style="font-weight:720;font-size:15px">Email address</div>
            <div class="field-hint" style="margin:3px 0 0">Currently <b>{{ $user->email }}</b>. Receipts, licence emails and password resets go here. We'll also tell your old address about the change.</div>
        </div>
        @if ($errors->email->any())
            <div class="alert alert-error" style="margin:0">{{ $errors->email->first() }}</div>
        @endif
        <div class="field">
            <label for="sec-email">New email address</label>
            <input id="sec-email" type="email" name="email" value="{{ old('email', $errors->email->any() ? null : '') }}" autocomplete="email" required>
        </div>
        <div class="field">
            <label for="sec-email-pass">Current password</label>
            <input id="sec-email-pass" type="password" name="current_password" autocomplete="current-password" required>
        </div>
        <button type="submit" class="btn btn-dark" style="justify-self:start">Change email</button>
    </form>

    <form method="POST" action="{{ route('security.password') }}" class="card card-pad" style="display:grid;gap:14px">
        @csrf @method('PUT')
        <div>
            <div style="font-weight:720;font-size:15px">Password</div>
            <div class="field-hint" style="margin:3px 0 0">At least 8 characters, with letters and numbers. Changing it signs you out on your other devices.</div>
        </div>
        @if ($errors->password->any())
            <div class="alert alert-error" style="margin:0">{{ $errors->password->first() }}</div>
        @endif
        <div class="field">
            <label for="sec-current">Current password</label>
            <input id="sec-current" type="password" name="current_password" autocomplete="current-password" required>
        </div>
        <div class="field-row">
            <div class="field">
                <label for="sec-new">New password</label>
                <input id="sec-new" type="password" name="password" autocomplete="new-password" minlength="8" required>
            </div>
            <div class="field">
                <label for="sec-confirm">Confirm new password</label>
                <input id="sec-confirm" type="password" name="password_confirmation" autocomplete="new-password" minlength="8" required>
            </div>
        </div>
        <button type="submit" class="btn btn-dark" style="justify-self:start">Change password</button>
    </form>

    <p class="field-hint" style="margin:0">Forgot your current password? <a href="{{ route('password.request') }}">Reset it by email</a> after signing out.</p>
</div>
@endsection
