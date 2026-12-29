@extends('layouts.app')
@section('title', 'Unsubscribe')
@section('robots', 'noindex, nofollow')
@section('content')
<div class="container" style="max-width:560px;padding-top:60px;padding-bottom:60px;text-align:center">
    @if ($done)
        <h1 style="font-size:26px;font-weight:800;letter-spacing:-0.03em">You're unsubscribed</h1>
        <p style="margin-top:12px;color:var(--muted);line-height:1.6">{{ $email }} will not get any more tips or offers. You will still get receipts and replies about your own orders.</p>
    @else
        <h1 style="font-size:26px;font-weight:800;letter-spacing:-0.03em">Stop these emails?</h1>
        <p style="margin-top:12px;color:var(--muted);line-height:1.6">We'll stop sending tips and offers to {{ $email }}.</p>
        <form method="POST" action="{{ request()->fullUrl() }}" style="margin-top:20px"><button type="submit" class="btn btn-dark">Unsubscribe</button></form>
    @endif
</div>
@endsection
