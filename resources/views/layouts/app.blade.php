<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @php
        $seoSite = \App\Support\Seo::siteName();
        $seoTitle = trim($__env->yieldContent('title', 'Production-ready PHP &amp; Laravel scripts'));
        $seoDescription = trim($__env->yieldContent('meta_description')) ?: e(\App\Support\Seo::defaultDescription());
        $seoCanonical = trim($__env->yieldContent('canonical')) ?: e(url()->current());
        $seoImage = trim($__env->yieldContent('og_image'));
        $seoVerification = \App\Support\Seo::verificationCode();
    @endphp
    <title>{!! $seoTitle !!} | {{ $seoSite }}</title>
    <meta name="description" content="{!! $seoDescription !!}">
    <link rel="canonical" href="{!! $seoCanonical !!}">
    <meta name="robots" content="{!! trim($__env->yieldContent('robots')) ?: 'index, follow, max-image-preview:large' !!}">
    @if ($seoVerification)<meta name="google-site-verification" content="{{ $seoVerification }}">@endif
    <meta property="og:site_name" content="{{ $seoSite }}">
    <meta property="og:type" content="@yield('og_type', 'website')">
    <meta property="og:title" content="{!! $seoTitle !!}">
    <meta property="og:description" content="{!! $seoDescription !!}">
    <meta property="og:url" content="{!! $seoCanonical !!}">
    @if ($seoImage)
    <meta property="og:image" content="{!! $seoImage !!}">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:image" content="{!! $seoImage !!}">
    @else
    <meta name="twitter:card" content="summary">
    @endif
    <meta name="twitter:title" content="{!! $seoTitle !!}">
    <meta name="twitter:description" content="{!! $seoDescription !!}">
    @stack('jsonld')
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=JetBrains+Mono:wght@400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    <x-favicons />
    @stack('styles')
    <x-analytics />
</head>
<body>

<header class="site-header">
    <div class="site-header-row">
        <a href="{{ route('home') }}" class="brand">
            <span class="dash-logo">F</span>
            <span>
                <span class="brand-name" style="display:block">Forge Market</span>
                <span class="brand-sub">by Forge Studio</span>
            </span>
        </a>
        <input type="checkbox" id="nav-toggle" class="nav-toggle-checkbox">
        <label for="nav-toggle" class="nav-toggle-btn" aria-label="Menu">
            <span></span><span></span><span></span>
        </label>
        <nav class="site-nav">
            <a href="{{ route('home') }}" class="{{ request()->routeIs('home') ? 'is-active' : '' }}">Home</a>
            <a href="{{ route('market.browse') }}" class="{{ request()->routeIs('market.browse') ? 'is-active' : '' }}">Marketplace</a>
            <a href="{{ route('acquisitions.index') }}" class="{{ request()->routeIs('acquisitions.*') ? 'is-active' : '' }}">Projects for sale</a>
            <details class="nav-dropdown">
                <summary>Product</summary>
                <div class="nav-dropdown-menu">
                    @foreach ($navCategories as $category)
                        <a href="{{ route('market.browse', ['category' => $category->slug]) }}">
                            {{ $category->name }} <span>{{ $category->products_count }}</span>
                        </a>
                    @endforeach
                </div>
            </details>
            <a href="{{ route('hire-us') }}" class="{{ request()->routeIs('hire-us*') ? 'is-active' : '' }}">Custom development</a>
            <a href="{{ auth()->check() && auth()->user()->role === 'author' ? route('author.products.create') : route('register', ['role' => 'author']) }}" class="{{ request()->routeIs('author.products.create') ? 'is-active' : '' }}">Submit</a>
            <details class="nav-dropdown">
                <summary class="{{ request()->routeIs('author.*', 'developers.*') ? 'is-active' : '' }}">Developer</summary>
                <div class="nav-dropdown-menu">
                    <a href="{{ auth()->check() && auth()->user()->role === 'author' ? route('author.overview') : route('login', ['role' => 'author']) }}">{{ auth()->check() && auth()->user()->role === 'author' ? 'Developer dashboard' : 'Developer sign in' }}</a>
                    <a href="{{ route('developers.licensing') }}">Licensing guide</a>
                    <a href="{{ route('developers.licensing.client') }}">Download licence client <span>PHP</span></a>
                </div>
            </details>
            <div class="site-nav-auth">
                @auth
                    <a href="{{ match(auth()->user()->role) { 'admin' => route('admin.overview'), 'author' => route('author.overview'), default => route('account.overview') } }}" class="btn btn-outline btn-sm">My account</a>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="btn btn-ghost btn-sm">Sign out</button>
                    </form>
                @else
                    <a href="{{ route('login') }}" class="btn btn-ghost btn-sm">Sign in</a>
                    <a href="{{ route('register') }}" class="btn btn-outline btn-sm">Create account</a>
                @endauth
            </div>
        </nav>
        <div class="site-header-auth">
            @auth
                <a href="{{ match(auth()->user()->role) { 'admin' => route('admin.overview'), 'author' => route('author.overview'), default => route('account.overview') } }}" class="btn btn-outline btn-sm">My account</a>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="btn btn-ghost btn-sm">Sign out</button>
                </form>
            @else
                <a href="{{ route('login') }}" class="btn btn-ghost btn-sm">Sign in</a>
                <a href="{{ route('register') }}" class="btn btn-outline btn-sm">Create account</a>
            @endauth
        </div>
    </div>
</header>

<main>
    @if (session('status'))
        <div class="container" style="padding-top:20px"><div class="alert alert-success">{{ session('status') }}</div></div>
    @endif
    @yield('content')
</main>

<footer class="site-footer">
    <div class="container" style="padding:0">
        <div class="footer-grid">
            <div class="footer-brand">
                <a href="{{ route('home') }}" class="brand">
                    <span class="dash-logo">F</span>
                    <span>
                        <span class="brand-name" style="display:block">Forge Market</span>
                        <span class="brand-sub">by Forge Studio</span>
                    </span>
                </a>
                <p>Production software, vetted and shipped — plus the engineering team behind it, one click away.</p>
            </div>
            <div class="footer-col">
                <div class="footer-col-title">Marketplace</div>
                <a href="{{ route('market.browse') }}">Browse all products</a>
                <a href="{{ route('acquisitions.index') }}">Buy one-time projects</a>
                <a href="{{ route('market.browse') }}">Studio originals</a>
                <a href="{{ route('hire-us') }}">Hire the studio</a>
            </div>
            <div class="footer-col">
                <div class="footer-col-title">Developers</div>
                <a href="{{ route('register', ['role' => 'author']) }}">Sell on Forge Market</a>
                <a href="{{ route('developers.licensing') }}">Licensing integration guide</a>
                <a href="{{ route('developers.licensing.client') }}">Download licence client</a>
            </div>
            <div class="footer-col">
                <div class="footer-col-title">Account</div>
                @auth
                    <a href="{{ match(auth()->user()->role) { 'admin' => route('admin.overview'), 'author' => route('author.overview'), default => route('account.overview') } }}">My account</a>
                @else
                    <a href="{{ route('login') }}">Sign in</a>
                    <a href="{{ route('register') }}">Create account</a>
                    <a href="{{ route('password.request') }}">Forgot password</a>
                @endauth
            </div>
        </div>
        <div class="footer-bottom">
            <span>© {{ now()->year }} Forge Studio. All rights reserved.</span>
            <span>Built with Laravel.</span>
        </div>
    </div>
</footer>

@if ($whatsappNumber = preg_replace('/\D+/', '', (string) config('services.whatsapp.number')))
    <a href="https://wa.me/{{ $whatsappNumber }}"
       class="whatsapp-float"
       target="_blank"
       rel="noopener noreferrer"
       aria-label="Hire me on WhatsApp (opens in a new tab)">
        <svg class="whatsapp-float-icon" viewBox="0 0 32 32" aria-hidden="true" focusable="false">
            <path fill="currentColor" d="M16.04 3C8.86 3 3.03 8.82 3.03 16c0 2.29.6 4.53 1.74 6.5L3 29l6.68-1.75A12.96 12.96 0 0 0 16.04 29C23.2 29 29.04 23.18 29.04 16S23.2 3 16.04 3Zm0 23.78c-1.95 0-3.86-.52-5.53-1.51l-.4-.24-3.96 1.04 1.06-3.86-.26-.4A10.74 10.74 0 0 1 5.27 16c0-5.94 4.83-10.77 10.77-10.77S26.8 10.06 26.8 16s-4.83 10.78-10.76 10.78Zm5.9-8.07c-.32-.16-1.91-.94-2.2-1.05-.3-.11-.51-.16-.73.16-.21.32-.83 1.05-1.02 1.27-.19.21-.37.24-.7.08-.32-.16-1.36-.5-2.59-1.6-.96-.85-1.6-1.9-1.79-2.23-.19-.32-.02-.5.14-.66.15-.14.32-.37.48-.56.16-.19.21-.32.32-.54.11-.21.05-.4-.03-.56-.08-.16-.73-1.75-1-2.4-.26-.63-.53-.54-.73-.55h-.62c-.21 0-.56.08-.86.4-.3.32-1.13 1.1-1.13 2.69 0 1.58 1.16 3.12 1.32 3.33.16.21 2.27 3.47 5.5 4.87.77.33 1.37.53 1.84.68.77.25 1.47.21 2.03.13.62-.09 1.91-.78 2.18-1.53.27-.75.27-1.4.19-1.53-.08-.13-.3-.21-.62-.37Z"/>
        </svg>
        <span class="whatsapp-float-label">Hire me</span>
    </a>
@endif

</body>
</html>
