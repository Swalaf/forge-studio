<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title', $dashTitle ?? 'Forge Market')</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=JetBrains+Mono:wght@400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ @filemtime(public_path('css/app.css')) }}">
    <x-favicons />
    @stack('styles')
    <x-analytics />
</head>
<body>

<div class="dash">
    <aside class="dash-sidebar" id="dash-sidebar" aria-label="Dashboard menu">
        <div class="dash-sidebar-head">
            <span class="dash-logo">F</span>
            <div style="min-width:0;flex:1">
                <div class="dash-sidebar-title">{{ $dashTitle ?? 'Forge Market' }}</div>
                <div class="dash-sidebar-sub">{{ $dashSub ?? '' }}</div>
            </div>
            <button type="button" class="dash-nav-close" data-dash-nav-close aria-label="Close menu">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>
            </button>
        </div>
        <nav class="dash-nav">
            @foreach ($navGroups as $group)
                <div class="dash-nav-group">
                    @if ($group['group'])
                        <div class="dash-nav-group-label">{{ $group['group'] }}</div>
                    @endif
                    @foreach ($group['items'] as $item)
                        <a href="{{ route($item['route'], $item['query'] ?? []) }}" class="dash-nav-item {{ $item['active'] ? 'is-active' : '' }}">
                            <span class="mark">{{ $item['mark'] }}</span>
                            <span class="label">{{ $item['label'] }}</span>
                            @if ($item['badge'])
                                <span class="badge">{{ $item['badge'] }}</span>
                            @endif
                        </a>
                    @endforeach
                </div>
            @endforeach
        </nav>
        <div class="dash-user">
            <span class="dash-user-avatar">{{ auth()->user()->initials() }}</span>
            <div style="min-width:0">
                <div class="dash-user-name">{{ auth()->user()->name }}</div>
                <div class="dash-user-role">{{ ucfirst(auth()->user()->role) }}</div>
            </div>
        </div>
    </aside>

    <div class="dash-backdrop" data-dash-nav-close aria-hidden="true"></div>

    <main class="dash-main">
        <div class="dash-topbar">
            <button type="button" class="dash-nav-toggle" data-dash-nav-toggle aria-controls="dash-sidebar" aria-expanded="false" aria-label="Open menu">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
            </button>
            <div class="dash-topbar-title">@yield('title', $dashTitle ?? 'Dashboard')</div>
            <div class="dash-search">
                <span>⌕</span>
                <input placeholder="Search…" disabled>
            </div>
            <div style="display:flex;align-items:center;gap:8px;margin-left:auto;flex-wrap:wrap">
                <a href="{{ route('home') }}" class="btn btn-outline btn-sm"><span class="dash-hide-sm">View storefront</span><span class="dash-show-sm">Store</span> ↗</a>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="btn btn-ghost btn-sm">Sign out</button>
                </form>
            </div>
        </div>

        <div class="dash-body">
            @if (session('status'))
                <div class="alert alert-success">{{ session('status') }}</div>
            @endif
            @if ($errors->any())
                <div class="alert alert-error">{{ $errors->first() }}</div>
            @endif
            @yield('content')
        </div>
    </main>
</div>

<script>
(function () {
    var body = document.body, toggle = document.querySelector('[data-dash-nav-toggle]'), sidebar = document.getElementById('dash-sidebar');
    if (!toggle || !sidebar) return;
    var mq = window.matchMedia('(max-width: 960px)');
    function setOpen(open) {
        body.classList.toggle('dash-nav-open', open);
        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (open) { var first = sidebar.querySelector('.dash-nav-item.is-active') || sidebar.querySelector('a, button'); if (first) first.focus({ preventScroll: true }); }
        else if (document.activeElement && sidebar.contains(document.activeElement)) { toggle.focus({ preventScroll: true }); }
    }
    toggle.addEventListener('click', function () { setOpen(!body.classList.contains('dash-nav-open')); });
    document.querySelectorAll('[data-dash-nav-close]').forEach(function (el) { el.addEventListener('click', function () { setOpen(false); }); });
    sidebar.addEventListener('click', function (e) { if (e.target.closest('a') && mq.matches) setOpen(false); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && body.classList.contains('dash-nav-open')) setOpen(false); });
    (mq.addEventListener ? mq.addEventListener('change', function (e) { if (!e.matches) setOpen(false); }) : mq.addListener(function (e) { if (!e.matches) setOpen(false); }));
})();
</script>
@stack('scripts')
</body>
</html>
