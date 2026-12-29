<?php

namespace Tests\Feature;

use App\Models\License;
use App\Models\Order;
use App\Models\Product;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PurchaseProofTest extends TestCase
{
    use RefreshDatabase;

    private function product(): Product
    {
        return Product::create([
            'author_id' => User::factory()->create(['role' => 'author'])->id, 'title' => 'Nimbus', 'slug' => 'nimbus',
            'price_cents' => 2000, 'status' => 'live', 'sales_count' => 900,
        ]);
    }

    private function order(Product $product, string $status, int $daysAgo, string $kind = 'product'): void
    {
        Order::create(['customer_id' => User::factory()->create()->id, 'status' => $status, 'paid_at' => now()->subDays($daysAgo), 'total_cents' => 2000])
            ->items()->create(['product_id' => $product->id, 'kind' => $kind, 'description' => 'Nimbus']);
    }

    public function test_recent_purchases_count_only_real_paid_orders(): void
    {
        $product = $this->product();
        $this->order($product, 'paid', 2);
        $this->order($product, 'paid', 5);
        $this->order($product, 'paid', 45);
        $this->order($product, 'refunded', 1);
        $this->order($product, 'paid', 1, 'support');

        $this->get(route('market.show', $product))->assertSee('Bought 2 times in the last 30 days, most recently 2 days ago');
    }

    public function test_nothing_is_claimed_without_recent_purchases_or_ratings(): void
    {
        $this->get(route('market.show', $this->product()))->assertDontSee('in the last 30 days')->assertDontSee('★ 0.0', false);
        $this->get('/')->assertDontSee('Avg rating');
    }

    public function test_only_buyers_can_review_and_posting_again_updates_their_review(): void
    {
        $product = $this->product();
        $customer = User::factory()->create(['role' => 'customer']);
        $this->actingAs($customer);

        $this->post(route('reviews.store', $product), ['rating' => 5, 'body' => 'Great'])->assertForbidden();
        $this->assertDatabaseCount('reviews', 0);

        License::create(['product_id' => $product->id, 'customer_id' => $customer->id, 'license_key' => 'K-1', 'license_type' => 'regular', 'status' => 'active']);
        $this->post(route('reviews.store', $product), ['rating' => 5, 'body' => 'Great']);
        $this->post(route('reviews.store', $product), ['rating' => 4, 'body' => 'Still good']);

        $this->assertSame(['Still good'], Review::pluck('body')->all());
        $this->assertSame(1, $product->refresh()->rating_count);
        $this->get(route('market.show', $product))->assertSee('Verified buyer');
    }
}
