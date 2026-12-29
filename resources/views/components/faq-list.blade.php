@props(['faqs'])
@if ($faqs)
    <h2 style="font-size:25px;letter-spacing:-0.03em;margin:40px 0 14px">Common questions</h2>
    <div class="card">
        @foreach ($faqs as $faq)
            <div style="padding:18px 20px;{{ $loop->last ? '' : 'border-bottom:1px solid var(--border-soft)' }}">
                <h3 style="font-size:16px;font-weight:700;margin-bottom:6px">{{ $faq['question'] }}</h3>
                <p style="font-size:15px;line-height:1.65;color:#4A5262">{{ $faq['answer'] }}</p>
            </div>
        @endforeach
    </div>
    @push('jsonld')
    <script type="application/ld+json">{!! json_encode(['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => array_map(fn ($faq) => ['@type' => 'Question', 'name' => $faq['question'], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $faq['answer']]], $faqs)], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
    @endpush
@endif
