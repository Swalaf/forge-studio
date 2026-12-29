@extends('layouts.app')
@section('title', 'Free tools for SMS and email senders')
@section('meta_description', 'Free calculators and generators: SMS length and cost, SPF and DMARC records, and an email warm-up plan. No sign-up.')
@section('content')
<div class="container" style="padding-top:clamp(20px,4vw,40px);padding-bottom:60px">
    <h1 style="font-size:clamp(24px,3.2vw,32px);letter-spacing:-0.035em;font-weight:800">Free tools</h1>
    <p style="margin:8px 0 24px;color:var(--muted);max-width:60ch">No sign-up. They run in your browser, so what you type stays on your device.</p>
    <div class="grid-cards">
        @foreach ($tools as $slug => $tool)
            <a href="{{ route('tools.show', $slug) }}" class="card card-pad" style="display:grid;gap:9px;color:inherit;align-content:start">
                <h2 style="font-size:18px;font-weight:750;letter-spacing:-0.02em">{{ $tool['title'] }}</h2>
                <p style="font-size:14px;color:var(--muted);line-height:1.55">{{ $tool['description'] }}</p>
            </a>
        @endforeach
    </div>
</div>
@endsection
