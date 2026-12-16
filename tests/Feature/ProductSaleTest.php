<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProductSaleTest extends TestCase
{
    use RefreshDatabase;

    private function product(array $attrs = []): Product
    {
        $author = User::factory()->create(['role' => 'author']);

        return Product::create(array_merge([
            'author_id' => $author->id, 'title' => 'MiniMail', 'slug' => 'minimail',
            'price_cents' => 2000, 'status' => 'live', 'current_version' => '1.0.2',
        ], $attrs));
    }

    public function test_sale_price_applies_until_the_end_time_then_the_regular_price_returns(): void
    {
        $product = $this->product(['sale_price_cents' => 1500, 'sale_ends_at' => now()->addDays(2)]);

        $this->assertTrue($product->onSale());
        $this->assertSame(1500, $product->currentPriceCents());
        $this->assertSame(25, $product->saleDiscountPct());
        $this->assertSame('$15', $product->priceFormatted());

        $this->travel(3)->days();
        $product->refresh();

        $this->assertFalse($product->onSale());
        $this->assertSame(2000, $product->currentPriceCents());
        $this->assertSame('$20', $product->priceFormatted());
    }

    public function test_product_page_shows_discount_and_countdown(): void
    {
        $ends = now()->addDays(2)->addHours(3)->addMinutes(30)->startOfMinute();
        $product = $this->product(['sale_price_cents' => 1499, 'sale_ends_at' => $ends]);

        $this->get(route('market.show', $product))
            ->assertOk()
            ->assertSee('$14.99')
            ->assertSee('<span class="price-was" style="font-size:16px">$20</span>', false)
            ->assertSee('25% OFF')
            ->assertSee('data-countdown="'.$ends->copy()->utc()->toIso8601String().'"', false)
            ->assertSee('"price":"14.99"', false)
            ->assertSee('"priceValidUntil"', false);

        $this->get(route('market.browse'))->assertOk()->assertSee('-25%')->assertSee('Ends in 2d 3h');
    }

    public function test_ended_sale_shows_only_the_regular_price(): void
    {
        $product = $this->product(['sale_price_cents' => 1500, 'sale_ends_at' => now()->subMinute()]);

        $this->get(route('market.show', $product))
            ->assertOk()->assertSee('Buy now — $20')->assertDontSee('data-countdown', false)->assertDontSee('% OFF');
    }

    public function test_checkout_charges_the_sale_price(): void
    {
        Storage::fake('local');
        Http::fake(['https://api.paystack.co/transaction/initialize' => Http::response([
            'status' => true, 'data' => ['authorization_url' => 'https://checkout.paystack.co/authorize/test'],
        ])]);
        config()->set('services.paystack.secret_key', 'sk_test_sale');
        config()->set('services.paystack.currency', 'USD');

        $customer = User::factory()->create(['role' => 'customer']);
        $product = $this->product(['sale_price_cents' => 1500, 'sale_ends_at' => now()->addDay()]);
        Storage::disk('local')->put($product->downloadPath(), 'release');

        $this->actingAs($customer)->get(route('checkout.create', $product))
            ->assertOk()->assertSee('data-price="1500"', false);

        $this->actingAs($customer)->post(route('checkout.store', $product), [
            'license_type' => 'regular', 'gateway' => 'paystack',
        ])->assertRedirect('https://checkout.paystack.co/authorize/test');

        $this->assertSame(1500, Order::sole()->items()->sole()->unit_price_cents);
        $this->assertSame(1500, Order::sole()->total_cents);
    }

    public function test_author_sets_a_sale_in_their_local_time_and_it_is_stored_in_utc(): void
    {
        $author = User::factory()->create(['role' => 'author']);
        $product = Product::create(['author_id' => $author->id, 'title' => 'MiniMail', 'slug' => 'minimail', 'price_cents' => 2000, 'status' => 'live']);
        $local = now('Africa/Lagos')->addDays(3)->setTime(18, 0);

        $this->actingAs($author)->get(route('author.products.edit', $product))->assertOk()->assertSee('Discount &amp; countdown', false);

        $this->actingAs($author)->put(route('author.products.update', $product), [
            'title' => 'MiniMail', 'price_cents' => 2000,
            'sale_price_cents' => 1500, 'sale_ends_at' => $local->format('Y-m-d\TH:i'), 'sale_timezone' => 'Africa/Lagos',
        ])->assertSessionHasNoErrors();

        $product->refresh();
        $this->assertSame(1500, $product->sale_price_cents);
        $this->assertSame($local->copy()->utc()->format('Y-m-d H:i'), $product->sale_ends_at->utc()->format('Y-m-d H:i'));

        // Clearing the sale price stops the sale.
        $this->actingAs($author)->put(route('author.products.update', $product), [
            'title' => 'MiniMail', 'price_cents' => 2000, 'sale_price_cents' => '', 'sale_ends_at' => $local->format('Y-m-d\TH:i'),
        ])->assertSessionHasNoErrors();
        $this->assertNull($product->fresh()->sale_price_cents);
        $this->assertNull($product->fresh()->sale_ends_at);
    }

    public function test_sale_price_must_be_below_the_regular_price_and_end_in_the_future(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $product = $this->product();

        $this->actingAs($admin)->put(route('admin.products.update', $product), [
            'title' => 'MiniMail', 'price_cents' => 2000, 'status' => 'live',
            'sale_price_cents' => 2500, 'sale_ends_at' => now()->subDay()->format('Y-m-d\TH:i'), 'sale_timezone' => 'UTC',
        ])->assertSessionHasErrors(['sale_price_cents', 'sale_ends_at']);
    }
}
