@extends('layouts.app')
@section('title', 'Licensing integration guide for script sellers')
@section('meta_description', 'Connect your PHP script to the licence server: activation, domain locking, signed offline verification, updates. Includes a drop-in PHP client.')
@push('jsonld')
<script type="application/ld+json">{!! json_encode(['@context' => 'https://schema.org', '@type' => 'TechArticle', 'headline' => 'Licensing integration guide for script sellers', 'url' => route('developers.licensing'), 'publisher' => ['@type' => 'Organization', 'name' => \App\Support\Seo::siteName(), 'url' => url('/')]], JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
@endpush

@push('styles')
<style>
    .doc-layout { display: grid; grid-template-columns: 220px minmax(0, 1fr); gap: 40px; align-items: start; }
    .doc-toc { position: sticky; top: 24px; display: grid; gap: 4px; font-size: 13.5px; }
    .doc-toc a { color: var(--muted); padding: 5px 10px; border-radius: 8px; }
    .doc-toc a:hover { background: var(--border-soft); color: var(--ink); }
    .doc { min-width: 0; font-size: 15px; line-height: 1.7; color: #2B3140; }
    .doc h2 { font-size: 24px; letter-spacing: -0.03em; margin: 48px 0 12px; color: var(--ink); scroll-margin-top: 24px; }
    .doc h2:first-child { margin-top: 0; }
    .doc h3 { font-size: 17px; margin: 28px 0 8px; color: var(--ink); }
    .doc p, .doc ul, .doc ol { margin: 0 0 14px; }
    .doc li { margin-bottom: 6px; }
    .doc code { font-family: var(--font-mono); font-size: 0.86em; background: var(--border-soft); padding: 1px 5px; border-radius: 5px; }
    .doc pre { background: #0B0F19; color: #E6E8EE; border-radius: 12px; padding: 16px 18px; overflow-x: auto; font-size: 13px; line-height: 1.6; margin: 0 0 18px; }
    .doc pre code { background: none; padding: 0; font-size: inherit; color: inherit; }
    .doc .doc-table { width: 100%; border-collapse: collapse; margin: 0 0 18px; font-size: 14px; background: var(--surface); border: 1px solid var(--border); border-radius: 12px; overflow: hidden; display: block; overflow-x: auto; }
    .doc .doc-table th, .doc .doc-table td { text-align: left; padding: 10px 14px; border-bottom: 1px solid var(--border-soft); vertical-align: top; }
    .doc .doc-table th { background: #FAFBFC; font-size: 12px; text-transform: uppercase; letter-spacing: 0.06em; color: var(--muted); }
    .doc .doc-table tr:last-child td { border-bottom: none; }
    .doc-flow { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 10px; margin: 0 0 18px; counter-reset: step; }
    .doc-flow div { background: var(--surface); border: 1px solid var(--border); border-radius: 12px; padding: 12px 14px; font-size: 13.5px; line-height: 1.5; }
    .doc-flow div::before { counter-increment: step; content: counter(step); display: inline-grid; place-items: center; width: 22px; height: 22px; border-radius: 50%; background: var(--ink); color: #fff; font-size: 12px; font-weight: 700; margin-bottom: 6px; }
    .doc-flow strong { display: block; color: var(--ink); }
    .doc-key { display: flex; gap: 10px; align-items: center; flex-wrap: wrap; }
    .doc-key code { word-break: break-all; }
    .doc-checklist { list-style: none; padding: 0; }
    .doc-callout { border: 1px solid #F2C94C; background: #FFF8E1; border-radius: 12px; padding: 14px 16px; margin: 0 0 16px; font-size: 14.5px; }
    .doc-callout strong { display: block; color: var(--ink); margin-bottom: 4px; }
    .doc-checklist li::before { content: "\2610"; margin-right: 8px; color: var(--muted); }
    @media (max-width: 860px) { .doc-layout { grid-template-columns: 1fr; } .doc-toc { position: static; display: flex; flex-wrap: wrap; } }
</style>
@endpush

@section('content')
<div class="container" style="padding-top:clamp(18px,3.5vw,36px);padding-bottom:64px">
    <div class="eyebrow">Developers <span>/</span> Licensing</div>
    <h1 style="margin:10px 0 0;font-size:clamp(26px,4vw,42px);letter-spacing:-0.045em;font-weight:850">Connect your script to Forge licensing</h1>
    <p style="margin:10px 0 28px;max-width:760px;color:var(--muted);font-size:15px;line-height:1.65">Add one file and about 30 lines of code, and every copy of your script must be activated with a key bought on Forge Market. Written for developers and AI coding agents.</p>

    <div class="doc-layout">
        <nav class="doc-toc" aria-label="On this page">
            <a href="#overview">Overview</a>
            <a href="#before-you-start">Before you start</a>
            <a href="#quick-start">Quick start</a>
            <a href="#integration">Activation and gate</a>
            <a href="#buyer-requirements">Buyer requirements</a>
            <a href="#api">API reference</a>
            <a href="#rules">Licence rules</a>
            <a href="#checklist">Checklist and testing</a>
            <a href="#troubleshooting">Troubleshooting</a>
        </nav>

        <article class="doc">
            <h2 id="overview">Overview</h2>
            <p>Any PHP script sold on Forge Market can be licence-protected by adding <code>ForgeLicenseClient.php</code> and a small amount of glue code. After that, each installation must be activated with a key bought here, and Forge Studio can stop copies that were refunded, shared or pirated. Authors do not run a licence server or handle keys: Forge Studio does that for every product.</p>

            <div class="doc-flow">
                <div><strong>Buyer buys</strong>on Forge Market; a key is created at checkout</div>
                <div><strong>Buyer enters the key</strong>in your script's licence screen</div>
                <div><strong>Server checks</strong>key, product, domain and free slots</div>
                <div><strong>Activated</strong>your script saves a token and a signed answer</div>
                <div><strong>Daily re-check</strong>valid: keep running · refused: block · unreachable: grace period</div>
            </div>

            <table class="doc-table">
                <thead><tr><th>Who</th><th>Does what</th></tr></thead>
                <tbody>
                    <tr><td>Forge Studio (licence server)</td><td>Creates keys, checks every activation, enforces domain locks, activation limits and expiry, signs every answer</td></tr>
                    <tr><td>Your script (with the client)</td><td>Asks for the key, activates it, re-checks about once a day, blocks itself when the licence is not valid</td></tr>
                    <tr><td>The buyer</td><td>Buys on Forge Market, copies the key from <strong>Account → Licenses</strong>, enters it once when installing</td></tr>
                    <tr><td>Forge Studio support</td><td>Issues manual keys, suspends, revokes, renews, transfers and resets activations</td></tr>
                </tbody>
            </table>

            <h2 id="before-you-start">Before you start</h2>
            <p>You need four values. Every later step uses them.</p>
            <table class="doc-table">
                <thead><tr><th>Value</th><th>For this site</th></tr></thead>
                <tbody>
                    <tr><td>Server URL</td><td><code>{{ $serverUrl }}</code></td></tr>
                    <tr><td>Product slug</td><td>The last part of your product's marketplace URL, e.g. <code>{{ $serverUrl }}/market/<strong>your-product-slug</strong></code>. The product must be listed as software.</td></tr>
                    <tr>
                        <td>Public key</td>
                        <td>
                            @if ($publicKey)
                                <span class="doc-key"><code>{{ $publicKey }}</code></span>
                                <span style="color:var(--muted);font-size:13px">Also at <a href="{{ route('api.v1.licenses.public-key') }}">{{ route('api.v1.licenses.public-key') }}</a>. Safe to ship inside your script.</span>
                            @else
                                <span style="color:var(--muted)">Not published yet. The site owner still needs to run <code>php artisan license:keygen</code>; activations fail until then.</span>
                            @endif
                        </td>
                    </tr>
                    <tr><td>Client file</td><td><a href="{{ route('developers.licensing.client') }}" class="btn btn-outline btn-sm">Download ForgeLicenseClient.php</a></td></tr>
                </tbody>
            </table>
            <div class="doc-callout">
                <strong>The buyer's server must have the PHP <code>sodium</code> extension enabled.</strong>
                It ships with PHP 7.2 and newer, but many cPanel hosts leave it switched off. Without it, activation always fails.
                Tell your buyers in your installation guide (copy-ready text in <a href="#buyer-requirements">Requirements for your buyers</a>), and call
                <code>ForgeLicenseClient::missingRequirements()</code> in your installer so it shows exactly what to enable.
            </div>
            <p>The buyer's hosting needs:</p>
            <ul>
                <li>PHP 7.4 or newer</li>
                <li>The <code>sodium</code> extension enabled (check with <code>php -m | grep sodium</code>, or look for "sodium" in <code>phpinfo()</code>)</li>
                <li>The <code>curl</code> extension, or <code>allow_url_fopen</code> on</li>
                <li>One writable folder for a small state file (folders 0755 on cPanel), preferably outside the public web root</li>
            </ul>

            <h2 id="quick-start">Quick start: add the client</h2>
            <ol>
                <li>Copy <code>ForgeLicenseClient.php</code> into your script (Laravel: <code>app/Support/</code>).</li>
                <li>Create the client in one place, with the values above.</li>
                <li>Add the activation screen and the gate (next section).</li>
            </ol>
            <p>Plain PHP:</p>
<pre><code>require __DIR__.'/lib/ForgeLicenseClient.php';

$license = new ForgeLicenseClient([
    'server'       =&gt; '{{ $serverUrl }}',
    'product'      =&gt; 'your-product-slug',
    'public_key'   =&gt; '{{ $publicKey ?? 'PASTE_PUBLIC_KEY' }}',
    'storage_path' =&gt; __DIR__.'/../storage/license.json',
    'version'      =&gt; '1.0.0',
]);</code></pre>
            <p>Laravel: register it once in <code>AppServiceProvider::register()</code>.</p>
<pre><code>require_once app_path('Support/ForgeLicenseClient.php');

$this-&gt;app-&gt;singleton(\ForgeLicenseClient::class, fn () =&gt; new \ForgeLicenseClient([
    'server'       =&gt; '{{ $serverUrl }}',
    'product'      =&gt; 'your-product-slug',
    'public_key'   =&gt; '{{ $publicKey ?? 'PASTE_PUBLIC_KEY' }}',
    'storage_path' =&gt; storage_path('app/license.json'),
    'version'      =&gt; config('app.version', '1.0.0'),
]));</code></pre>
            <table class="doc-table">
                <thead><tr><th>Option</th><th>Required</th><th>Meaning</th></tr></thead>
                <tbody>
                    <tr><td><code>server</code></td><td>Yes</td><td>Forge Studio base URL</td></tr>
                    <tr><td><code>product</code></td><td>Yes</td><td>Product slug; a key for another product is refused</td></tr>
                    <tr><td><code>public_key</code></td><td>Yes</td><td>Base64 Ed25519 public key</td></tr>
                    <tr><td><code>storage_path</code></td><td>Yes</td><td>Writable JSON file for the key, activation token and last signed answer (saved with mode 0600)</td></tr>
                    <tr><td><code>version</code></td><td>No</td><td>Your script's version; used for update checks</td></tr>
                    <tr><td><code>domain</code></td><td>No</td><td>Override the detected host (default <code>HTTP_HOST</code>); for cron and CLI runs only</td></tr>
                    <tr><td><code>timeout</code></td><td>No</td><td>Seconds to wait for the server (default 10)</td></tr>
                </tbody>
            </table>
            <p>Hard-code the server URL, slug and public key. Never read them from the buyer's <code>.env</code>, or a buyer can point the script at a fake server.</p>

            <h2 id="integration">Activation screen, gate and updates</h2>
            <p>Every client method returns the same shape:</p>
<pre><code>[
    'valid'   =&gt; true|false,
    'status'  =&gt; 'valid' | 'not_activated' | 'expired' | 'suspended' | 'revoked' | 'unreachable' | ...,
    'message' =&gt; 'Text you can show the buyer as-is',
    'data'    =&gt; [ /* signed licence details: domain, expires_at, activations_used, ... */ ],
    'offline' =&gt; true, // only when the server could not be reached
]</code></pre>

            <h3>Check requirements in your installer</h3>
            <p>Run this before showing the licence field. It returns plain-language messages the buyer can act on, or an empty array when the server is ready.</p>
<pre><code>$missing = \ForgeLicenseClient::missingRequirements();

if ($missing) {
    // show each message, e.g. "The PHP "sodium" extension is not enabled. On cPanel: ..."
}</code></pre>
            <p><code>activate()</code> and <code>check()</code> also return <code>status: requirements_missing</code> with the same message if sodium or curl is missing.</p>

            <h3>1. Activation form (Laravel)</h3>
<pre><code>Route::get('/license', [LicenseController::class, 'show'])-&gt;name('license.show');
Route::post('/license', [LicenseController::class, 'activate'])-&gt;name('license.activate');
Route::post('/license/deactivate', [LicenseController::class, 'deactivate'])-&gt;name('license.deactivate');

class LicenseController extends Controller
{
    public function __construct(private \ForgeLicenseClient $license) {}

    public function show()
    {
        return view('license', ['state' =&gt; $this-&gt;license-&gt;check(), 'key' =&gt; $this-&gt;license-&gt;maskedKey()]);
    }

    public function activate(Request $request)
    {
        $request-&gt;validate(['license_key' =&gt; ['required', 'string', 'max:64']]);
        $result = $this-&gt;license-&gt;activate($request-&gt;string('license_key'));

        return $result['valid']
            ? redirect('/')-&gt;with('status', 'Licence activated.')
            : back()-&gt;withErrors(['license_key' =&gt; $result['message']])-&gt;withInput();
    }

    public function deactivate()
    {
        $this-&gt;license-&gt;deactivate();

        return redirect()-&gt;route('license.show');
    }
}</code></pre>
            <p>The view needs a <code>license_key</code> field, the status message and, once activated, the masked key with a Deactivate button. Link to <a href="{{ route('account.licenses.index') }}">Account → Licenses</a> so buyers know where to find their key.</p>

            <h3>2. The gate (Laravel middleware)</h3>
<pre><code>class EnsureLicensed
{
    public function __construct(private \ForgeLicenseClient $license) {}

    public function handle(Request $request, Closure $next)
    {
        if ($request-&gt;routeIs('license.*') || app()-&gt;runningInConsole()) {
            return $next($request);
        }

        $state = $this-&gt;license-&gt;check();

        if (! $state['valid']) {
            return redirect()-&gt;route('license.show')-&gt;withErrors(['license_key' =&gt; $state['message']]);
        }

        return $next($request);
    }
}</code></pre>
            <p>Append it to the <code>web</code> middleware group. <code>check()</code> uses the saved signed answer and only calls the server when a check is due (every 24 hours), so it is cheap on every request. Leave the licence routes and incoming third-party webhooks ungated.</p>

            <h3>3. Plain PHP</h3>
<pre><code>// top of your front controller
$state = $license-&gt;check();

if (! $state['valid'] &amp;&amp; basename($_SERVER['SCRIPT_NAME']) !== 'license.php') {
    header('Location: /license.php?msg='.urlencode($state['message']));
    exit;
}

// license.php
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $result = $license-&gt;activate($_POST['license_key'] ?? '');
    $message = $result['message'];
}</code></pre>

            <h3>4. Moving to a new domain</h3>
            <p>Call <code>$license-&gt;deactivate()</code> on the old installation before moving. If the old site is gone, the buyer can deactivate it from Account → Licenses (when the licence allows self-service), or support can reset activations.</p>

            <h3>5. Update checks (optional)</h3>
<pre><code>$update = $license-&gt;checkForUpdate();

if ($update &amp;&amp; ($update['success'] ?? false) &amp;&amp; $update['update_available']) {
    // $update['latest_version'], $update['download_url'] (valid for 30 minutes)
}</code></pre>
            <p>Only licences that are valid and include updates get a <code>download_url</code>; others receive <code>updates_not_included</code> (HTTP 403).</p>

            <h3>Cron jobs, queues and CLI</h3>
            <p>There is no <code>HTTP_HOST</code> outside a web request. Skip the gate in the console, or pass <code>'domain' =&gt; parse_url(config('app.url'), PHP_URL_HOST)</code> for those runs.</p>

            <h2 id="buyer-requirements">Requirements for your buyers</h2>
            <p>Copy this into your script's README or installation guide so buyers fix their server before they install:</p>
<pre><code>## Server requirements

- PHP 7.4 or newer
- PHP extensions: sodium, curl (or allow_url_fopen), plus any your script needs
- A writable storage folder (0755 on cPanel)

### Enabling sodium (required for licence activation)

cPanel with "Select PHP Version":
  Select PHP Version &gt; Extensions &gt; tick "sodium" &gt; Save.

cPanel/WHM with EasyApache 4 (or ask your host):
  WHM &gt; EasyApache 4 &gt; Customize &gt; PHP Extensions &gt; enable phpXX-php-sodium.

VPS (AlmaLinux / Rocky):   dnf install php-sodium &amp;&amp; systemctl restart php-fpm
VPS (Ubuntu / Debian):     sodium is built in; check it is not disabled in php.ini

Check it is on: create a file with &lt;?php phpinfo(); and search the page for "sodium".
Delete that file afterwards.</code></pre>

            <h2 id="api">API reference</h2>
            <p>For non-PHP apps. Endpoints live under <code>{{ $serverUrl }}/api/v1</code>, take JSON and need no API token.</p>
            <table class="doc-table">
                <thead><tr><th>Endpoint</th><th>Body</th><th>Success</th></tr></thead>
                <tbody>
                    <tr><td><code>POST /licenses/activate</code></td><td><code>license_key</code>, <code>product</code>, <code>domain</code>; optional <code>instance_id</code>, <code>version</code></td><td>201 with <code>activation_token</code></td></tr>
                    <tr><td><code>POST /licenses/verify</code></td><td><code>license_key</code>, <code>activation_token</code>, <code>domain</code>; optional <code>version</code></td><td>200</td></tr>
                    <tr><td><code>POST /licenses/deactivate</code></td><td><code>license_key</code>, <code>activation_token</code></td><td>200, <code>data.deactivated: true</code></td></tr>
                    <tr><td><code>POST /updates/check</code></td><td><code>license_key</code>, <code>activation_token</code>, <code>domain</code>, <code>version</code></td><td>200, <code>latest_version</code>, <code>update_available</code>, <code>download_url</code></td></tr>
                    <tr><td><code>GET /licenses/public-key</code></td><td>none</td><td>200, <code>public_key</code></td></tr>
                </tbody>
            </table>
            <p>Store <code>activation_token</code>; it is shown once. Re-activating the same domain issues a new token and invalidates the old one.</p>
<pre><code>{
  "success": true,
  "data": {
    "valid": true, "status": "valid",
    "license_key": "FORGE-7KQ2M-9XJ4T-B0WRH-PZ63D", "product": "your-product-slug",
    "license_type": "regular", "licensee": "Ada Obi",
    "domain": "shop.example.com", "activation_id": 42,
    "activations_used": 1, "activations_limit": 1,
    "expires_at": null, "support_until": "2027-11-30", "updates_access": true,
    "issued_at": "...", "next_check_at": "...", "grace_until": "..."
  },
  "signed": { "payload": "eyJ2YWxpZCI6...", "signature": "mV8x...", "algorithm": "ed25519" },
  "activation_token": "... (activate only)"
}</code></pre>
            <p><code>expires_at: null</code> means lifetime; <code>activations_limit: null</code> means unlimited. Refusals return <code>success: false</code>, a <code>code</code> and a <code>message</code>.</p>
            <table class="doc-table">
                <thead><tr><th>HTTP</th><th>Code</th><th>Meaning and what to do</th></tr></thead>
                <tbody>
                    <tr><td>404</td><td><code>invalid_key</code></td><td>Key does not exist: ask the buyer to re-check it</td></tr>
                    <tr><td>422</td><td><code>product_mismatch</code></td><td>Key is for another product</td></tr>
                    <tr><td>422</td><td><code>invalid_domain</code></td><td>Send a bare host such as <code>shop.example.com</code></td></tr>
                    <tr><td>409</td><td><code>activation_limit_reached</code></td><td>All slots used: deactivate another site or contact support</td></tr>
                    <tr><td>403</td><td><code>expired</code></td><td>Block and show a renew link</td></tr>
                    <tr><td>403</td><td><code>suspended</code></td><td>Block; buyer should contact support</td></tr>
                    <tr><td>403</td><td><code>revoked</code></td><td>Block permanently</td></tr>
                    <tr><td>403</td><td><code>activation_not_found</code></td><td>Token reset or replaced: clear state, show activation form</td></tr>
                    <tr><td>403</td><td><code>domain_mismatch</code></td><td>Token used on another domain: show activation form</td></tr>
                    <tr><td>403</td><td><code>updates_not_included</code></td><td>No update access: show renew link</td></tr>
                    <tr><td>422 / 429</td><td>none</td><td>Invalid fields / rate limited: not a licence verdict</td></tr>
                </tbody>
            </table>
            <p>Treat network errors, 429 and 5xx as <strong>unreachable</strong>, never as invalid; that is when the offline grace period applies.</p>
            <h3>Verifying the signature</h3>
            <ol>
                <li>Base64url-decode <code>signed.signature</code> (64 bytes) and base64-decode the public key (32 bytes).</li>
                <li>Verify the Ed25519 signature over the raw <code>signed.payload</code> string as received, not the decoded JSON.</li>
                <li>Then base64url-decode the payload and parse it.</li>
                <li>Reject it if <code>product</code> is not your slug or <code>domain</code> is not the current host.</li>
            </ol>
            <p>Cache the last verified payload: trust it until <code>next_check_at</code>, and if the server is unreachable after that, keep working until <code>grace_until</code>. Limits: 60 requests a minute per IP, 20 a minute per key per IP.</p>

            <h2 id="rules">Licence rules the server enforces</h2>
            <table class="doc-table">
                <thead><tr><th>Rule</th><th>How it works</th></tr></thead>
                <tbody>
                    <tr><td>Key format</td><td><code>FORGE-XXXXX-XXXXX-XXXXX-XXXXX</code>, 100 random bits; case and surrounding spaces ignored</td></tr>
                    <tr><td>Product lock</td><td>A key only activates the product it was bought for</td></tr>
                    <tr><td>Domain lock</td><td>Each activation is tied to one host; scheme, <code>www.</code>, port and path are dropped. Subdomains count as separate domains</td></tr>
                    <tr><td>Reinstalls</td><td>Activating again on the same domain reuses its slot</td></tr>
                    <tr><td>Activation limit</td><td>Checkout: regular 1 domain, extended 5. Issued by support: 1, 3, 5, custom or unlimited</td></tr>
                    <tr><td>Development hosts</td><td><code>localhost</code>, <code>127.0.0.1</code>, <code>::1</code>, <code>*.test</code>, <code>*.local</code>, <code>*.localhost</code>, <code>*.invalid</code> never use a slot</td></tr>
                    <tr><td>Expiry</td><td>Lifetime, monthly, annual or a custom date</td></tr>
                    <tr><td>Offline grace</td><td>Last signed valid answer keeps working for the licence's grace days (default 7), never past expiry</td></tr>
                    <tr><td>Suspension</td><td>Temporary; installations work again when lifted</td></tr>
                    <tr><td>Revocation</td><td>Permanent; every installation is deactivated</td></tr>
                    <tr><td>Key regeneration</td><td>Old key and all installations stop working</td></tr>
                    <tr><td>Updates</td><td>Download links only for valid licences that include updates</td></tr>
                </tbody>
            </table>
            <p>Installations re-check about once a day, so a suspension or revocation reaches a running site within roughly 24 hours.</p>

            <h2 id="checklist">Checklist and testing</h2>
            <ul class="doc-checklist">
                <li>Product listed as software; slug noted</li>
                <li>Installer calls <code>missingRequirements()</code>; README lists sodium as required</li>
                <li>Public key copied (not empty)</li>
                <li>Client added; server URL, slug and public key hard-coded</li>
                <li><code>storage_path</code> writable and outside the web root</li>
                <li>Activation screen with <code>license_key</code> field, status and Deactivate button</li>
                <li>Gate on every web request, skipping licence routes and console</li>
                <li><code>version</code> passed and kept up to date</li>
                <li>Release zip uploaded to your product, if you use update checks</li>
            </ul>
            <p>Ask Forge Studio support for a test licence for your product, then check:</p>
            <table class="doc-table">
                <thead><tr><th>Test</th><th>Expected</th></tr></thead>
                <tbody>
                    <tr><td>Open the app before activating</td><td>Redirected to the licence screen</td></tr>
                    <tr><td>Enter a wrong key</td><td>"This licence key does not exist."</td></tr>
                    <tr><td>Activate on <code>myscript.test</code></td><td>Activates; uses no slot</td></tr>
                    <tr><td>Activate a 1-domain licence on two real domains</td><td>Second one refused: <code>activation_limit_reached</code></td></tr>
                    <tr><td>Support suspends the licence; run <code>$license-&gt;check(true)</code></td><td>Blocked with the suspension message</td></tr>
                    <tr><td>After a good check, block outbound requests and run <code>check(true)</code></td><td>Keeps working with <code>offline: true</code> until <code>grace_until</code></td></tr>
                    <tr><td>Click Deactivate</td><td>Slot freed; licence screen shown</td></tr>
                </tbody>
            </table>

            <h2 id="troubleshooting">Troubleshooting and security</h2>
            <table class="doc-table">
                <thead><tr><th>Symptom</th><th>Cause and fix</th></tr></thead>
                <tbody>
                    <tr><td>"The PHP "sodium" extension is not enabled" / activation always fails on one host</td><td>Enable sodium on the buyer's server (see <a href="#buyer-requirements">Requirements for your buyers</a>)</td></tr>
                    <tr><td>"Response could not be verified. Check the public key."</td><td>Wrong public key in the script; copy it again from this page</td></tr>
                    <tr><td>Always unreachable</td><td>Host blocks outbound HTTPS or lacks <code>curl</code> and <code>allow_url_fopen</code>, or the server URL is wrong</td></tr>
                    <tr><td>Works on the main domain, not a subdomain</td><td>Subdomains are separate domains; activate each one</td></tr>
                    <tr><td>Blocked on cron runs</td><td>No <code>HTTP_HOST</code> in CLI; skip the gate or set <code>domain</code></td></tr>
                    <tr><td>"This installation is no longer activated"</td><td>Activations were reset, the key regenerated, or the site re-activated; activate again</td></tr>
                    <tr><td>Asks for the key on every page</td><td><code>storage_path</code> is not writable</td></tr>
                </tbody>
            </table>
            <ul>
                <li>PHP source is readable, so a determined buyer can remove the check. Licensing stops casual sharing, refunded copies and unpaid installs; encode the files that hold the client and gate with ionCube or SourceGuardian to make removal much harder.</li>
                <li>Domain locking relies on the reported host: don't let buyers set the <code>domain</code> option for web requests.</li>
                <li>Only the public key belongs in your script. Forge Studio's secret key never leaves its server.</li>
            </ul>
            <p>Questions? <a href="{{ route('hire-us') }}">Contact the studio</a>.</p>
        </article>
    </div>
</div>
@endsection
