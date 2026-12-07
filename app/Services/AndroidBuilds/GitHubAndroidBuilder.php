<?php

namespace App\Services\AndroidBuilds;

use App\Models\AndroidBuild;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Starts the product's "build-buyer-apk" GitHub Actions workflow for one build.
 */
class GitHubAndroidBuilder
{
    public function supports(string $productSlug): bool
    {
        return is_array(config("android_builds.products.{$productSlug}"))
            && filled(config('android_builds.github_token'))
            && filled(config('android_builds.callback_secret'));
    }

    /**
     * @throws RuntimeException when GitHub does not accept the dispatch
     */
    public function dispatch(AndroidBuild $build, string $productSlug, string $googleServicesJson): void
    {
        /** @var array{repository: string, workflow: string, ref: string} $target */
        $target = config("android_builds.products.{$productSlug}");

        try {
            $response = Http::baseUrl('https://api.github.com')
                ->withToken((string) config('android_builds.github_token'))
                ->withHeaders(['Accept' => 'application/vnd.github+json', 'X-GitHub-Api-Version' => '2022-11-28'])
                ->connectTimeout(5)
                ->timeout(15)
                ->post("/repos/{$target['repository']}/actions/workflows/{$target['workflow']}/dispatches", [
                    'ref' => $target['ref'],
                    'inputs' => [
                        'build_id' => $build->id,
                        'server_url' => $build->server_url,
                        'app_name' => $build->app_name,
                        'callback_url' => route('api.v1.android-builds.callback', $build),
                        'google_services_b64' => base64_encode($googleServicesJson),
                    ],
                ]);
        } catch (ConnectionException $e) {
            throw new RuntimeException('GitHub could not be reached: '.$e->getMessage(), previous: $e);
        }

        if (! $response->successful()) {
            throw new RuntimeException('GitHub refused the build ('.$response->status().'): '.mb_substr($response->body(), 0, 200));
        }
    }
}
