<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CheckoutAccountTypeTest extends TestCase
{
    use RefreshDatabase;

    public function test_developers_and_admins_get_a_clear_message_instead_of_a_bare_403(): void
    {
        $product = $this->product();

        foreach (['author' => 'developer', 'admin' => 'admin'] as $role => $label) {
            $this->actingAs(User::factory()->create(['role' => $role]))
                ->get(route('checkout.create', $product))
                ->assertForbidden()
                ->assertSee('Purchases need a customer account')
                ->assertSee($label)
                ->assertSee('Sign out and continue as a customer');
        }

        $this->actingAs(User::factory()->create(['role' => 'author']))
            ->post(route('checkout.store', $product), ['license_type' => 'regular', 'gateway' => 'stripe'])
            ->assertForbidden()->assertSee('Purchases need a customer account');
        $this->assertSame(0, Order::count());
    }

    public function test_signing_out_from_that_page_returns_to_the_checkout_and_only_to_this_site(): void
    {
        $product = $this->product();
        $path = route('checkout.create', $product, false);

        $this->actingAs(User::factory()->create(['role' => 'author']))
            ->post(route('logout'), ['next' => $path])->assertRedirect($path);
        $this->assertGuest();

        $this->get($path)->assertRedirect(route('login'));

        $this->actingAs(User::factory()->create(['role' => 'author']))
            ->post(route('logout'), ['next' => '//evil.example.com'])->assertRedirect('/');
    }

    public function test_customers_still_reach_checkout(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'customer']))
            ->get(route('checkout.create', $this->product()))->assertOk()->assertDontSee('Purchases need a customer account');
    }

    private function product(): Product
    {
        return Product::create([
            'author_id' => User::factory()->create(['role' => 'author'])->id,
            'title' => 'Nimbus', 'slug' => 'nimbus-'.uniqid(), 'price_cents' => 1000, 'status' => 'live', 'current_version' => '1.0.0',
        ]);
    }
}
