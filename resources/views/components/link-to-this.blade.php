@props(['title', 'url'])
@php $snippet = '<a href="'.e($url).'">'.e($title).'</a>'; @endphp
<details class="card card-pad" style="margin-top:28px">
    <summary style="cursor:pointer;font-weight:700;font-size:14.5px">Link to this page</summary>
    <p style="font-size:13.5px;color:var(--muted);margin:10px 0">Useful to your readers? Paste this into your page.</p>
    <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
        <code class="mono" data-copy-source style="flex:1 1 240px;min-width:0;overflow-wrap:anywhere;background:var(--border-soft);border-radius:8px;padding:9px 11px;font-size:12.5px">{{ $snippet }}</code>
        <button type="button" class="btn btn-outline btn-sm" data-copy>Copy</button>
    </div>
</details>
@once
    @push('scripts')
    <script>
    document.querySelectorAll('[data-copy]').forEach(function (button) {
        button.addEventListener('click', function () {
            var source = button.parentNode.querySelector('[data-copy-source]');
            var done = function () { button.textContent = 'Copied'; setTimeout(function () { button.textContent = 'Copy'; }, 1500); };
            if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(source.textContent).then(done); return; }
            var range = document.createRange(); range.selectNodeContents(source);
            var selection = window.getSelection(); selection.removeAllRanges(); selection.addRange(range);
            if (document.execCommand('copy')) { done(); }
        });
    });
    </script>
    @endpush
@endonce
