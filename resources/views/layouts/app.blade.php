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
        $seoBing = \App\Support\Seo::bingVerificationCode();
    @endphp
    <title>{!! $seoTitle !!} | {{ $seoSite }}</title>
    <meta name="description" content="{!! $seoDescription !!}">
    <link rel="canonical" href="{!! $seoCanonical !!}">
    <meta name="robots" content="{!! trim($__env->yieldContent('robots')) ?: 'index, follow, max-image-preview:large' !!}">
    @if ($seoVerification)<meta name="google-site-verification" content="{{ $seoVerification }}">@endif
    @if ($seoBing)<meta name="msvalidate.01" content="{{ $seoBing }}">@endif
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
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ @filemtime(public_path('css/app.css')) }}">
    <x-favicons />
    @stack('styles')
    <x-analytics />
</head>
<body>

@if ($siteOffer && ! request()->routeIs('login', 'register', 'password.*', 'checkout.*', 'bundles.checkout*', 'subscribe.*', 'unsubscribe'))
    <div class="offer-bar"><strong>{{ $siteOffer->label() }}{{ $siteOffer->first_purchase_only ? ' your first script' : ' every script' }}</strong> with code <strong class="mono">{{ $siteOffer->code }}</strong>{{ $siteOffer->ends_at ? ' until '.$siteOffer->ends_at->format('j M Y, H:i').' UTC' : '' }}. We add it for you at checkout. <a href="{{ route('market.browse') }}">Browse scripts</a></div>
@endif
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
            <a href="{{ route('demos') }}" class="{{ request()->routeIs('demos') ? 'is-active' : '' }}">Live demos</a>
            <a href="{{ route('acquisitions.index') }}" class="{{ request()->routeIs('acquisitions.*') ? 'is-active' : '' }}">Projects for sale</a>
            @if ($navCategories->count() > 1)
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
            @endif
            <a href="{{ route('hire-us') }}" class="{{ request()->routeIs('hire-us*') ? 'is-active' : '' }}">Custom development</a>
            <a href="{{ route('calls.create') }}" class="{{ request()->routeIs('calls.*') ? 'is-active' : '' }}">Book a call</a>
            <details class="nav-dropdown">
                <summary class="{{ request()->routeIs('author.*', 'developers.*') ? 'is-active' : '' }}">Developer</summary>
                <div class="nav-dropdown-menu">
                    <a href="{{ auth()->check() && auth()->user()->role === 'author' ? route('author.overview') : route('login', ['role' => 'author']) }}">{{ auth()->check() && auth()->user()->role === 'author' ? 'Developer dashboard' : 'Developer sign in' }}</a>
                    <a href="{{ auth()->check() && auth()->user()->role === 'author' ? route('author.products.create') : route('register', ['role' => 'author']) }}">Submit a product</a>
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
                <p>Software you buy once and run yourself, for buyers in every country. The team that builds it is one message away.</p>
            </div>
            <div class="footer-col">
                <div class="footer-col-title">Marketplace</div>
                <a href="{{ route('market.browse') }}">Browse all products</a>
                <a href="{{ route('demos') }}">Live demos</a>
                <a href="{{ route('bundles.index') }}">Bundles</a>
                <a href="{{ route('acquisitions.index') }}">Buy one-time projects</a>
                <a href="{{ route('market.browse') }}">Studio originals</a>
                <a href="{{ route('hire-us') }}">Hire the studio</a>
                <a href="{{ route('calls.create') }}">Book a free call</a>
            </div>
            <div class="footer-col">
                <div class="footer-col-title">Developers</div>
                <a href="{{ route('register', ['role' => 'author']) }}">Sell on Forge Market</a>
                <a href="{{ route('developers.licensing') }}">Licensing integration guide</a>
                <a href="{{ route('developers.licensing.client') }}">Download licence client</a>
            </div>
            <div class="footer-col">
                <div class="footer-col-title">Resources</div>
                <a href="{{ route('tools.index') }}">Free tools</a>
                <a href="{{ route('blog.index') }}">Blog</a>
                <a href="{{ route('compare.index') }}">Comparisons</a>
                <a href="{{ route('partners') }}">Partner programme</a>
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
            <span>@foreach (\App\Models\LegalPage::published() as $legalSlug => $legalTitle)<a href="{{ route('legal.show', $legalSlug) }}" style="color:inherit">{{ $legalTitle }}</a> · @endforeach<button type="button" data-consent-open style="background:none;border:0;padding:0;font:inherit;color:inherit;text-decoration:underline;cursor:pointer">Cookie settings</button> · Built with Laravel.</span>
        </div>
        <p class="sm-credit" style="margin:12px 0 0;padding:0;text-align:center;font-size:13px;line-height:1.6">Built by <a style="display:inline;margin:0;padding:0;color:inherit;text-decoration:underline" href="https://swiftmynd.top" target="_blank" rel="noopener">Swiftmynd Technologies Ltd</a> · <a style="display:inline;margin:0;padding:0;color:inherit;text-decoration:underline" href="https://play.google.com/store/apps/developer?id=Deepmynd+Technologies+Ltd" target="_blank" rel="noopener">Apps</a> · <a style="display:inline;margin:0;padding:0;color:inherit;text-decoration:underline" href="https://wa.me/2347011401387" target="_blank" rel="noopener">Hire me</a></p>
    </div>
</footer>

@include('partials.whatsapp-float')
@include('partials.cookie-consent')
@include('partials.lead-offer')

@stack('scripts')
</body>
</html>
