<div class="card listing-form licensing-details">
    <div class="listing-section-head">
        <div>
            <div class="eyebrow eyebrow-accent">Licensing</div>
            <h2>Connect your script to Forge licensing</h2>
            <p>Put these values in <code>ForgeLicenseClient</code> inside your script. The slug never changes, so you can add it before your first release.</p>
        </div>
    </div>

    <div class="licensing-row">
        <span class="licensing-label">Product slug</span>
        <code class="licensing-value" id="lic-slug-{{ $product->id }}">{{ $product->slug }}</code>
        <button type="button" class="btn btn-outline btn-sm" data-copy="lic-slug-{{ $product->id }}">Copy</button>
    </div>
    <div class="licensing-row">
        <span class="licensing-label">Server URL</span>
        <code class="licensing-value" id="lic-server-{{ $product->id }}">{{ $serverUrl }}</code>
        <button type="button" class="btn btn-outline btn-sm" data-copy="lic-server-{{ $product->id }}">Copy</button>
    </div>
    <div class="licensing-row">
        <span class="licensing-label">Public key</span>
        @if ($publicKey)
            <code class="licensing-value" id="lic-key-{{ $product->id }}">{{ $publicKey }}</code>
            <button type="button" class="btn btn-outline btn-sm" data-copy="lic-key-{{ $product->id }}">Copy</button>
        @else
            <span class="licensing-value" style="color:var(--muted)">Not set up yet. The site owner must run <code>php artisan license:keygen</code> before licences can be activated.</span>
        @endif
    </div>

    <div class="field">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:10px">
            <span class="licensing-label">Ready-to-paste setup</span>
            <button type="button" class="btn btn-outline btn-sm" data-copy="lic-snippet-{{ $product->id }}">Copy code</button>
        </div>
        <pre class="licensing-snippet"><code id="lic-snippet-{{ $product->id }}">{{ $snippet() }}</code></pre>
    </div>

    <div style="display:flex;gap:10px;flex-wrap:wrap">
        <a href="{{ route('developers.licensing.client') }}" class="btn btn-dark btn-sm">Download ForgeLicenseClient.php</a>
        <a href="{{ route('developers.licensing') }}" class="btn btn-ghost btn-sm" target="_blank" rel="noopener">Read the integration guide</a>
    </div>
</div>

@once
<style>
    .licensing-row { display: grid; grid-template-columns: 120px minmax(0, 1fr) auto; gap: 12px; align-items: center; }
    .licensing-label { font-size: 12px; font-weight: 650; color: #39404F; }
    .licensing-value { font-family: var(--font-mono); font-size: 13px; background: var(--border-soft); border-radius: 8px; padding: 8px 10px; overflow-wrap: anywhere; }
    .licensing-snippet { background: #0B0F19; color: #E6E8EE; border-radius: 12px; padding: 14px 16px; overflow-x: auto; font-size: 12.5px; line-height: 1.6; margin: 0; }
    .licensing-snippet code { font-family: var(--font-mono); }
    .licensing-details p code { font-family: var(--font-mono); font-size: 0.9em; }
    @media (max-width: 620px) { .licensing-row { grid-template-columns: 1fr auto; } .licensing-label { grid-column: 1 / -1; } }
</style>
<script>
    document.addEventListener('click', function (event) {
        var button = event.target.closest('[data-copy]');
        if (!button) return;
        var source = document.getElementById(button.getAttribute('data-copy'));
        if (!source) return;
        var text = source.textContent.trim();
        var done = function () {
            var label = button.textContent;
            button.textContent = 'Copied';
            setTimeout(function () { button.textContent = label; }, 1500);
        };
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(text).then(done);
            return;
        }
        var area = document.createElement('textarea');
        area.value = text;
        area.style.position = 'fixed';
        area.style.opacity = '0';
        document.body.appendChild(area);
        area.select();
        try { document.execCommand('copy'); done(); } catch (e) {}
        document.body.removeChild(area);
    });
</script>
@endonce
