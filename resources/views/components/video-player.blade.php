@props(['video'])
{{-- YouTube loads only after a click, so it sets no cookies before that. --}}
<button type="button" data-video="{{ $video->youtube_id }}" aria-label="Play video: {{ $video->title }}" style="display:block;position:relative;width:100%;aspect-ratio:16/9;border:0;padding:0;border-radius:14px;overflow:hidden;background:#0B0F19;cursor:pointer">
    <img src="{{ $video->thumbnailUrl() }}" alt="" loading="lazy" referrerpolicy="no-referrer" onerror="this.remove()" style="width:100%;height:100%;object-fit:cover;opacity:.8">
    <span style="position:absolute;inset:0;display:grid;place-items:center"><span style="width:68px;height:68px;border-radius:50%;background:#fff;display:grid;place-items:center"><svg width="24" height="24" viewBox="0 0 24 24" fill="#0B0F19" aria-hidden="true"><path d="M7 4v16l14-8z"/></svg></span></span>
    <span style="position:absolute;left:0;right:0;bottom:0;padding:28px 18px 14px;background:linear-gradient(transparent,rgba(11,15,25,.85));color:#fff;text-align:left;font-size:14.5px;font-weight:650">{{ $video->title }}</span>
</button>
@once
    @push('scripts')
    <script>
    document.querySelectorAll('[data-video]').forEach(function (button) {
        button.addEventListener('click', function () {
            var frame = document.createElement('iframe');
            frame.src = 'https://www.youtube-nocookie.com/embed/' + encodeURIComponent(button.dataset.video) + '?autoplay=1&rel=0';
            frame.title = button.getAttribute('aria-label');
            frame.allow = 'autoplay; encrypted-media; picture-in-picture; fullscreen';
            frame.referrerPolicy = 'strict-origin-when-cross-origin';
            frame.style.cssText = 'display:block;width:100%;aspect-ratio:16/9;border:0;border-radius:14px';
            button.replaceWith(frame);
        });
    });
    </script>
    @endpush
@endonce
@if ($video->published_at)
@push('jsonld')
<script type="application/ld+json">{!! json_encode(['@context' => 'https://schema.org', '@type' => 'VideoObject', 'name' => $video->title, 'description' => \App\Support\Seo::describe($video->description, $video->title), 'thumbnailUrl' => $video->thumbnailUrl(), 'uploadDate' => $video->published_at->toAtomString(), 'embedUrl' => 'https://www.youtube.com/embed/'.$video->youtube_id], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
@endpush
@endif
