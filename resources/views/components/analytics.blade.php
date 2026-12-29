@if (\App\Support\Analytics::shouldTrack())
    @php
        $gaId = \App\Support\Analytics::measurementId();
        $gaConsent = \App\Support\TrafficSource::hasConsent(request()) ? 'granted' : 'denied';
    @endphp
    <script async src="https://www.googletagmanager.com/gtag/js?id={{ $gaId }}"></script>
    <script>
        window.dataLayer = window.dataLayer || [];
        function gtag(){dataLayer.push(arguments);}
        gtag('consent', 'default', { ad_storage: 'denied', ad_user_data: 'denied', ad_personalization: 'denied', analytics_storage: @json($gaConsent) });
        gtag('js', new Date());
        gtag('config', @json($gaId));
    </script>
    @if ($gaEvent = session('ga_event'))
        <script>gtag('event', @json($gaEvent[0]), @json($gaEvent[1]));</script>
    @endif
    @stack('analytics')
@endif
