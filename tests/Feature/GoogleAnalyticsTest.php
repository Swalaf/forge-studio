<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Support\Analytics;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GoogleAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    private function product(): Product
    {
        $author = User::factory()->create(['role' => 'author']);

        return Product::create([
            'author_id' => $author->id, 'title' => 'Nimbus', 'slug' => 'nimbus',
            'price_cents' => 2000, 'status' => 'live',
        ]);
    }

    public function test_no_tracking_code_when_no_id_is_set(): void
    {
        $this->get(route('market.show', $this->product()))
            ->assertOk()->assertDontSee('googletagmanager.com', false);
    }

    public function test_admin_can_save_the_measurement_id_and_pages_load_gtag(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->put(route('admin.settings.update'), ['google_analytics_id' => ' g-ab12cd34ef '])
            ->assertSessionHasNoErrors();
        $this->assertSame('G-AB12CD34EF', Setting::get(Analytics::SETTING));

        auth()->logout();
        $this->get(route('market.show', $this->product()))
            ->assertOk()
            ->assertSee('gtag/js?id=G-AB12CD34EF', false)
            ->assertSee("'view_item'", false);
    }

    public function test_invalid_measurement_id_is_rejected(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->put(route('admin.settings.update'), ['google_analytics_id' => 'UA-12345-1'])
            ->assertSessionHasErrors('google_analytics_id');
    }

    public function test_admin_visits_are_not_tracked(): void
    {
        Setting::put(Analytics::SETTING, 'G-AB12CD34EF');
        Analytics::forget();
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->get(route('market.show', $this->product()))
            ->assertOk()->assertDontSee('googletagmanager.com', false);
    }

    public function test_purchase_event_is_sent_once_for_a_paid_order(): void
    {
        Setting::put(Analytics::SETTING, 'G-AB12CD34EF');
        Analytics::forget();
        $customer = User::factory()->create(['role' => 'customer']);
        $product = $this->product();
        $order = Order::create([
            'customer_id' => $customer->id, 'status' => 'paid', 'type' => 'product',
            'subtotal_cents' => 3300, 'total_cents' => 3300, 'currency' => 'usd', 'payment_gateway' => 'bachs',
        ]);
        $order->items()->create([
            'product_id' => $product->id, 'description' => 'Nimbus', 'license_type' => 'regular',
            'unit_price_cents' => 2000, 'support_cents' => 300, 'installation_cents' => 1000,
        ]);

        $this->actingAs($customer)->get(route('checkout.success', $order))
            ->assertOk()->assertSee("'purchase'", false)->assertSee('"transaction_id"', false)->assertSee('33');
        $this->actingAs($customer)->get(route('checkout.success', $order))
            ->assertOk()->assertDontSee("'purchase'", false);
    }
}
