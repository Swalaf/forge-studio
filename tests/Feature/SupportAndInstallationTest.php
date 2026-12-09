<?php

namespace Tests\Feature;

use App\Http\Controllers\Webhooks\FulfillsPaidOrder;
use App\Models\InstallationRequest;
use App\Models\License;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SupportAndInstallationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Notification::fake();
        Http::preventStrayRequests();
        Http::fake(['https://api.paystack.co/transaction/initialize' => Http::response([
            'status' => true, 'data' => ['authorization_url' => 'https://checkout.paystack.co/authorize/test'],
        ])]);
        config()->set('services.paystack.secret_key', 'sk_test_support');
        config()->set('services.paystack.currency', 'USD');
    }

    public function test_a_plain_purchase_includes_one_month_of_free_support(): void
    {
        $product = $this->product();

        $this->buy($product)->assertRedirect();
        app(FulfillsPaidOrder::class)->handle(Order::sole());

        $this->assertTrue(License::sole()->support_until->isSameDay(now()->addMonth()));
        $this->assertSame(10000, Order::sole()->total_cents);
    }

    public function test_checkout_adds_a_support_package_and_installation_split_like_a_sale_without_affiliate_cut(): void
    {
        $product = $this->product(['support_6m_cents' => 3000, 'support_12m_cents' => 5000, 'installation_fee_cents' => 2000]);
        User::factory()->create(['role' => 'customer', 'affiliate_code' => 'abcd1234']);

        $this->withCookie('forge_ref', 'abcd1234');
        $this->buy($product, ['support_package' => 12, 'installation' => '1'])->assertRedirect();

        $order = Order::sole();
        $item = OrderItem::sole();
        $this->assertSame(17000, $order->total_cents);
        $this->assertSame(12, $item->support_months);
        $this->assertSame(5000, $item->support_cents);
        $this->assertSame(2000, $item->installation_cents);
        // Affiliate earns 20% of the 10000 script price only.
        $this->assertSame(2000, $item->affiliate_cents);
        // Platform: 30% of 10000 + 30% of 7000 fees = 5100. Author: 7000 - 2000 + 4900 = 9900.
        $this->assertSame(5100, $item->commission_cents);
        $this->assertSame(9900, $item->author_share_cents);

        app(FulfillsPaidOrder::class)->handle($order);

        $this->assertTrue(License::sole()->support_until->isSameDay(now()->addMonths(13)));
        $request = InstallationRequest::sole();
        $this->assertSame('awaiting_details', $request->status);
        $this->assertSame($product->author_id, $request->owner_id);
    }

    public function test_unavailable_add_ons_are_refused(): void
    {
        $product = $this->product(['support_6m_cents' => 3000]);

        $this->buy($product, ['support_package' => 12])->assertSessionHasErrors('support_package');
        $this->buy($product, ['installation' => '1'])->assertSessionHasErrors('installation');
        $this->assertSame(0, Order::count());
    }

    public function test_renewing_support_extends_from_the_current_end_date(): void
    {
        $product = $this->product(['support_6m_cents' => 3000]);
        $customer = User::factory()->create(['role' => 'customer']);
        $license = License::create([
            'product_id' => $product->id, 'customer_id' => $customer->id, 'license_key' => 'FORGE-RENEW',
            'license_type' => 'regular', 'status' => 'active', 'support_until' => now()->addDays(10),
        ]);

        $this->actingAs($customer)->get(route('account.licenses.show', $license))->assertOk()->assertSee('6 months support');

        $this->actingAs($customer)->post(route('account.licenses.renew', $license), ['support_package' => 6, 'gateway' => 'paystack'])
            ->assertRedirect();
        $order = Order::sole();
        $this->assertSame('support', $order->type);
        $this->assertSame(3000, $order->total_cents);

        app(FulfillsPaidOrder::class)->handle($order);

        $this->assertTrue($license->fresh()->support_until->isSameDay(now()->addDays(10)->addMonths(6)));
        $this->assertSame(1, License::count());

        $this->actingAs($customer)->post(route('account.licenses.renew', $license), ['support_package' => 12, 'gateway' => 'paystack'])
            ->assertSessionHasErrors('support_package');
    }

    public function test_buyer_sends_details_and_owner_completes_the_installation(): void
    {
        $product = $this->product(['installation_fee_cents' => 2000]);
        $customer = User::factory()->create(['role' => 'customer']);
        $this->buy($product, ['installation' => '1'], $customer);
        app(FulfillsPaidOrder::class)->handle(Order::sole());
        $installation = InstallationRequest::sole();

        $this->actingAs($customer)->get(route('account.installations.index'))->assertOk()->assertSee('Waiting for your details');
        $this->actingAs($customer)->put(route('account.installations.update', $installation), [
            'site_url' => 'https://buyer.example.com', 'access_details' => 'cPanel: buyer / s3cret',
        ])->assertSessionHasNoErrors();

        $this->assertNotSame('cPanel: buyer / s3cret', $installation->fresh()->getRawOriginal('access_details'));

        $owner = $product->author;
        $stranger = User::factory()->create(['role' => 'author']);
        $this->actingAs($stranger)->post(route('author.installations.complete', $installation))->assertForbidden();
        $this->actingAs($stranger)->get(route('author.installations.index'))->assertOk()->assertDontSee('s3cret');

        $this->actingAs($owner)->get(route('author.installations.index'))->assertOk()->assertSee('cPanel: buyer / s3cret');
        $this->actingAs($owner)->post(route('author.installations.start', $installation))->assertSessionHasNoErrors();
        $this->actingAs($owner)->post(route('author.installations.complete', $installation), ['owner_notes' => 'Installed at /admin'])
            ->assertSessionHasNoErrors();

        $installation->refresh();
        $this->assertSame('completed', $installation->status);
        $this->assertNull($installation->access_details);
        $this->actingAs($customer)->get(route('account.installations.index'))->assertSee('Installed at /admin');
        $this->actingAs(User::factory()->create(['role' => 'admin']))->get(route('admin.installations.index', ['tab' => 'completed']))->assertOk()->assertSee($product->title);
    }

    public function test_authors_set_support_and_installation_prices(): void
    {
        $product = $this->product();

        $this->actingAs($product->author)->put(route('author.products.update', $product), [
            'title' => 'Nimbus', 'price_cents' => 10000, 'support_6m_cents' => 1500, 'support_12m_cents' => 2500, 'installation_fee_cents' => 2000,
        ])->assertSessionHasNoErrors();

        $product->refresh();
        $this->assertSame([6 => 1500, 12 => 2500], $product->supportPackages());
        $this->assertTrue($product->offersInstallation());
        $this->actingAs(User::factory()->create(['role' => 'customer']))->get(route('checkout.create', $product))
            ->assertOk()->assertSee('Add 12 months support')->assertSee('Install it for me');
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function product(array $overrides = []): Product
    {
        $product = Product::create($overrides + [
            'author_id' => User::factory()->create(['role' => 'author', 'commission_pct' => 70])->id,
            'title' => 'Nimbus', 'slug' => 'nimbus-'.uniqid(), 'price_cents' => 10000, 'status' => 'live', 'current_version' => '1.0.0',
        ]);
        Storage::disk('local')->put($product->downloadPath(), 'private release');

        return $product;
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function buy(Product $product, array $extra = [], ?User $buyer = null): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($buyer ?? User::factory()->create(['role' => 'customer']))
            ->post(route('checkout.store', $product), $extra + ['license_type' => 'regular', 'gateway' => 'paystack']);
    }
}
