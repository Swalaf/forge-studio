<?php

namespace Tests\Feature;

use App\Models\License;
use App\Models\LicenseActivation;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LicenseManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_issues_an_annual_licence_linked_to_an_existing_customer(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $customer = User::factory()->create(['role' => 'customer', 'email' => 'buyer@example.com']);
        $product = $this->product();

        $this->actingAs($admin)->post(route('admin.licenses.store'), $this->licenceForm([
            'product_id' => $product->id, 'customer_email' => 'Buyer@Example.com', 'purchase_reference' => 'INV-1001',
            'term' => 'annual', 'activation_limit' => 'custom', 'custom_activations' => 3,
        ]))->assertRedirect();

        $license = License::sole();
        $this->assertSame($customer->id, $license->customer_id);
        $this->assertMatchesRegularExpression('/^FORGE(-[0-9A-HJKMNP-TV-Z]{5}){4}$/', $license->license_key);
        $this->assertSame(3, $license->max_activations);
        $this->assertTrue($license->expires_at->isSameDay(now()->addYear()));
        $this->assertSame('INV-1001', $license->purchase_reference);
        $this->assertDatabaseHas('license_events', ['license_id' => $license->id, 'event' => 'issued', 'actor_id' => $admin->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'license.issued', 'subject_id' => $license->id]);
    }

    public function test_admin_can_issue_to_a_buyer_without_an_account_and_with_unlimited_activations(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']))->post(route('admin.licenses.store'), $this->licenceForm([
            'product_id' => $this->product()->id, 'licensee_name' => 'Acme Ltd', 'customer_email' => 'ops@acme.test',
            'activation_limit' => 'unlimited',
        ]))->assertRedirect();

        $license = License::sole();
        $this->assertNull($license->customer_id);
        $this->assertSame('Acme Ltd', $license->holderName());
        $this->assertNull($license->max_activations);
        $this->assertNull($license->expires_at);
    }

    public function test_custom_term_requires_a_future_expiry_date(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']))->post(route('admin.licenses.store'), $this->licenceForm([
            'product_id' => $this->product()->id, 'customer_email' => 'a@b.com', 'term' => 'custom', 'expires_at' => null,
        ]))->assertSessionHasErrors('expires_at');

        $this->assertSame(0, License::count());
    }

    public function test_admin_licence_pages_render_and_search_by_domain(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $license = $this->license();
        $this->activation($license, 'findme.com');
        $this->actingAs($admin)->post(route('admin.licenses.suspend', $license), ['reason' => 'Chargeback']);
        $other = $this->license();

        $this->actingAs($admin)->get(route('admin.licenses.index', ['tab' => 'all', 'q' => 'findme']))
            ->assertOk()->assertSee($license->license_key)->assertDontSee($other->license_key);
        $this->actingAs($admin)->get(route('admin.licenses.create'))->assertOk();
        $this->actingAs($admin)->get(route('admin.licenses.show', $license))
            ->assertOk()->assertSee('findme.com')->assertSee('Chargeback');
        $this->actingAs($admin)->get(route('admin.licenses.client'))->assertDownload('ForgeLicenseClient.php');
    }

    public function test_only_admins_can_manage_licences(): void
    {
        $license = $this->license();
        $customer = $license->customer;

        $this->actingAs($customer)->get(route('admin.licenses.show', $license))->assertForbidden();
        $this->actingAs($customer)->post(route('admin.licenses.revoke', $license))->assertForbidden();
        $this->assertSame('active', $license->fresh()->status);
    }

    public function test_revoking_deactivates_every_installation_and_restore_requires_reactivation(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $license = $this->license();
        $activation = $this->activation($license, 'shop.com');

        $this->actingAs($admin)->post(route('admin.licenses.revoke', $license), ['reason' => 'Refunded'])->assertRedirect();

        $this->assertSame('revoked', $license->fresh()->status);
        $this->assertSame('Refunded', $license->fresh()->revocation_reason);
        $this->assertNotNull($activation->fresh()->deactivated_at);

        $this->actingAs($admin)->post(route('admin.licenses.restore', $license))->assertRedirect();
        $this->assertTrue($license->fresh()->isUsable());
        $this->assertNotNull($activation->fresh()->deactivated_at);
    }

    public function test_suspension_is_temporary_and_keeps_installations(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $license = $this->license();
        $activation = $this->activation($license, 'shop.com');

        $this->actingAs($admin)->post(route('admin.licenses.suspend', $license), ['reason' => 'Chargeback'])->assertRedirect();
        $this->assertSame('suspended', $license->fresh()->validationState());

        $this->actingAs($admin)->post(route('admin.licenses.unsuspend', $license))->assertRedirect();
        $this->assertSame('valid', $license->fresh()->validationState());
        $this->assertNull($activation->fresh()->deactivated_at);
    }

    public function test_reset_transfer_and_key_regeneration(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $newOwner = User::factory()->create(['role' => 'customer', 'email' => 'new@example.com']);
        $license = $this->license();
        $oldKey = $license->license_key;
        $this->activation($license, 'one.com');
        $this->activation($license, 'two.com');

        $this->actingAs($admin)->post(route('admin.licenses.reset-activations', $license))->assertSessionHas('status', '2 activations reset.');
        $this->assertSame(0, $license->activeActivations()->count());

        $this->activation($license, 'three.com');
        $this->actingAs($admin)->post(route('admin.licenses.transfer', $license), [
            'email' => 'new@example.com', 'reset_activations' => '1',
        ])->assertRedirect();
        $this->assertSame($newOwner->id, $license->fresh()->customer_id);
        $this->assertSame(0, $license->activeActivations()->count());

        $this->actingAs($admin)->post(route('admin.licenses.regenerate-key', $license))->assertRedirect();
        $this->assertNotSame($oldKey, $license->fresh()->license_key);
        $this->assertDatabaseHas('license_events', ['license_id' => $license->id, 'event' => 'transferred']);
    }

    public function test_renewing_a_monthly_licence_extends_from_its_current_expiry(): void
    {
        $license = $this->license(['term' => 'monthly', 'expires_at' => now()->addDays(10)]);

        $this->actingAs(User::factory()->create(['role' => 'admin']))->post(route('admin.licenses.renew', $license))->assertRedirect();

        $this->assertTrue($license->fresh()->expires_at->isSameDay(now()->addDays(10)->addMonth()));
    }

    public function test_customer_can_move_their_licence_to_a_new_domain_only_when_allowed(): void
    {
        $license = $this->license();
        $activation = $this->activation($license, 'old.com');
        $customer = $license->customer;

        $this->actingAs($customer)->get(route('account.licenses.show', $license))->assertOk()->assertSee('old.com');

        $license->update(['allow_reactivation' => false]);
        $this->actingAs($customer)->post(route('account.licenses.activations.deactivate', [$license, $activation]))
            ->assertSessionHasErrors('activation');
        $this->assertNull($activation->fresh()->deactivated_at);

        $license->update(['allow_reactivation' => true]);
        $this->actingAs($customer)->post(route('account.licenses.activations.deactivate', [$license, $activation]))
            ->assertSessionHasNoErrors();
        $this->assertNotNull($activation->fresh()->deactivated_at);
    }

    public function test_customers_cannot_see_or_change_another_customers_licence(): void
    {
        $license = $this->license();
        $activation = $this->activation($license, 'theirs.com');
        $other = User::factory()->create(['role' => 'customer']);

        $this->actingAs($other)->get(route('account.licenses.show', $license))->assertForbidden();
        $this->actingAs($other)->post(route('account.licenses.activations.deactivate', [$license, $activation]))->assertForbidden();
        $this->assertNull($activation->fresh()->deactivated_at);
    }

    public function test_customer_cannot_self_renew_a_suspended_or_revoked_licence(): void
    {
        foreach (['suspended', 'revoked'] as $status) {
            $license = $this->license(['status' => $status]);

            $this->actingAs($license->customer)->post(route('account.licenses.renew', $license))->assertSessionHasErrors('license');
            $this->assertSame($status, $license->fresh()->status);
        }
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function licenceForm(array $overrides): array
    {
        return $overrides + [
            'license_type' => 'regular', 'term' => 'lifetime', 'activation_limit' => '1',
            'grace_days' => 7, 'updates_access' => '1', 'allow_reactivation' => '1',
        ];
    }

    private function product(): Product
    {
        return Product::firstOrCreate(['slug' => 'nimbus'], [
            'author_id' => User::factory()->create(['role' => 'author'])->id,
            'title' => 'Nimbus', 'price_cents' => 8900, 'status' => 'live', 'current_version' => '1.0.0',
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function license(array $overrides = []): License
    {
        return License::create($overrides + [
            'product_id' => $this->product()->id,
            'customer_id' => User::factory()->create(['role' => 'customer'])->id,
            'license_key' => 'FORGE-'.strtoupper(bin2hex(random_bytes(8))),
            'license_type' => 'regular', 'status' => 'active', 'max_activations' => 5,
        ]);
    }

    private function activation(License $license, string $domain): LicenseActivation
    {
        return $license->activations()->create([
            'domain' => $domain, 'token_hash' => hash('sha256', $domain.random_int(0, PHP_INT_MAX)), 'activated_at' => now(),
        ]);
    }
}
