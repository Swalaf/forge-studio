<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Licensing\LicenseServer;
use App\Services\Licensing\LicenseServerException;
use App\Services\Licensing\LicenseSigner;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class LicenseController extends Controller
{
    public function __construct(private LicenseServer $server, private LicenseSigner $signer) {}

    public function activate(Request $request): JsonResponse
    {
        $data = $request->validate([
            'license_key' => ['required', 'string', 'max:64'],
            'product' => ['required', 'string', 'max:255'],
            'domain' => ['required', 'string', 'max:255'],
            'instance_id' => ['nullable', 'string', 'max:100'],
            'version' => ['nullable', 'string', 'max:40'],
        ]);

        // One transaction around activating AND building the signed reply: if signing fails
        // (e.g. a damaged key in .env), the activation is rolled back instead of being recorded
        // for an installation that never received its token.
        return $this->respond(fn () => DB::transaction(function () use ($data, $request) {
            $result = $this->server->activate($data['license_key'], $data['product'], $data['domain'], [
                'ip' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'version' => $data['version'] ?? null,
                'instance_id' => $data['instance_id'] ?? null,
            ]);

            $payload = $this->server->statusPayload($result['license'], $result['activation']);
            $this->signer->sign($payload);

            return [
                'payload' => $payload,
                'extra' => ['activation_token' => $result['token']],
                'status' => 201,
            ];
        }));
    }

    public function verify(Request $request): JsonResponse
    {
        $data = $request->validate([
            'license_key' => ['required', 'string', 'max:64'],
            'activation_token' => ['required', 'string', 'max:128'],
            'domain' => ['required', 'string', 'max:255'],
            'version' => ['nullable', 'string', 'max:40'],
        ]);

        return $this->respond(function () use ($data, $request) {
            $result = $this->server->verify($data['license_key'], $data['activation_token'], $data['domain'], [
                'ip' => $request->ip(),
                'version' => $data['version'] ?? null,
            ]);

            return ['payload' => $this->server->statusPayload($result['license'], $result['activation'])];
        });
    }

    public function deactivate(Request $request): JsonResponse
    {
        $data = $request->validate([
            'license_key' => ['required', 'string', 'max:64'],
            'activation_token' => ['required', 'string', 'max:128'],
        ]);

        return $this->respond(function () use ($data, $request) {
            $license = $this->server->deactivate($data['license_key'], $data['activation_token'], ['ip' => $request->ip()]);

            return ['payload' => ['deactivated' => true] + $this->server->statusPayload($license)];
        });
    }

    public function publicKey(): JsonResponse
    {
        $key = $this->signer->publicKey();

        return response()->json([
            'algorithm' => 'ed25519',
            'public_key' => $key ? base64_encode($key) : null,
        ]);
    }

    /**
     * @param  Closure(): array{payload: array<string, mixed>, extra?: array<string, mixed>, status?: int}  $action
     */
    private function respond(Closure $action): JsonResponse
    {
        try {
            $result = $action();

            return response()->json(array_merge(
                ['success' => true, 'data' => $result['payload'], 'signed' => $this->signer->sign($result['payload'])],
                $result['extra'] ?? [],
            ), $result['status'] ?? 200);
        } catch (LicenseServerException $e) {
            $payload = ['valid' => false, 'status' => $e->errorCode, 'issued_at' => now()->toIso8601String()];

            return response()->json([
                'success' => false,
                'code' => $e->errorCode,
                'message' => $e->getMessage(),
                'data' => $payload,
                'signed' => $this->signer->sign($payload),
            ], $e->status);
        }
    }
}
