<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AndroidBuild;
use App\Models\LicenseEvent;
use App\Services\AndroidBuilds\GitHubAndroidBuilder;
use App\Services\Licensing\DomainNormalizer;
use App\Services\Licensing\LicenseServer;
use App\Services\Licensing\LicenseServerException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Builds each buyer's own Android app (with their Firebase project and server
 * URL baked in) so they never need Android Studio. Installed scripts call
 * store/status with their licence credentials; the GitHub workflow calls
 * callback with the finished APK.
 */
class AndroidBuildController extends Controller
{
    public function __construct(private LicenseServer $server, private GitHubAndroidBuilder $builder) {}

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'license_key' => ['required', 'string', 'max:64'],
            'activation_token' => ['required', 'string', 'max:128'],
            'product' => ['required', 'string', 'max:255'],
            'domain' => ['required', 'string', 'max:255'],
            'server_url' => ['required', 'string', 'max:255', 'url:https'],
            'app_name' => ['nullable', 'string', 'max:30', 'regex:/^[A-Za-z0-9 ._\'-]+$/'],
            'google_services' => ['required', 'string', 'max:30000', 'json'],
        ]);

        try {
            ['license' => $license, 'activation' => $activation] = $this->server->verify(
                $data['license_key'], $data['activation_token'], $data['domain'], ['ip' => $request->ip()],
            );
        } catch (LicenseServerException $e) {
            return $this->error($e->errorCode, $e->getMessage(), $e->status);
        }

        $product = $license->product;

        if ($product?->slug !== $data['product']) {
            return $this->error('product_mismatch', 'This licence is for a different product.', 403);
        }

        if (! $this->builder->supports($product->slug)) {
            return $this->error('builds_unavailable', 'Android app builds are not available for this product yet. Please contact support.', 503);
        }

        if (DomainNormalizer::normalize($data['server_url']) !== $activation->domain) {
            return $this->error('server_url_mismatch', 'The server URL must be on the licensed domain '.$activation->domain.'.', 422);
        }

        $googleServices = json_decode($data['google_services'], true);

        if (! is_array($googleServices) || empty($googleServices['project_info']['project_id']) || empty($googleServices['client'])) {
            return $this->error('invalid_google_services', 'The google-services.json file is not valid. Download it again from Firebase.', 422);
        }

        $buildsToday = AndroidBuild::where('license_id', $license->id)->where('created_at', '>=', now()->subDay())->count();

        if ($buildsToday >= (int) config('android_builds.max_builds_per_day', 5)) {
            return $this->error('build_limit_reached', 'You have reached today\'s limit of Android app builds. Please try again tomorrow.', 429);
        }

        $build = AndroidBuild::create([
            'license_id' => $license->id,
            'license_activation_id' => $activation->id,
            'product_id' => $product->id,
            'domain' => $activation->domain,
            'server_url' => rtrim($data['server_url'], '/'),
            'app_name' => trim($data['app_name'] ?? '') ?: $product->title,
            'status' => AndroidBuild::QUEUED,
        ]);

        try {
            $this->builder->dispatch($build, $product->slug, $data['google_services']);
        } catch (RuntimeException $e) {
            report($e);
            $build->markFailed('The build service is temporarily unavailable.');

            return $this->error('build_unavailable', 'The build service is temporarily unavailable. Please try again in a few minutes.', 502);
        }

        LicenseEvent::create([
            'license_id' => $license->id, 'license_activation_id' => $activation->id,
            'event' => 'android_build_requested', 'domain' => $activation->domain, 'ip_address' => $request->ip(),
            'meta' => ['build_id' => $build->id],
        ]);

        return response()->json(['success' => true, 'data' => $this->statusData($build)], 202);
    }

    public function status(Request $request, AndroidBuild $build): JsonResponse
    {
        $data = $request->validate([
            'license_key' => ['required', 'string', 'max:64'],
            'activation_token' => ['required', 'string', 'max:128'],
            'domain' => ['required', 'string', 'max:255'],
        ]);

        try {
            ['activation' => $activation] = $this->server->verify(
                $data['license_key'], $data['activation_token'], $data['domain'], ['ip' => $request->ip()],
            );
        } catch (LicenseServerException $e) {
            return $this->error($e->errorCode, $e->getMessage(), $e->status);
        }

        if ((int) $build->license_activation_id !== (int) $activation->id) {
            return $this->error('build_not_found', 'This build does not exist.', 404);
        }

        if ($build->hasTimedOut()) {
            $build->markFailed('The build did not finish in time. Please try again.');
        }

        return response()->json(['success' => true, 'data' => $this->statusData($build)]);
    }

    /**
     * Called by the GitHub Actions workflow with the finished APK (or the failure).
     */
    public function callback(Request $request, AndroidBuild $build): JsonResponse
    {
        if (blank(config('android_builds.callback_secret'))
            || ! hash_equals($build->callbackToken(), (string) $request->bearerToken())) {
            return $this->error('unauthorized', 'Invalid build token.', 401);
        }

        if (! $build->isQueued()) {
            return $this->error('build_closed', 'This build has already finished.', 409);
        }

        $data = $request->validate([
            'status' => ['required', 'in:ready,failed'],
            'message' => ['nullable', 'string', 'max:250'],
            'apk' => ['required_if:status,ready', 'file', 'max:'.(int) config('android_builds.max_apk_kilobytes')],
        ]);

        if ($data['status'] === AndroidBuild::FAILED) {
            $build->markFailed($data['message'] ?? 'The build failed.');

            return response()->json(['success' => true]);
        }

        $apk = $request->file('apk');
        $handle = fopen($apk->getRealPath(), 'rb');
        $magic = $handle ? fread($handle, 2) : '';

        if ($handle) {
            fclose($handle);
        }

        if ($magic !== 'PK') {
            return $this->error('invalid_apk', 'The uploaded file is not an APK.', 422);
        }

        $path = $apk->storeAs('android-builds', $build->id.'.apk', 'local');

        $build->update([
            'status' => AndroidBuild::READY,
            'apk_path' => $path,
            'apk_bytes' => $apk->getSize(),
            'completed_at' => now(),
        ]);

        return response()->json(['success' => true]);
    }

    public function download(AndroidBuild $build): StreamedResponse|JsonResponse
    {
        if ($build->status !== AndroidBuild::READY || ! $build->apk_path || ! Storage::disk('local')->exists($build->apk_path)) {
            return $this->error('build_unavailable', 'This app build is no longer available. Request a new one.', 404);
        }

        return Storage::disk('local')->download($build->apk_path, Str::slug($build->app_name ?: 'app').'.apk', [
            'Content-Type' => 'application/vnd.android.package-archive',
        ]);
    }

    /**
     * @return array{id: string, status: string, failure_reason: string|null, download_url: string|null, completed_at: string|null}
     */
    private function statusData(AndroidBuild $build): array
    {
        return [
            'id' => $build->id,
            'status' => $build->status,
            'failure_reason' => $build->failure_reason,
            'download_url' => $build->status === AndroidBuild::READY
                ? URL::temporarySignedRoute('api.v1.android-builds.download', now()->addMinutes(30), ['build' => $build->id])
                : null,
            'completed_at' => $build->completed_at?->toIso8601String(),
        ];
    }

    private function error(string $code, string $message, int $status): JsonResponse
    {
        return response()->json(['success' => false, 'code' => $code, 'message' => $message], $status);
    }
}
