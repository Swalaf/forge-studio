<?php

/**
 * Forge Studio licence client — drop this single file into any PHP script
 * you sell through Forge Studio. No dependencies; PHP 7.4+ with ext-sodium
 * and ext-curl or allow_url_fopen.
 *
 * REQUIREMENT FOR YOUR BUYERS: the PHP "sodium" extension must be enabled on
 * the server where your script is installed. It ships with PHP 7.2+, but many
 * cPanel hosts leave it switched off. Call ForgeLicenseClient::missingRequirements()
 * in your installer to show the buyer what to enable before they enter a key.
 *
 *   $license = new ForgeLicenseClient([
 *       'server'       => 'https://your-forge-studio.com',  // your Forge Studio URL
 *       'product'      => 'your-product-slug',              // slug from the marketplace URL
 *       'public_key'   => 'BASE64_PUBLIC_KEY',              // from php artisan license:keygen
 *       'storage_path' => __DIR__.'/storage/license.json',  // must be writable, outside the web root
 *       'version'      => '1.0.0',                          // the version of your script
 *   ]);
 *
 *   // On your installer / licence settings screen:
 *   $result = $license->activate($_POST['license_key']);
 *
 *   // On every request (cheap: it only calls home once per check interval):
 *   $state = $license->check();
 *   if (! $state['valid']) { show_license_screen($state['message']); exit; }
 *
 *   // To move to another domain:
 *   $license->deactivate();
 *
 * Offline grace: every server answer is Ed25519-signed. If the licence
 * server cannot be reached, the last signed "valid" answer is honoured until
 * its grace_until time, so a server outage never takes buyers' sites down.
 */
class ForgeLicenseClient
{
    /** @var array<string, mixed> */
    private $config;

    /** @param array<string, mixed> $config */
    public function __construct(array $config)
    {
        $this->config = $config + [
            'domain' => null,
            'version' => null,
            'timeout' => 10,
        ];

        foreach (['server', 'product', 'public_key', 'storage_path'] as $required) {
            if (empty($this->config[$required])) {
                throw new InvalidArgumentException("ForgeLicenseClient: '{$required}' is required.");
            }
        }
    }

    /**
     * Server requirements this client needs, as messages a buyer can act on.
     * Empty array = everything is in place. Show these in your installer.
     *
     * @return list<string>
     */
    public static function missingRequirements(): array
    {
        $missing = [];

        if (PHP_VERSION_ID < 70400) {
            $missing[] = 'PHP 7.4 or newer is required (this server runs '.PHP_VERSION.').';
        }

        if (! function_exists('sodium_crypto_sign_verify_detached')) {
            $missing[] = 'The PHP "sodium" extension is not enabled. On cPanel: open "Select PHP Version" > Extensions and tick "sodium" '
                .'(or ask your host to enable php-sodium). On a VPS: install the php-sodium package and restart PHP.';
        }

        if (! function_exists('curl_init') && ! filter_var(ini_get('allow_url_fopen'), FILTER_VALIDATE_BOOLEAN)) {
            $missing[] = 'The PHP "curl" extension (or allow_url_fopen) must be enabled so the licence can be checked.';
        }

        return $missing;
    }

    /**
     * Activate a licence key for this domain.
     *
     * @return array{valid: bool, status: string, message: string, data: array<string, mixed>}
     */
    public function activate(string $licenseKey, ?string $domain = null): array
    {
        if ($missing = self::missingRequirements()) {
            $this->diagnostic('requirements_missing', ['missing' => $missing]);

            return $this->result(false, 'requirements_missing', implode(' ', $missing));
        }

        $state = $this->load();
        $instanceId = isset($state['instance_id']) ? $state['instance_id'] : bin2hex(random_bytes(16));

        $response = $this->request('/api/v1/licenses/activate', [
            'license_key' => trim($licenseKey),
            'product' => $this->config['product'],
            'domain' => $domain ?: $this->domain(),
            'instance_id' => $instanceId,
            'version' => $this->config['version'],
        ]);

        if ($response === null) {
            return $this->result(false, 'unreachable', 'The licence server could not be reached. Please try again shortly.');
        }

        if (empty($response['success'])) {
            // A refusal is safe to show even unsigned: it never grants anything.
            return $this->result(false, (string) ($response['code'] ?? 'error'), (string) ($response['message'] ?? 'Activation failed.'));
        }

        $payload = $this->trustedPayload($response);

        if ($payload === null || empty($response['activation_token'])) {
            $this->diagnostic('activation_rejected', ['trusted_payload' => $payload !== null, 'activation_token_present' => ! empty($response['activation_token'])]);

            return $this->result(false, 'invalid_signature', 'The licence server response could not be verified. Check the public key.');
        }

        $saved = $this->save([
            'license_key' => strtoupper(trim($licenseKey)),
            'activation_token' => $response['activation_token'],
            'instance_id' => $instanceId,
            'signed' => $response['signed'],
        ]);

        if (! $saved) {
            // The server accepted the key, but without the saved state every later check() would fail.
            return $this->result(false, 'storage_not_writable', 'The licence was accepted, but this installation could not save it to '
                .$this->config['storage_path'].'. Make that folder writable by the web server, then activate again.', $payload);
        }

        return $this->result(true, 'valid', 'Licence activated.', $payload);
    }

    /**
     * Is this installation licensed? Uses the cached signed answer until the
     * next check is due; falls back to the grace period if the server is down.
     *
     * @return array{valid: bool, status: string, message: string, data: array<string, mixed>, offline?: bool}
     */
    public function check(bool $force = false): array
    {
        if ($missing = self::missingRequirements()) {
            return $this->result(false, 'requirements_missing', implode(' ', $missing));
        }

        $state = $this->load();

        if (empty($state['license_key']) || empty($state['activation_token'])) {
            return $this->result(false, 'not_activated', 'Please enter your licence key to activate this installation.');
        }

        $cached = isset($state['signed']) ? $this->trustedPayload(['signed' => $state['signed']]) : null;

        if (! $force && $cached && ! empty($cached['valid']) && $this->future($cached['next_check_at'] ?? null)) {
            return $this->result(true, 'valid', 'Licence valid.', $cached);
        }

        $response = $this->request('/api/v1/licenses/verify', [
            'license_key' => $state['license_key'],
            'activation_token' => $state['activation_token'],
            'domain' => $this->domain(),
            'version' => $this->config['version'],
        ]);

        $payload = $response !== null ? $this->trustedPayload($response) : null;

        if ($payload === null) {
            // Server unreachable (or an answer we cannot trust): honour the last signed valid answer.
            if ($cached && ! empty($cached['valid']) && $this->future($cached['grace_until'] ?? null)) {
                return $this->result(true, 'valid', 'Licence server unreachable; running on the offline grace period.', $cached) + ['offline' => true];
            }

            return $this->result(false, 'unreachable', 'The licence could not be verified and the offline grace period has ended.') + ['offline' => true];
        }

        $state['signed'] = $response['signed'];
        $this->save($state); // a failed save is logged; the answer below is still correct for this request

        if (empty($response['success'])) {
            return $this->result(false, (string) ($response['code'] ?? 'invalid'), (string) ($response['message'] ?? 'This licence is not valid.'), $payload);
        }

        return $this->result(true, 'valid', 'Licence valid.', $payload);
    }

    /**
     * Release this installation's activation slot (e.g. before moving domains).
     */
    public function deactivate(): bool
    {
        $state = $this->load();

        if (! empty($state['license_key']) && ! empty($state['activation_token'])) {
            $this->request('/api/v1/licenses/deactivate', [
                'license_key' => $state['license_key'],
                'activation_token' => $state['activation_token'],
            ]);
        }

        $this->save(['instance_id' => $state['instance_id'] ?? bin2hex(random_bytes(16))]);

        return true;
    }

    /**
     * @return array<string, mixed>|null latest_version, update_available, download_url (when entitled)
     */
    public function checkForUpdate(): ?array
    {
        $state = $this->load();

        if (empty($state['license_key']) || empty($state['activation_token'])) {
            return null;
        }

        return $this->request('/api/v1/updates/check', [
            'license_key' => $state['license_key'],
            'activation_token' => $state['activation_token'],
            'domain' => $this->domain(),
            'version' => $this->config['version'],
        ]);
    }

    /**
     * The stored licence key, masked for display on a settings screen.
     */
    public function maskedKey(): ?string
    {
        $state = $this->load();

        if (empty($state['license_key'])) {
            return null;
        }

        return substr($state['license_key'], 0, 6).str_repeat('•', 10).substr($state['license_key'], -5);
    }

    /** @return array<string, mixed>|null */
    private function trustedPayload(array $response): ?array
    {
        if (empty($response['signed']['payload']) || empty($response['signed']['signature']) || ! function_exists('sodium_crypto_sign_verify_detached')) {
            return null;
        }

        $publicKey = base64_decode((string) $this->config['public_key'], true);
        $signature = base64_decode(strtr($response['signed']['signature'], '-_', '+/'), true);
        $encoded = (string) $response['signed']['payload'];

        if ($publicKey === false || $signature === false || strlen($publicKey) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES || strlen($signature) !== SODIUM_CRYPTO_SIGN_BYTES) {
            return null;
        }

        if (! sodium_crypto_sign_verify_detached($signature, $encoded, $publicKey)) {
            $this->diagnostic('signature_verification_failed', ['hint' => 'public_key does not match this licence server']);

            return null;
        }

        $payload = json_decode((string) base64_decode(strtr($encoded, '-_', '+/'), true), true);

        if (! is_array($payload)) {
            return null;
        }

        // A signed answer for another product or domain must not unlock this one.
        if (isset($payload['product']) && $payload['product'] !== $this->config['product']) {
            return null;
        }

        if (! empty($payload['domain']) && $payload['domain'] !== $this->normalizedDomain()) {
            $this->diagnostic('signed_domain_mismatch', ['expected_domain' => $this->normalizedDomain(), 'received_domain' => $payload['domain']]);

            return null;
        }

        return $payload;
    }

    /** @return array<string, mixed>|null null when the server could not be reached */
    private function request(string $path, array $body): ?array
    {
        $url = rtrim((string) $this->config['server'], '/').$path;
        $json = json_encode($body);
        $headers = ['Content-Type: application/json', 'Accept: application/json', 'User-Agent: ForgeLicenseClient/1.0'];

        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $json,
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => (int) $this->config['timeout'],
                CURLOPT_CONNECTTIMEOUT => 5,
            ]);
            $raw = curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlError = curl_error($ch) ?: null;
            curl_close($ch);
        } else {
            $context = stream_context_create(['http' => [
                'method' => 'POST', 'header' => implode("\r\n", $headers), 'content' => $json,
                'timeout' => (int) $this->config['timeout'], 'ignore_errors' => true,
            ]]);
            $raw = @file_get_contents($url, false, $context);
            $status = isset($http_response_header[0]) && preg_match('/\s(\d{3})\s?/', $http_response_header[0], $m) ? (int) $m[1] : 0;
        }

        // Network errors, rate limits and server errors are "unreachable", never a verdict.
        if ($raw === false || $status === 0 || $status === 429 || $status >= 500) {
            $this->diagnostic('request_failed', ['path' => $path, 'http_status' => $status, 'curl_error' => $curlError ?? null]);

            return null;
        }

        $decoded = json_decode((string) $raw, true);

        if (! is_array($decoded)) {
            $this->diagnostic('response_not_json', ['path' => $path, 'http_status' => $status, 'starts_with' => substr((string) $raw, 0, 80)]);

            return null;
        }

        return $decoded;
    }

    private function domain(): string
    {
        if (! empty($this->config['domain'])) {
            return (string) $this->config['domain'];
        }

        return (string) ($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? 'localhost');
    }

    private function normalizedDomain(): string
    {
        $host = strtolower(trim($this->domain()));
        $host = (string) (parse_url(strpos($host, '://') === false ? 'http://'.$host : $host, PHP_URL_HOST) ?: $host);
        $host = rtrim(trim($host, '[]'), '.');
        $host = strpos($host, 'www.') === 0 ? substr($host, 4) : $host;

        if (preg_match('/[^\x20-\x7e]/', $host) && function_exists('idn_to_ascii')) {
            $host = idn_to_ascii($host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46) ?: $host;
        }

        return $host;
    }

    private function future(?string $iso): bool
    {
        return $iso !== null && strtotime($iso) !== false && strtotime($iso) > time();
    }

    /** @return array<string, mixed> */
    private function load(): array
    {
        $path = (string) $this->config['storage_path'];

        if (! is_file($path)) {
            return [];
        }

        $data = json_decode((string) file_get_contents($path), true);

        return is_array($data) ? $data : [];
    }

    private function save(array $state): bool
    {
        $path = (string) $this->config['storage_path'];
        $dir = dirname($path);

        if (! is_dir($dir) && ! @mkdir($dir, 0700, true) && ! is_dir($dir)) {
            $this->diagnostic('storage_dir_not_creatable', ['dir' => $dir]);

            return false;
        }

        if (@file_put_contents($path, json_encode($state), LOCK_EX) === false) {
            $this->diagnostic('storage_not_writable', ['path' => $path, 'dir_writable' => is_writable($dir)]);

            return false;
        }

        @chmod($path, 0600);

        return true;
    }

    /** Write troubleshooting details (never the key or token) to the PHP error log. */
    private function diagnostic(string $event, array $details = []): void
    {
        error_log('[Forge licensing] '.json_encode(['event' => $event] + $details));
    }

    /** @return array{valid: bool, status: string, message: string, data: array<string, mixed>} */
    private function result(bool $valid, string $status, string $message, array $data = []): array
    {
        return ['valid' => $valid, 'status' => $status, 'message' => $message, 'data' => $data];
    }
}
