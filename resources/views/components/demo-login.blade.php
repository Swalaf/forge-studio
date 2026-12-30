@props(['product'])
@if ($product->demo_credentials)
    @php $login = $product->demoLogin(); @endphp
    <div {{ $attributes->merge(['class' => 'demo-login']) }}>
        <div class="demo-login-title">Demo login</div>
        @foreach ($login ? ['Email' => $login['email'], 'Password' => $login['password']] : ['' => trim($product->demo_credentials)] as $label => $value)
            <div class="demo-login-row">
                @if ($label)<span>{{ $label }}</span>@endif
                <code class="mono">{{ $value }}</code>
                <button type="button" class="btn btn-outline btn-sm" data-copy aria-label="Copy {{ $label ? strtolower($label) : 'demo login' }}">Copy</button>
            </div>
        @endforeach
    </div>
    @once
        @push('scripts')
        <script>
        document.addEventListener('click', function (e) {
            var button = e.target.closest('[data-copy]');
            if (!button) return;
            var text = button.parentNode.querySelector('code').textContent.trim();
            var done = function () { button.textContent = 'Copied'; setTimeout(function () { button.textContent = 'Copy'; }, 1500); };
            if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(text).then(done); return; }
            var area = document.createElement('textarea'); area.value = text; document.body.appendChild(area); area.select();
            try { document.execCommand('copy'); done(); } catch (err) {}
            area.remove();
        });
        </script>
        @endpush
    @endonce
@endif
