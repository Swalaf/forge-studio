@props(['product', 'compact' => false])
@if ($product->onSale() && ($endsAt = $product->priceEndsAt()))
    @php
        $left = max(0, (int) now()->diffInSeconds($endsAt, false));
        $next = $product->nextPriceCents();
        $phaseLabel = $product->pricePhase() === 'anchor' ? 'Lowest price' : 'Sale price';
    @endphp
    @if ($compact)
        <span class="sale-countdown-mini" data-countdown="{{ $endsAt->toIso8601String() }}" data-countdown-format="short">
            <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="13" r="8"/><path d="M12 9v4l2 2M9 2h6"/></svg>
            <span data-countdown-text>Ends in {{ $left >= 86400 ? intdiv($left, 86400).'d '.intdiv($left % 86400, 3600).'h' : intdiv($left, 3600).'h '.intdiv($left % 3600, 60).'m' }}</span>
        </span>
    @else
        <div class="sale-countdown" data-countdown="{{ $endsAt->toIso8601String() }}" data-countdown-reload>
            <div class="sale-countdown-label">
                <span class="sale-countdown-dot"></span>
                {{ $phaseLabel }} ends in
            </div>
            <div class="sale-countdown-units" role="timer" aria-live="off">
                @foreach (['d' => 'Days', 'h' => 'Hours', 'm' => 'Mins', 's' => 'Secs'] as $unit => $label)
                    @php $val = match ($unit) { 'd' => intdiv($left, 86400), 'h' => intdiv($left % 86400, 3600), 'm' => intdiv($left % 3600, 60), 's' => $left % 60 }; @endphp
                    <div class="sale-countdown-unit"><strong data-unit="{{ $unit }}">{{ str_pad((string) $val, 2, '0', STR_PAD_LEFT) }}</strong><span>{{ $label }}</span></div>
                @endforeach
            </div>
            @if ($next !== null)
                <div class="sale-countdown-next">Then {{ \App\Models\Product::money($next) }}{{ $next === (int) $product->price_cents ? ' (regular price)' : '' }}</div>
            @endif
        </div>
    @endif

    @once
        @push('scripts')
        <script>
        (function () {
            function pad(n) { return String(n).padStart(2, '0'); }
            function tick() {
                var now = Date.now();
                document.querySelectorAll('[data-countdown]').forEach(function (el) {
                    var left = Math.max(0, Math.floor((new Date(el.getAttribute('data-countdown')).getTime() - now) / 1000));
                    var d = Math.floor(left / 86400), h = Math.floor(left % 86400 / 3600), m = Math.floor(left % 3600 / 60), s = left % 60;
                    if (el.getAttribute('data-countdown-format') === 'short') {
                        var t = el.querySelector('[data-countdown-text]');
                        if (t) t.textContent = left <= 0 ? 'Sale ended' : 'Ends in ' + (d > 0 ? d + 'd ' + h + 'h' : (h > 0 ? h + 'h ' + m + 'm' : m + 'm ' + pad(s) + 's'));
                    } else {
                        [['d', d], ['h', h], ['m', m], ['s', s]].forEach(function (u) { var n = el.querySelector('[data-unit="' + u[0] + '"]'); if (n) n.textContent = pad(u[1]); });
                    }
                    if (left <= 0 && el.hasAttribute('data-countdown-reload') && !el.dataset.reloaded) {
                        el.dataset.reloaded = '1';
                        setTimeout(function () { location.reload(); }, 1500);
                    }
                });
            }
            tick(); setInterval(tick, 1000);
        })();
        </script>
        @endpush
    @endonce
@endif
