/* Reviews: filters, load more, helpful votes, reports, the review form and the
   homepage carousel. Pages work without it; this only makes them nicer. */
(function () {
    'use strict';
    var token = document.currentScript.dataset.token;
    var post = function (url, body) {
        return fetch(url, { method: 'POST', body: body, credentials: 'same-origin', headers: { 'X-CSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' } })
            .then(function (response) { return response.json().catch(function () { return {}; }).then(function (data) { return { ok: response.ok, status: response.status, data: data }; }); });
    };
    var problem = function (result) {
        if (result.status === 419) return 'This page was open for too long. Reload it and try again.';
        if (result.status === 429) return 'That was a lot in a short time. Please wait a minute and try again.';
        if (result.status === 413) return 'Those pictures are too large together. Try fewer or smaller ones.';
        var errors = result.data.errors ? Object.values(result.data.errors)[0] : null;
        return (errors && errors[0]) || result.data.message || 'Something went wrong. Please try again.';
    };

    document.addEventListener('click', function (event) {
        var open = event.target.closest('[data-open]');
        if (open) { document.getElementById(open.dataset.open).showModal(); return; }
        if (event.target.closest('[data-close]') || event.target.matches('dialog.review-dialog')) { event.target.closest('dialog').close(); return; }

        var helpful = event.target.closest('[data-helpful]');
        if (helpful) {
            helpful.disabled = true;
            post(helpful.dataset.helpful, new FormData()).then(function (result) {
                if (!result.ok) { helpful.title = problem(result); return; }
                helpful.setAttribute('aria-pressed', result.data.voted ? 'true' : 'false');
                helpful.querySelector('[data-count]').textContent = result.data.count ? ' (' + result.data.count + ')' : '';
            }).finally(function () { helpful.disabled = false; });
            return;
        }

        var report = event.target.closest('[data-report]');
        if (report) {
            var form = document.querySelector('[data-report-form]');
            form.reset(); form.action = report.dataset.report; form.querySelector('[data-report-note]').textContent = ''; form.querySelector('button').hidden = false;
            document.getElementById('review-report').showModal();
        }
    });

    var reportForm = document.querySelector('[data-report-form]');
    if (reportForm) {
        reportForm.addEventListener('submit', function (event) {
            event.preventDefault();
            var button = reportForm.querySelector('button'); button.disabled = true;
            post(reportForm.action, new FormData(reportForm)).then(function (result) {
                reportForm.querySelector('[data-report-note]').textContent = result.ok ? result.data.message : problem(result);
                button.hidden = result.ok;
            }).finally(function () { button.disabled = false; });
        });
    }

    var now = document.querySelector('dialog[data-open-now]');
    if (!now && location.hash === '#write-review') now = document.getElementById('review-dialog') || document.getElementById('review-how');
    if (now) now.showModal();

    document.querySelectorAll('[data-review-form]').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            event.preventDefault();
            var button = form.querySelector('button[type=submit]'), errors = form.querySelector('.review-form-errors');
            button.disabled = true; errors.hidden = true;
            post(form.action, new FormData(form)).then(function (result) {
                if (!result.ok) { errors.textContent = problem(result); errors.hidden = false; button.disabled = false; return; }
                var done = document.createElement('div'); done.className = 'review-done'; done.tabIndex = -1;
                done.innerHTML = '<svg viewBox="0 0 48 48" width="56" height="56" aria-hidden="true"><circle cx="24" cy="24" r="22"/><path d="M15 24.500l6.500 6.500L34 18"/></svg>';
                var text = document.createElement('p'); text.textContent = result.data.message; done.appendChild(text);
                form.replaceWith(done); done.focus();
            }, function () { errors.textContent = 'You seem to be offline. Please try again.'; errors.hidden = false; button.disabled = false; });
        });
    });

    var list = document.querySelector('[data-review-list]'), filters = document.querySelector('[data-review-filters]');
    if (list && filters) {
        var current = 0;
        var skeleton = '<div class="review-card review-skeleton" aria-hidden="true"><i></i><i></i><i></i></div>';
        var load = function (url, append) {
            var mine = ++current;
            if (append) { append.outerHTML = '<div data-loading>' + skeleton + '</div>'; } else { list.innerHTML = skeleton + skeleton; }
            list.setAttribute('aria-busy', 'true');
            fetch(url, { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                .then(function (response) { if (!response.ok) throw new Error(); return response.text(); })
                .catch(function () { return '<div class="review-empty"><strong>The reviews could not be loaded.</strong><span>Check your connection and choose a filter again.</span></div>'; })
                .then(function (html) {
                    if (mine !== current) return;
                    var loading = list.querySelector('[data-loading]');
                    if (loading) { loading.insertAdjacentHTML('beforebegin', html); loading.remove(); } else { list.innerHTML = html; }
                    list.removeAttribute('aria-busy');
                });
        };
        var apply = function () {
            var query = new URLSearchParams(new FormData(filters));
            Array.from(query.entries()).forEach(function (pair) { if (!pair[1]) query.delete(pair[0]); });
            load(list.dataset.url + '?' + query.toString());
        };
        filters.addEventListener('change', apply);
        filters.addEventListener('submit', function (event) { event.preventDefault(); apply(); });
        document.querySelectorAll('[data-star]').forEach(function (bar) {
            bar.addEventListener('click', function () { filters.elements.stars.value = filters.elements.stars.value === bar.dataset.star ? '' : bar.dataset.star; apply(); });
        });
        list.addEventListener('click', function (event) {
            var more = event.target.closest('[data-more]');
            if (more) { event.preventDefault(); load(more.href, more); }
        });
    }

    document.querySelectorAll('[data-carousel]').forEach(function (box) {
        var track = box.querySelector('[data-track]'), pause = box.querySelector('[data-pause]');
        var paused = window.matchMedia('(prefers-reduced-motion: reduce)').matches, resting = false;
        var step = function (direction) {
            var width = track.firstElementChild.getBoundingClientRect().width + 18, end = track.scrollWidth - track.clientWidth;
            var next = track.scrollLeft + direction * width;
            if (direction > 0 && track.scrollLeft >= end - 4) next = 0;
            if (direction < 0 && track.scrollLeft <= 4) next = end;
            track.scrollTo({ left: next, behavior: paused && direction === 0 ? 'auto' : 'smooth' });
        };
        var show = function () { pause.textContent = paused ? 'Play' : 'Pause'; pause.setAttribute('aria-label', paused ? 'Start moving through reviews' : 'Stop moving through reviews'); };
        var fits = function () { box.classList.toggle('fits', track.scrollWidth <= track.clientWidth + 4); };
        box.querySelector('[data-prev]').addEventListener('click', function () { step(-1); });
        box.querySelector('[data-next]').addEventListener('click', function () { step(1); });
        pause.addEventListener('click', function () { paused = !paused; show(); });
        ['mouseenter', 'focusin', 'touchstart'].forEach(function (name) { box.addEventListener(name, function () { resting = true; }, { passive: true }); });
        ['mouseleave', 'focusout', 'touchend'].forEach(function (name) { box.addEventListener(name, function () { resting = false; }, { passive: true }); });
        setInterval(function () { if (!paused && !resting && !document.hidden && !box.classList.contains('fits')) step(1); }, 6000);
        window.addEventListener('resize', fits); fits(); show();
    });
})();
