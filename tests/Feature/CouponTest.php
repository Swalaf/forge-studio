<?php

namespace Tests\Feature;

use App\Models\Coupon;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CouponTest extends TestCase
{
    use RefreshDatabase;

    private function product(array $attributes = []): Product
    {
        Storage::fake('local');
        config(['services.bachs.secret_key' => 'sk_sandbox_x', 'services.bachs.currency' => 'USD']);
        Http::fake(['*' => Http::response(['checkout_id' => 'cs_1', 'checkout_url' => 'https://pay.example/1'])]);
        $product = Product::create($attributes + [
            'author_id' => User::factory()->create(['role' => 'author', 'commission_pct' => 70])->id, 'title' => 'Nimbus', 'slug' => 'nimbus',
            'price_cents' => 5000, 'support_6m_cents' => 1000, 'status' => 'live', 'current_version' => '1.0.0',
        ]);
        Storage::disk('local')->put($product->downloadPath(), 'zip');

        return $product;
    }

    private function coupon(array $attributes = []): Coupon
    {
        return Coupon::create($attributes + ['code' => 'LAUNCH20', 'type' => 'percent', 'value' => 20])->refresh();
    }

    private function customer(): User
    {
        return User::factory()->create(['role' => 'customer']);
    }

    private function buy(Product $product, User $customer, string $code): TestResponse
    {
        return $this->actingAs($customer)->post(route('checkout.store', $product), [
            'license_type' => 'regular', 'gateway' => 'bachs', 'support_package' => 6, 'coupon' => $code,
        ]);
    }

    private function usedBy(Coupon $coupon, User $customer, string $status = 'paid'): Order
    {
        return Order::create(['customer_id' => $customer->id, 'status' => $status, 'coupon_id' => $coupon->id, 'total_cents' => 100]);
    }

    public function test_code_comes_off_the_licence_but_not_support_and_shares_are_split_on_the_paid_price(): void
    {
        $product = $this->product();
        $coupon = $this->coupon();

        $this->buy($product, $this->customer(), ' launch20 ')->assertRedirect('https://pay.example/1');

        $order = Order::sole();
        $this->assertSame([6000, 1000, 5000], [$order->subtotal_cents, $order->discount_cents, $order->total_cents]);
        $this->assertSame([$coupon->id, 'LAUNCH20'], [$order->coupon_id, $order->coupon_code]);
        $item = $order->items()->sole();
        $this->assertSame([4000, 3500, 1500], [$item->unit_price_cents, $item->author_share_cents, $item->commission_cents]);
        Http::assertSent(fn ($request) => $request['pricing']['amount'] === '50.00');
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function unusable(): array
    {
        return [
            'paused' => [['is_active' => false], 'This code is not active.'],
            'expired' => [['ends_at' => '2020-01-01 00:00:00'], 'This code has expired.'],
        ];
    }

    #[DataProvider('unusable')]
    public function test_unusable_code_stops_the_order(array $attributes, string $message): void
    {
        $this->coupon($attributes);

        $this->buy($this->product(), $this->customer(), 'LAUNCH20')->assertSessionHasErrors(['coupon' => $message]);

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_unknown_code_stops_the_order(): void
    {
        $this->buy($this->product(), $this->customer(), 'NOPE')->assertSessionHasErrors('coupon');

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_code_for_another_product_is_refused(): void
    {
        $other = Product::create(['author_id' => User::factory()->create()->id, 'title' => 'Other', 'slug' => 'other', 'price_cents' => 1000, 'status' => 'live']);
        $coupon = $this->coupon(['product_id' => $other->id]);

        $this->assertSame('This code does not apply to this product.', $coupon->problemFor($this->product(), $this->customer()));
    }

    public function test_limited_code_counts_paid_and_recent_unpaid_orders(): void
    {
        $product = $this->product();
        $coupon = $this->coupon(['max_uses' => 2]);
        $this->usedBy($coupon, $this->customer());
        $pending = $this->usedBy($coupon, $this->customer(), 'pending');

        $this->assertSame('This code has been fully used.', $coupon->problemFor($product, $this->customer()));
        $this->assertNull($coupon->problemFor($product, $pending->customer));

        $this->travel(3)->hours();
        $this->assertSame(1, $coupon->usesLeft());
    }

    public function test_code_works_once_per_customer(): void
    {
        $customer = $this->customer();
        $coupon = $this->coupon();
        $this->usedBy($coupon, $customer);

        $this->assertSame('You have already used this code.', $coupon->problemFor($this->product(), $customer));
        $this->assertNull($coupon->problemFor(Product::sole(), $this->customer()));
    }

    public function test_first_purchase_code_is_refused_for_returning_buyers(): void
    {
        $customer = $this->customer();
        Order::create(['customer_id' => $customer->id, 'status' => 'paid', 'total_cents' => 100]);
        $coupon = $this->coupon(['first_purchase_only' => true]);

        $this->assertSame('This code is for first purchases only.', $coupon->problemFor($this->product(), $customer));
    }

    public function test_discount_never_takes_the_licence_below_one_dollar(): void
    {
        $coupon = $this->coupon(['type' => 'fixed', 'value' => 9000]);

        $this->assertSame(4900, $coupon->discountCents(5000));
        $this->assertSame(0, $coupon->discountCents(50));
    }

    public function test_checkout_can_check_a_code_before_paying(): void
    {
        $product = $this->product();
        $this->coupon();
        $this->actingAs($this->customer());

        $this->postJson(route('checkout.coupon', $product), ['code' => 'launch20'])->assertOk()->assertJson(['code' => 'LAUNCH20', 'type' => 'percent', 'value' => 20]);
        $this->postJson(route('checkout.coupon', $product), ['code' => 'nope'])->assertUnprocessable();
    }

    public function test_code_in_a_link_is_filled_in_at_checkout(): void
    {
        $product = $this->product();
        $this->coupon();

        $this->actingAs($this->customer())->get(route('market.show', $product).'?coupon=launch20');

        $this->get(route('checkout.create', $product))->assertSee('value="LAUNCH20"', false);
    }

    public function test_only_advertised_running_codes_show_on_the_product_page(): void
    {
        $product = $this->product();
        $this->coupon(['code' => 'SECRET']);
        $this->coupon(['code' => 'ENDED', 'is_advertised' => true, 'ends_at' => now()->subHour()]);
        $this->coupon(['code' => 'PUBLIC', 'is_advertised' => true, 'max_uses' => 5]);

        $this->get(route('market.show', $product))->assertSee('PUBLIC')->assertSee('5 uses left')
            ->assertDontSee('SECRET')->assertDontSee('ENDED');
    }

    public function test_admin_creates_and_pauses_a_code(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));

        $this->post(route('admin.coupons.store'), ['code' => 'save5', 'type' => 'fixed', 'value' => '5.50', 'once_per_customer' => 1])->assertSessionHasNoErrors();
        $coupon = Coupon::sole();
        $this->assertSame(['SAVE5', 550, true], [$coupon->code, $coupon->value, $coupon->once_per_customer]);

        $this->post(route('admin.coupons.toggle', $coupon));
        $this->assertFalse($coupon->refresh()->is_active);
        $this->get(route('admin.coupons.index'))->assertSee('Paused');
    }

    public function test_admin_cannot_create_a_code_for_the_full_price_and_customers_cannot_create_any(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->post(route('admin.coupons.store'), ['code' => 'FREE', 'type' => 'percent', 'value' => 100])->assertSessionHasErrors('value');
        $this->actingAs($this->customer())
            ->post(route('admin.coupons.store'), ['code' => 'FREE', 'type' => 'percent', 'value' => 10])->assertForbidden();

        $this->assertDatabaseCount('coupons', 0);
    }
}
