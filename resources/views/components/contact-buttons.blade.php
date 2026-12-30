{{-- WhatsApp and call booking side by side, for dark backgrounds. --}}
@props(['message', 'topic' => null])
<div {{ $attributes->merge(['style' => 'display:flex;flex-wrap:wrap;gap:10px']) }}>
    @if ($whatsapp = \App\Support\Contact::whatsappUrl($message))
        <a href="{{ $whatsapp }}" target="_blank" rel="noopener noreferrer" class="btn btn-whatsapp">Message us on WhatsApp</a>
    @endif
    <a href="{{ route('calls.create', array_filter(['topic' => $topic])) }}" class="btn btn-on-dark">Book a free call</a>
</div>
