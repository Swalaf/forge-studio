@extends('layouts.app')
@section('title', $page->title())
@section('content')
<div class="container" style="padding-top:clamp(20px,4vw,40px);padding-bottom:60px;max-width:820px">
    <h1 style="font-size:clamp(28px,4vw,38px);letter-spacing:-0.04em;font-weight:800;line-height:1.15">{{ $page->title() }}</h1>
    <p style="margin:10px 0 24px;font-size:14px;color:var(--muted)">Last updated {{ $page->published_at->format('d F Y') }}</p>
    <div class="prose">{!! $page->html() !!}</div>
</div>
@endsection
