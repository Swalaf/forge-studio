{{-- Email offer. Slides in once the cookie question is answered: when the mouse
     leaves the page on a computer, or after 45 seconds. Closing it hides it for 30 days. --}}
@if (\App\Support\LeadOffer::isEnabled() && auth()->guest() && ! request()->routeIs('login', 'register', 'password.*', 'subscribe.*', 'unsubscribe', '*.checkout*', 'checkout.*'))
<style>
    .lo-box{position:fixed;left:20px;bottom:20px;z-index:2147481000;width:380px;max-width:calc(100vw - 40px);padding:20px;border-radius:18px;background:#fff;color:#0B0F19;border:1px solid var(--border);box-shadow:0 18px 50px rgba(11,15,25,.22)}
    .lo-box[hidden]{display:none}
    .lo-close{position:absolute;right:8px;top:8px;width:36px;height:36px;border:0;background:none;font-size:20px;line-height:1;color:var(--muted);cursor:pointer;border-radius:10px}
    .lo-close:hover{background:var(--border-soft)}
    .lo-form{display:flex;gap:8px;margin-top:14px;flex-wrap:wrap}
    .lo-form input[type=email]{flex:1 1 180px;min-width:0;height:44px;border:1px solid #DCDFE7;border-radius:11px;padding:0 13px;font:inherit;font-size:16px}
    @media (max-width:620px){.lo-box{left:14px;bottom:78px;max-width:calc(100vw - 28px)}}
    @media print{.lo-box{display:none}}
</style>
<div class="lo-box" id="lead-offer" role="dialog" aria-labelledby="lead-offer-title" hidden>
    <button type="button" class="lo-close" aria-label="Close">×</button>
    <div id="lead-offer-title" style="font-size:18px;font-weight:780;letter-spacing:-0.02em;line-height:1.3;padding-right:30px">{{ \App\Support\LeadOffer::get('lead_offer_title') }}</div>
    @if (\App\Support\LeadOffer::get('lead_offer_text') !== '')
        <p style="margin-top:8px;font-size:14px;line-height:1.55;color:#4A5262">{{ \App\Support\LeadOffer::get('lead_offer_text') }}</p>
    @endif
    <form class="lo-form" method="POST" action="{{ route('subscribe.store') }}">
        @csrf
        <input type="email" name="email" required maxlength="255" placeholder="you@example.com" aria-label="Your email" autocomplete="email">
        <input type="text" name="website" tabindex="-1" autocomplete="off" aria-hidden="true" style="position:absolute;left:-9999px">
        <button type="submit" class="btn btn-dark" style="height:44px">Send it to me</button>
    </form>
    <p id="lead-offer-note" role="status" style="margin-top:10px;font-size:12px;line-height:1.5;color:var(--muted)">You'll also get occasional tips and offers. Unsubscribe any time.</p>
</div>
<script>
(function () {
    var box = document.getElementById('lead-offer'), form = box.querySelector('form'), note = document.getElementById('lead-offer-note'), KEY = 'forge_offer_hidden_until', shown = false;
    function hiddenUntil() { try { return parseInt(localStorage.getItem(KEY), 10) || 0; } catch (e) { return 0; } }
    function snooze(days) { try { localStorage.setItem(KEY, Date.now() + days * 864e5); } catch (e) {} }
    function show() {
        var cookies = document.getElementById('cookie-consent');
        if (shown || (cookies && !cookies.hidden) || hiddenUntil() > Date.now()) return;
        shown = true; box.hidden = false;
    }
    function close() { box.hidden = true; snooze(30); }
    if (hiddenUntil() > Date.now()) return;
    document.addEventListener('mouseout', function (e) { if (!e.relatedTarget && e.clientY <= 0) show(); });
    setInterval(function () { if (performance.now() > 45000) show(); }, 5000);
    box.querySelector('.lo-close').addEventListener('click', close);
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !box.hidden) close(); });
    form.addEventListener('submit', function (e) {
        e.preventDefault();
        var button = form.querySelector('button'); button.disabled = true;
        fetch(form.action, { method: 'POST', headers: { 'Accept': 'application/json' }, body: new FormData(form) }).then(function (r) {
            return r.json().then(function (data) {
                note.textContent = r.status === 429 ? 'Too many tries. Please wait a minute.' : (data.message || 'That did not work. Please try again.');
                note.style.color = r.ok ? 'var(--ok-text)' : 'var(--bad-text)';
                if (r.ok) { form.hidden = true; form.style.display = 'none'; snooze(365); if (typeof gtag === 'function') gtag('event', 'generate_lead', { lead_type: 'offer' }); }
            });
        }).catch(function () { note.textContent = 'That did not work. Please try again.'; note.style.color = 'var(--bad-text)'; })
          .finally(function () { button.disabled = false; });
    });
})();
</script>
@endif
