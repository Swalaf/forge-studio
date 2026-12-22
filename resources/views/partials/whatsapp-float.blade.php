{{-- Floating WhatsApp click-to-chat bubble. Styles are inline and the icon is
     hard-sized so the button stays small even if app.css is stale or cached. --}}
@if ($whatsappNumber = \App\Support\Contact::whatsappNumber())
@php
    $waTopic = trim(html_entity_decode($__env->yieldContent('whatsapp_topic'), ENT_QUOTES));
    $waText = 'Hello '.\App\Support\Seo::siteName().', '.($waTopic !== '' ? 'I have an enquiry about '.$waTopic.'.' : 'I have an enquiry.');
@endphp
<style>
    .wa-chat{position:fixed;right:20px;bottom:20px;z-index:2147483000;width:56px;height:56px;max-width:56px;max-height:56px;margin:0;padding:0;display:flex;align-items:center;justify-content:center;border-radius:50%;background:#25D366;color:#fff;text-decoration:none;box-shadow:0 6px 18px rgba(0,0,0,.22);transition:transform .15s ease,background-color .15s ease;box-sizing:border-box}
    .wa-chat:hover{background:#1EBE5A;transform:scale(1.06)}
    .wa-chat:focus-visible{outline:3px solid #0B0F19;outline-offset:3px}
    .wa-chat svg{display:block;width:30px;height:30px;flex:none}
    .wa-chat-tip{position:absolute;right:66px;top:50%;transform:translateY(-50%);white-space:nowrap;padding:6px 10px;border-radius:8px;background:#0B0F19;color:#fff;font:600 13px/1.2 'Plus Jakarta Sans',Helvetica,Arial,sans-serif;opacity:0;pointer-events:none;transition:opacity .15s ease}
    .wa-chat:hover .wa-chat-tip,.wa-chat:focus-visible .wa-chat-tip{opacity:1}
    @media (max-width:620px){.wa-chat{right:14px;bottom:14px;width:52px;height:52px}.wa-chat svg{width:28px;height:28px}.wa-chat-tip{display:none}}
    @media (prefers-reduced-motion:reduce){.wa-chat{transition:none}.wa-chat:hover{transform:none}}
    @media print{.wa-chat{display:none}}
</style>
<a href="https://wa.me/{{ $whatsappNumber }}?text={{ rawurlencode($waText) }}"
   class="wa-chat"
   target="_blank"
   rel="noopener noreferrer"
   aria-label="Chat with us on WhatsApp (opens in a new tab)"
   title="Chat with us on WhatsApp">
    <svg width="30" height="30" viewBox="0 0 32 32" aria-hidden="true" focusable="false"><path fill="currentColor" d="M16.04 3C8.86 3 3.03 8.82 3.03 16c0 2.29.6 4.53 1.74 6.5L3 29l6.68-1.75A12.96 12.96 0 0 0 16.04 29C23.2 29 29.04 23.18 29.04 16S23.2 3 16.04 3Zm0 23.78c-1.95 0-3.86-.52-5.53-1.51l-.4-.24-3.96 1.04 1.06-3.86-.26-.4A10.74 10.74 0 0 1 5.27 16c0-5.94 4.83-10.77 10.77-10.77S26.8 10.06 26.8 16s-4.83 10.78-10.76 10.78Zm5.9-8.07c-.32-.16-1.91-.94-2.2-1.05-.3-.11-.51-.16-.73.16-.21.32-.83 1.05-1.02 1.27-.19.21-.37.24-.7.08-.32-.16-1.36-.5-2.59-1.6-.96-.85-1.6-1.9-1.79-2.23-.19-.32-.02-.5.14-.66.15-.14.32-.37.48-.56.16-.19.21-.32.32-.54.11-.21.05-.4-.03-.56-.08-.16-.73-1.75-1-2.4-.26-.63-.53-.54-.73-.55h-.62c-.21 0-.56.08-.86.4-.3.32-1.13 1.1-1.13 2.69 0 1.58 1.16 3.12 1.32 3.33.16.21 2.27 3.47 5.5 4.87.77.33 1.37.53 1.84.68.77.25 1.47.21 2.03.13.62-.09 1.91-.78 2.18-1.53.27-.75.27-1.4.19-1.53-.08-.13-.3-.21-.62-.37Z"/></svg>
    <span class="wa-chat-tip" aria-hidden="true">Any questions? Chat with us</span>
</a>
@endif
