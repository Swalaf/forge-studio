@push('styles')
<style>
    .co-wrap { max-width: 1080px; padding-top: 28px; padding-bottom: 72px; }
    .co-crumbs { display: flex; align-items: center; gap: 8px; font-size: 12.5px; color: var(--muted); }
    .co-crumbs a { color: var(--muted); text-decoration: none; }
    .co-crumbs a:hover { color: var(--ink); }
    .co-head { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: 16px; margin: 14px 0 26px; }
    .co-head h1 { font-size: clamp(24px, 3vw, 30px); font-weight: 800; letter-spacing: -0.03em; line-height: 1.15; }
    .co-secure { display: inline-flex; align-items: center; gap: 7px; font-size: 12.5px; font-weight: 600; color: var(--ok-text); background: var(--ok-bg); padding: 7px 12px; border-radius: 999px; }

    .co-grid { display: grid; grid-template-columns: minmax(0, 1fr) 360px; gap: 28px; align-items: start; }
    @media (max-width: 900px) { .co-grid { grid-template-columns: 1fr; } .co-summary { position: static !important; } }

    .co-step { padding: 22px; }
    .co-step + .co-step { border-top: 1px solid var(--border-soft); }
    .co-step-head { display: flex; align-items: center; gap: 12px; margin-bottom: 14px; }
    .co-step-num { width: 26px; height: 26px; border-radius: 50%; background: var(--ink); color: #fff; font-size: 12.5px; font-weight: 700; display: grid; place-items: center; flex: none; }
    .co-step-title { font-size: 15.5px; font-weight: 750; letter-spacing: -0.01em; }
    .co-step-sub { font-size: 12.5px; color: var(--muted); margin-top: 1px; }

    .co-options { display: grid; gap: 10px; }
    .co-options.two { grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); }
    .co-opt { position: relative; display: flex; align-items: flex-start; gap: 12px; border: 1.5px solid var(--border); border-radius: 14px; padding: 14px 16px; cursor: pointer; background: #fff; transition: border-color .15s, box-shadow .15s, background .15s; }
    .co-opt:hover { border-color: #C9CDD8; }
    .co-opt input { position: absolute; opacity: 0; pointer-events: none; }
    .co-opt:has(input:checked) { border-color: var(--accent); background: var(--accent-soft-bg); box-shadow: 0 0 0 3px oklch(0.52 0.17 268 / .12); }
    .co-opt:has(input:focus-visible) { outline: 2px solid var(--accent); outline-offset: 2px; }
    .co-mark { width: 18px; height: 18px; border-radius: 50%; border: 1.5px solid #C2C7D2; flex: none; margin-top: 1px; display: grid; place-items: center; background: #fff; }
    .co-opt.check .co-mark { border-radius: 5px; }
    .co-opt:has(input:checked) .co-mark { border-color: var(--accent); background: var(--accent); }
    .co-opt:has(input:checked) .co-mark::after { content: ""; width: 6px; height: 6px; border-radius: 50%; background: #fff; }
    .co-opt.check:has(input:checked) .co-mark::after { width: 9px; height: 5px; border-radius: 0; background: none; border: 2px solid #fff; border-top: 0; border-right: 0; transform: rotate(-45deg) translate(1px, -1px); }
    .co-opt-body { flex: 1; min-width: 0; }
    .co-opt-title { font-size: 14px; font-weight: 700; display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
    .co-opt-desc { font-size: 12.5px; color: var(--muted); margin-top: 3px; line-height: 1.5; }
    .co-opt-price { font-size: 14.5px; font-weight: 750; white-space: nowrap; }
    .co-tag { font-size: 10.5px; font-weight: 700; letter-spacing: .04em; text-transform: uppercase; padding: 3px 7px; border-radius: 6px; background: var(--ok-bg); color: var(--ok-text); }
    .co-tag.accent { background: var(--accent-soft-bg); color: var(--accent-soft-text); }

    .co-chips { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 9px; }
    .co-chip { font-size: 11px; font-weight: 650; color: #39404F; background: var(--border-soft); border: 1px solid var(--border); padding: 3px 8px; border-radius: 6px; }
    .co-opt:has(input:checked) .co-chip { background: #fff; }

    .co-summary { position: sticky; top: 88px; overflow: hidden; }
    .co-prod { display: flex; gap: 14px; align-items: center; padding: 20px; border-bottom: 1px solid var(--border-soft); }
    .co-thumb { width: 64px; height: 64px; border-radius: 12px; overflow: hidden; flex: none; background: var(--accent-soft-bg); color: var(--accent-soft-text); display: grid; place-items: center; font-size: 26px; font-weight: 800; }
    .co-thumb img { width: 100%; height: 100%; object-fit: cover; display: block; }
    .co-prod-title { font-size: 15px; font-weight: 750; letter-spacing: -0.01em; line-height: 1.3; }
    .co-prod-meta { font-size: 12px; color: var(--muted); margin-top: 3px; }
    .co-lines { padding: 16px 20px; display: grid; gap: 10px; font-size: 13.5px; }
    .co-line { display: flex; justify-content: space-between; gap: 12px; }
    .co-line[hidden] { display: none; }
    .co-line span:first-child { color: #4A5262; }
    .co-line strong { font-weight: 650; white-space: nowrap; }
    .co-line.free strong { color: var(--ok-text); }
    .co-total { display: flex; justify-content: space-between; align-items: baseline; padding: 16px 20px; border-top: 1px dashed var(--border); }
    .co-total-label { font-size: 13px; font-weight: 700; }
    .co-total-label small { display: block; font-size: 11.5px; font-weight: 500; color: var(--muted); margin-top: 2px; }
    .co-total-amount { font-size: 28px; font-weight: 800; letter-spacing: -0.03em; }
    .co-pay { padding: 0 20px 20px; }
    .co-pay .btn { height: 52px; font-size: 15px; font-weight: 700; border-radius: 13px; gap: 8px; }
    .co-fine { font-size: 11.5px; color: var(--muted); text-align: center; margin-top: 10px; line-height: 1.5; }
    .co-trust { display: grid; gap: 11px; padding: 18px 20px; background: #FAFBFC; border-top: 1px solid var(--border-soft); }
    .co-trust-item { display: flex; gap: 10px; align-items: flex-start; font-size: 12.5px; color: #4A5262; line-height: 1.45; }
    .co-trust-item svg { flex: none; color: var(--accent); margin-top: 1px; }
    .co-trust-item b { color: var(--ink); font-weight: 650; }
    .co-help { font-size: 12.5px; color: var(--muted); text-align: center; margin-top: 14px; }
    .co-help a { color: var(--ink); font-weight: 600; }
</style>
@endpush
