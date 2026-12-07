<?php

namespace Tests\Feature;

use App\Models\AndroidBuild;
use App\Models\License;
use App\Models\Product;
use App\Models\User;
use App\Services\Licensing\LicenseSigner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AndroidBuildApiTest extends TestCase
{
    use RefreshDatabase;

    /** What the faked GitHub API answers to a workflow dispatch. */
    private int $githubStatus = 204;

    private const GOOGLE_SERVICES = '{"project_info":{"project_id":"buyer-sms"},"client":[{"client_info":{"android_client_info":{"package_name":"com.httpsms"}}}]}';

    protected function setUp(): void
    {
        parent::setUp();

        $pair = LicenseSigner::generateKeyPair();
        config()->set('licensing.signing_secret_key', $pair['secret']);
        config()->set('licensing.signing_public_key', $pair['public']);
        config()->set('android_builds.github_token', 'ghp_test');
        config()->set('android_builds.callback_secret', 'callback-secret');
        config()->set('android_builds.products', [
            'sandroid-sms' => ['repository' => 'seller/sandroid-sms', 'workflow' => 'build-buyer-apk.yml', 'ref' => 'main'],
        ]);

        Http::fake(['api.github.com/*' => fn () => Http::response(
            $this->githubStatus === 204 ? null : ['message' => 'Bad credentials'],
            $this->githubStatus,
        )]);
        Storage::fake('local');
    }

    public function test_an_activated_installation_can_order_its_app_and_download_it_when_the_workflow_reports_back(): void
    {
        ['license' => $license, 'token' => $token] = $this->activatedInstallation();

        $response = $this->postJson(route('api.v1.android-builds.store'), $this->orderPayload($license, $token))
            ->assertAccepted()
            ->assertJsonPath('data.status', 'queued')
            ->assertJsonPath('data.download_url', null);

        $build = AndroidBuild::findOrFail($response->json('data.id'));
        $this->assertSame('https://sms.buyer.com', $build->server_url);

        Http::assertSent(function (HttpRequest $request) use ($build) {
            return $request->url() === 'https://api.github.com/repos/seller/sandroid-sms/actions/workflows/build-buyer-apk.yml/dispatches'
                && $request->hasHeader('Authorization', 'Bearer ghp_test')
                && $request['inputs']['build_id'] === $build->id
                && $request['inputs']['server_url'] === 'https://sms.buyer.com'
                && base64_decode($request['inputs']['google_services_b64']) === self::GOOGLE_SERVICES;
        });

        $this->post(route('api.v1.android-builds.callback', $build), [
            'status' => 'ready',
            'apk' => UploadedFile::fake()->createWithContent('app-release.apk', "PK\x03\x04fake-apk"),
        ], ['Authorization' => 'Bearer '.$build->callbackToken()])->assertOk();

        $downloadUrl = $this->postJson(route('api.v1.android-builds.status', $build), [
            'license_key' => $license->license_key, 'activation_token' => $token, 'domain' => 'sms.buyer.com',
        ])->assertOk()
            ->assertJsonPath('data.status', 'ready')
            ->json('data.download_url');

        $this->get($downloadUrl)->assertOk()->assertDownload('buyer-sms.apk');
    }

    public function test_the_callback_rejects_a_wrong_token_and_non_apk_uploads(): void
    {
        $build = $this->queuedBuild();

        $this->post(route('api.v1.android-builds.callback', $build), ['status' => 'failed'], ['Authorization' => 'Bearer forged'])
            ->assertUnauthorized();

        $this->post(route('api.v1.android-builds.callback', $build), [
            'status' => 'ready',
            'apk' => UploadedFile::fake()->createWithContent('app.apk', '<?php echo 1;'),
        ], ['Authorization' => 'Bearer '.$build->callbackToken(), 'Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonPath('code', 'invalid_apk');

        $this->assertTrue($build->fresh()->isQueued());
    }

    public function test_a_failed_workflow_is_reported_to_the_installation(): void
    {
        $build = $this->queuedBuild();

        $this->post(route('api.v1.android-builds.callback', $build), ['status' => 'failed', 'message' => 'Gradle build failed'], [
            'Authorization' => 'Bearer '.$build->callbackToken(),
        ])->assertOk();

        $this->assertSame(AndroidBuild::FAILED, $build->fresh()->status);
        $this->assertSame('Gradle build failed', $build->fresh()->failure_reason);
    }

    public function test_orders_are_refused_without_a_valid_activation_or_for_another_domain(): void
    {
        ['license' => $license, 'token' => $token] = $this->activatedInstallation();

        $this->postJson(route('api.v1.android-builds.store'), ['activation_token' => 'stolen'] + $this->orderPayload($license, $token))
            ->assertForbidden()->assertJsonPath('code', 'activation_not_found');

        $this->postJson(route('api.v1.android-builds.store'), ['server_url' => 'https://other-site.com'] + $this->orderPayload($license, $token))
            ->assertUnprocessable()->assertJsonPath('code', 'server_url_mismatch');

        Http::assertNothingSent();
        $this->assertDatabaseCount('android_builds', 0);
    }

    public function test_another_installation_cannot_read_someone_elses_build(): void
    {
        $build = $this->queuedBuild();
        ['license' => $otherLicense, 'token' => $otherToken] = $this->activatedInstallation('other.buyer.com');

        $this->postJson(route('api.v1.android-builds.status', $build), [
            'license_key' => $otherLicense->license_key, 'activation_token' => $otherToken, 'domain' => 'other.buyer.com',
        ])->assertNotFound()->assertJsonPath('code', 'build_not_found');
    }

    public function test_daily_build_limit_is_enforced(): void
    {
        config()->set('android_builds.max_builds_per_day', 1);
        ['license' => $license, 'token' => $token] = $this->activatedInstallation();

        $this->postJson(route('api.v1.android-builds.store'), $this->orderPayload($license, $token))->assertAccepted();
        $this->postJson(route('api.v1.android-builds.store'), $this->orderPayload($license, $token))
            ->assertTooManyRequests()->assertJsonPath('code', 'build_limit_reached');
    }

    public function test_a_github_outage_fails_the_build_instead_of_leaving_it_queued(): void
    {
        $this->githubStatus = 401;
        ['license' => $license, 'token' => $token] = $this->activatedInstallation();

        $this->postJson(route('api.v1.android-builds.store'), $this->orderPayload($license, $token))
            ->assertStatus(502)->assertJsonPath('code', 'build_unavailable');

        $this->assertSame(AndroidBuild::FAILED, AndroidBuild::sole()->status);
    }

    public function test_prune_expires_old_apks_and_closes_builds_that_never_finished(): void
    {
        $build = $this->queuedBuild();
        Storage::disk('local')->put('android-builds/old.apk', 'PK');
        $old = AndroidBuild::create($build->only(['license_id', 'license_activation_id', 'product_id', 'domain', 'server_url', 'app_name']) + [
            'status' => AndroidBuild::READY, 'apk_path' => 'android-builds/old.apk', 'completed_at' => now()->subDays(8),
        ]);

        $this->travel(2)->hours();
        $this->artisan('android-builds:prune')->assertSuccessful();

        $this->assertSame(AndroidBuild::EXPIRED, $old->fresh()->status);
        Storage::disk('local')->assertMissing('android-builds/old.apk');
        $this->assertSame(AndroidBuild::FAILED, $build->fresh()->status);
    }

    /**
     * @return array{license: License, token: string}
     */
    private function activatedInstallation(string $domain = 'sms.buyer.com'): array
    {
        $product = Product::firstOrCreate(['slug' => 'sandroid-sms'], [
            'author_id' => User::factory()->create(['role' => 'author'])->id,
            'title' => 'Sandroid SMS', 'price_cents' => 4900, 'status' => 'live', 'current_version' => '1.0.0',
        ]);

        $license = License::create([
            'product_id' => $product->id,
            'customer_id' => User::factory()->create(['role' => 'customer'])->id,
            'license_key' => 'FORGE-'.strtoupper(bin2hex(random_bytes(8))),
            'license_type' => 'regular',
            'status' => 'active',
        ]);

        $token = $this->postJson(route('api.v1.licenses.activate'), [
            'license_key' => $license->license_key, 'product' => 'sandroid-sms', 'domain' => $domain,
        ])->assertCreated()->json('activation_token');

        return ['license' => $license, 'token' => $token];
    }

    /**
     * @return array<string, string>
     */
    private function orderPayload(License $license, string $token): array
    {
        return [
            'license_key' => $license->license_key,
            'activation_token' => $token,
            'product' => 'sandroid-sms',
            'domain' => 'sms.buyer.com',
            'server_url' => 'https://sms.buyer.com',
            'app_name' => 'Buyer SMS',
            'google_services' => self::GOOGLE_SERVICES,
        ];
    }

    private function queuedBuild(): AndroidBuild
    {
        ['license' => $license, 'token' => $token] = $this->activatedInstallation();
        $id = $this->postJson(route('api.v1.android-builds.store'), $this->orderPayload($license, $token))->json('data.id');

        return AndroidBuild::findOrFail($id);
    }
}
