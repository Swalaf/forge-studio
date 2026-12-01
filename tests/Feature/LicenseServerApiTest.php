<?php

namespace Tests\Feature;

use App\Models\License;
use App\Models\Product;
use App\Models\User;
use App\Services\Licensing\LicenseSigner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LicenseServerApiTest extends TestCase
{
    use RefreshDatabase;

    private string $publicKey;

    protected function setUp(): void
    {
        parent::setUp();

        $pair = LicenseSigner::generateKeyPair();
        config()->set('licensing.signing_secret_key', $pair['secret']);
        config()->set('licensing.signing_public_key', $pair['public']);
        $this->publicKey = base64_decode($pair['public']);
    }

    public function test_activation_returns_a_signed_payload_and_the_token_verifies_on_that_domain(): void
    {
        $license = $this->createLicense();

        $activation = $this->postJson(route('api.v1.licenses.activate'), [
            'license_key' => strtolower($license->license_key),
            'product' => 'nimbus',
            'domain' => 'https://www.Shop.Example.com/admin',
            'version' => '1.0.0',
        ])->assertCreated()
            ->assertJsonPath('data.valid', true)
            ->assertJsonPath('data.domain', 'shop.example.com');

        $signed = $activation->json('signed');
        $this->assertTrue(sodium_crypto_sign_verify_detached(
            LicenseSigner::base64UrlDecode($signed['signature']), $signed['payload'], $this->publicKey,
        ));
        $this->assertSame('shop.example.com', json_decode(LicenseSigner::base64UrlDecode($signed['payload']), true)['domain']);

        $this->postJson(route('api.v1.licenses.verify'), [
            'license_key' => $license->license_key,
            'activation_token' => $activation->json('activation_token'),
            'domain' => 'shop.example.com',
        ])->assertOk()->assertJsonPath('data.valid', true);

        $this->postJson(route('api.v1.licenses.verify'), [
            'license_key' => $license->license_key,
            'activation_token' => $activation->json('activation_token'),
            'domain' => 'stolen-copy.com',
        ])->assertForbidden()->assertJsonPath('code', 'domain_mismatch');

        $this->assertDatabaseHas('license_events', ['license_id' => $license->id, 'event' => 'activated', 'domain' => 'shop.example.com']);
    }

    public function test_activation_limit_is_enforced_but_reinstalls_and_development_hosts_do_not_use_a_slot(): void
    {
        $license = $this->createLicense(['max_activations' => 1]);

        $this->activate($license, 'first.com')->assertCreated();
        $this->activate($license, 'first.com')->assertCreated();
        $this->activate($license, 'staging.test')->assertCreated();
        $this->activate($license, 'localhost:8000')->assertCreated();

        $this->activate($license, 'second.com')
            ->assertStatus(409)->assertJsonPath('code', 'activation_limit_reached');

        $this->assertSame(1, $license->fresh()->usedActivationCount());
        $this->assertSame(3, $license->activeActivations()->count());
    }

    public function test_deactivating_from_the_installation_frees_the_slot(): void
    {
        $license = $this->createLicense(['max_activations' => 1]);
        $token = $this->activate($license, 'first.com')->json('activation_token');

        $this->postJson(route('api.v1.licenses.deactivate'), [
            'license_key' => $license->license_key, 'activation_token' => $token,
        ])->assertOk()->assertJsonPath('data.deactivated', true);

        $this->activate($license, 'second.com')->assertCreated();
        $this->postJson(route('api.v1.licenses.verify'), [
            'license_key' => $license->license_key, 'activation_token' => $token, 'domain' => 'first.com',
        ])->assertForbidden()->assertJsonPath('code', 'activation_not_found');
    }

    public function test_unknown_keys_and_keys_for_another_product_are_refused(): void
    {
        $license = $this->createLicense();

        $this->postJson(route('api.v1.licenses.activate'), [
            'license_key' => 'FORGE-NOPE0-NOPE0-NOPE0-NOPE0', 'product' => 'nimbus', 'domain' => 'shop.com',
        ])->assertNotFound()->assertJsonPath('code', 'invalid_key');

        $this->postJson(route('api.v1.licenses.activate'), [
            'license_key' => $license->license_key, 'product' => 'some-other-script', 'domain' => 'shop.com',
        ])->assertStatus(422)->assertJsonPath('code', 'product_mismatch');

        $this->assertSame(0, $license->activations()->count());
    }

    public function test_suspended_revoked_and_expired_licences_fail_verification_with_their_reason(): void
    {
        foreach ([
            'suspended' => ['status' => 'suspended'],
            'revoked' => ['status' => 'revoked'],
            'expired' => ['expires_at' => now()->subDay()],
        ] as $code => $change) {
            $license = $this->createLicense();
            $token = $this->activate($license, 'shop.com')->json('activation_token');
            $license->update($change);

            $response = $this->postJson(route('api.v1.licenses.verify'), [
                'license_key' => $license->license_key, 'activation_token' => $token, 'domain' => 'shop.com',
            ])->assertForbidden()->assertJsonPath('code', $code)->assertJsonPath('data.valid', false);

            $this->assertNotNull($response->json('signed.signature'));
            $this->activate($license, 'other.com')->assertForbidden()->assertJsonPath('code', $code);
        }
    }

    public function test_grace_period_never_extends_past_the_licence_expiry(): void
    {
        $license = $this->createLicense(['grace_days' => 7, 'expires_at' => now()->addDays(2)]);

        $graceUntil = $this->activate($license, 'shop.com')->json('data.grace_until');

        $this->assertTrue(now()->addDays(2)->greaterThanOrEqualTo($graceUntil));
    }

    public function test_only_licences_with_update_access_get_a_download_link(): void
    {
        Storage::fake('local');
        $license = $this->createLicense();
        Storage::disk('local')->put($license->product->downloadPath(), 'release 2.0');
        $token = $this->activate($license, 'shop.com')->json('activation_token');
        $check = fn () => $this->postJson(route('api.v1.updates.check'), [
            'license_key' => $license->license_key, 'activation_token' => $token,
            'domain' => 'shop.com', 'version' => '1.0.0',
        ]);

        $url = $check()->assertOk()->assertJsonPath('update_available', true)->json('download_url');
        $this->assertSame('release 2.0', $this->get($url)->assertOk()->streamedContent());

        $license->update(['updates_access' => false]);
        $check()->assertForbidden()->assertJsonPath('code', 'updates_not_included');
        $this->get($url)->assertForbidden();
    }

    public function test_update_download_links_cannot_be_forged(): void
    {
        $license = $this->createLicense();
        $this->activate($license, 'shop.com');

        $this->get('/api/v1/updates/'.$license->activations()->first()->id.'/download')->assertForbidden();
    }

    public function test_activation_is_rolled_back_when_the_reply_cannot_be_signed(): void
    {
        $this->withoutExceptionHandling();
        config()->set('licensing.signing_secret_key', 'damaged-key');
        $license = $this->createLicense();

        try {
            $this->activate($license, 'shop.com');
            $this->fail('Expected the damaged signing key to abort the activation.');
        } catch (\RuntimeException) {
            // The reply could not be built.
        }

        $this->assertSame(0, $license->activations()->count());
        $this->assertDatabaseMissing('license_events', ['license_id' => $license->id, 'event' => 'activated']);
    }

    public function test_licence_endpoints_are_rate_limited_per_key(): void
    {
        config()->set('licensing.rate_limit_per_key', 2);
        $license = $this->createLicense();

        $this->activate($license, 'a.com')->assertCreated();
        $this->activate($license, 'a.com')->assertCreated();
        $this->activate($license, 'a.com')->assertTooManyRequests();
    }

    private function activate(License $license, string $domain): \Illuminate\Testing\TestResponse
    {
        return $this->postJson(route('api.v1.licenses.activate'), [
            'license_key' => $license->license_key, 'product' => 'nimbus', 'domain' => $domain,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createLicense(array $overrides = []): License
    {
        $product = Product::firstOrCreate(['slug' => 'nimbus'], [
            'author_id' => User::factory()->create(['role' => 'author'])->id,
            'title' => 'Nimbus', 'price_cents' => 8900, 'status' => 'live', 'current_version' => '2.0.0',
        ]);

        return License::create($overrides + [
            'product_id' => $product->id,
            'customer_id' => User::factory()->create(['role' => 'customer'])->id,
            'license_key' => 'FORGE-'.strtoupper(bin2hex(random_bytes(8))),
            'license_type' => 'regular',
            'status' => 'active',
        ]);
    }
}
