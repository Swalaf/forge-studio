<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\LicenseActivation;
use App\Models\LicenseEvent;
use App\Services\Licensing\LicenseServer;
use App\Services\Licensing\LicenseServerException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Update delivery for installed scripts. Only installations holding a valid
 * licence with update access receive a (short-lived, signed) download link.
 */
class UpdateController extends Controller
{
    public function __construct(private LicenseServer $server) {}

    public function check(Request $request): JsonResponse
    {
        $data = $request->validate([
            'license_key' => ['required', 'string', 'max:64'],
            'activation_token' => ['required', 'string', 'max:128'],
            'domain' => ['required', 'string', 'max:255'],
            'version' => ['nullable', 'string', 'max:40'],
        ]);

        try {
            ['license' => $license, 'activation' => $activation] = $this->server->verify(
                $data['license_key'], $data['activation_token'], $data['domain'],
                ['ip' => $request->ip(), 'version' => $data['version'] ?? null],
            );
        } catch (LicenseServerException $e) {
            return response()->json(['success' => false, 'code' => $e->errorCode, 'message' => $e->getMessage()], $e->status);
        }

        $product = $license->product;
        $latest = (string) $product->current_version;
        $available = $latest !== '' && version_compare($latest, (string) ($data['version'] ?? '0'), '>');

        if (! $license->canReceiveUpdates()) {
            return response()->json([
                'success' => false, 'code' => 'updates_not_included',
                'message' => 'Updates are not included with this licence. Renew or upgrade to download new versions.',
                'latest_version' => $latest, 'update_available' => $available,
            ], 403);
        }

        $hasFile = Storage::disk('local')->exists($product->downloadPath());

        return response()->json([
            'success' => true,
            'latest_version' => $latest,
            'update_available' => $available,
            'download_url' => $available && $hasFile
                ? URL::temporarySignedRoute('api.v1.updates.download', now()->addMinutes(30), ['activation' => $activation->id])
                : null,
        ]);
    }

    public function download(Request $request, LicenseActivation $activation): StreamedResponse|JsonResponse
    {
        $license = $activation->license;

        if (! $activation->isActive() || ! $license->canReceiveUpdates()) {
            return response()->json(['success' => false, 'code' => 'updates_not_included', 'message' => 'This installation can no longer download updates.'], 403);
        }

        $product = $license->product;
        $path = $product->downloadPath();

        if (! Storage::disk('local')->exists($path)) {
            return response()->json(['success' => false, 'code' => 'release_unavailable', 'message' => 'This release is not available yet.'], 404);
        }

        LicenseEvent::create([
            'license_id' => $license->id, 'license_activation_id' => $activation->id,
            'event' => 'update_downloaded', 'domain' => $activation->domain, 'ip_address' => $request->ip(),
            'meta' => ['version' => $product->current_version],
        ]);

        return Storage::disk('local')->download($path, Str::slug($product->title).'-'.basename($path));
    }
}
