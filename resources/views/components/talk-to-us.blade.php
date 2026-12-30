@props(['product' => null])
@php
    $question = 'Hello, I have a question'.($product ? ' about '.$product->title : '').': ';
    $change = 'Hello, I would like '.($product ? $product->title.' changed for me' : 'something customised or built').'. Here is what I need: ';
    $whatsapp = \App\Support\Contact::whatsappUrl($question);
@endphp
<div {{ $attributes->merge(['class' => 'card card-pad talk']) }}>
    <div class="talk-title">Questions, or need it changed?</div>
    <p>{{ $product ? 'If '.$product->title.' is not quite enough, we can add features, your branding or a different payment provider.' : 'If you cannot find the right fit, we can change a script for you or build one from scratch.' }} WhatsApp is the quickest way to reach us.</p>
    @if ($whatsapp)
        <a href="{{ $whatsapp }}" target="_blank" rel="noopener noreferrer" class="btn btn-whatsapp">Ask on WhatsApp</a>
    @endif
    <a href="{{ route('calls.create', array_filter(['script' => $product?->slug])) }}" class="btn btn-outline">Book a free call</a>
    <a href="{{ \App\Support\Contact::whatsappUrl($change) ?? route('hire-us') }}" @if ($whatsapp) target="_blank" rel="noopener noreferrer" @endif class="talk-link">Get a price for custom work</a>
</div>
