@extends('layouts.app')
@section('title', 'Email confirmed')
@section('robots', 'noindex, nofollow')
@section('content')
<div class="container" style="max-width:560px;padding-top:60px;padding-bottom:60px;text-align:center">
    <h1 style="font-size:26px;font-weight:800;letter-spacing:-0.03em">You're confirmed</h1>
    @if ($reward !== '')
        <div class="card card-pad" style="margin-top:20px;font-size:16px;line-height:1.6;white-space:pre-line;overflow-wrap:anywhere">{!! preg_replace('~(https?://[^\s<]+)~', '<a href="$1" rel="noopener">$1</a>', e($reward)) !!}</div>
    @endif
    <a href="{{ route('market.browse') }}" class="btn btn-dark" style="margin-top:22px">Browse the scripts</a>
</div>
@endsection
