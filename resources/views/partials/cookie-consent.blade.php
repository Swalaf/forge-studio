{{-- Cookie choice. Declining keeps the site fully working: Google Analytics stays
     cookieless and the traffic source is forgotten when the session ends. --}}
<style>
    .cc-box{position:fixed;left:20px;bottom:20px;z-index:2147482000;width:380px;max-width:calc(100vw - 40px);padding:16px 18px;border-radius:16px;background:#fff;color:#0B0F19;border:1px solid var(--border);box-shadow:0 14px 40px rgba(11,15,25,.18);font-size:13px;line-height:1.55}
    .cc-box[hidden]{display:none}
    .cc-actions{display:flex;gap:8px;margin-top:12px}
    .cc-actions .btn{flex:1}
    @media (max-width:620px){.cc-box{left:14px;bottom:78px;max-width:calc(100vw - 28px)}}
    @media print{.cc-box{display:none}}
</style>
<div class="cc-box" id="cookie-consent" role="region" aria-label="Cookie choice" @if (request()->hasCookie(\App\Support\TrafficSource::CONSENT_COOKIE)) hidden @endif>
    We'd like to use cookies to see which pages and links bring people here. Sign-in and checkout work either way.
    <div class="cc-actions">
        <button type="button" class="btn btn-outline btn-sm" data-consent="denied">Decline</button>
        <button type="button" class="btn btn-dark btn-sm" data-consent="granted">Accept</button>
    </div>
</div>
<script>
(function () {
    var box = document.getElementById('cookie-consent');
    document.querySelectorAll('[data-consent]').forEach(function (button) {
        button.addEventListener('click', function () {
            var choice = button.getAttribute('data-consent');
            document.cookie = @json(\App\Support\TrafficSource::CONSENT_COOKIE) + '=' + choice + ';path=/;max-age=15552000;samesite=lax' + (location.protocol === 'https:' ? ';secure' : '');
            if (typeof gtag === 'function') { gtag('consent', 'update', { analytics_storage: choice }); }
            box.hidden = true;
        });
    });
    document.querySelectorAll('[data-consent-open]').forEach(function (button) {
        button.addEventListener('click', function () { box.hidden = false; box.querySelector('button').focus(); });
    });
})();
</script>
