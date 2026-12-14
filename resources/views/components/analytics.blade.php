@if (\App\Support\Analytics::shouldTrack())
    @php $gaId = \App\Support\Analytics::measurementId(); @endphp
    <script async src="https://www.googletagmanager.com/gtag/js?id={{ $gaId }}"></script>
    <script>
        window.dataLayer = window.dataLayer || [];
        function gtag(){dataLayer.push(arguments);}
        gtag('js', new Date());
        gtag('config', @json($gaId));
    </script>
    @stack('analytics')
@endif
