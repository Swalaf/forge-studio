<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Category;
use App\Models\License;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PriceStagesTest extends TestCase
{
    use RefreshDatabase;

    private function product(array $attrs = []): Product
    {
        return Product::create(array_merge([
            'author_id' => User::factory()->create(['role' => 'author'])->id,
            'title' => 'MiniMail', 'slug' => 'minimail-'.uniqid(), 'price_cents' => 2000, 'status' => 'live', 'current_version' => '1.0.2',
        ], $attrs));
    }

    public function test_anchor_then_sale_then_regular_price(): void
    {
        $product = $this->product([
            'anchor_price_cents' => 1000, 'anchor_ends_at' => now()->addHours(24),
            'sale_price_cents' => 1500, 'sale_ends_at' => now()->addHours(72),
        ]);

        $this->assertSame('anchor', $product->pricePhase());
        $this->assertSame(1000, $product->currentPriceCents());
        $this->assertSame(1500, $product->nextPriceCents());
        $this->assertSame(50, $product->saleDiscountPct());
        $this->get(route('market.show', $product))->assertOk()
            ->assertSee('Lowest price ends in')->assertSee('Then $15')->assertSee('Buy now — $10');

        $this->travel(25)->hours();
        $product->refresh();
        $this->assertSame('sale', $product->pricePhase());
        $this->assertSame(1500, $product->currentPriceCents());
        $this->assertSame(2000, $product->nextPriceCents());
        $this->get(route('market.show', $product))->assertOk()
            ->assertSee('Sale price ends in')->assertSee('Then $20 (regular price)');

        $this->travel(48)->hours();
        $product->refresh();
        $this->assertNull($product->pricePhase());
        $this->assertSame(2000, $product->currentPriceCents());
        $this->get(route('market.show', $product))->assertOk()->assertDontSee('data-countdown', false);
    }

    public function test_nothing_changes_before_the_start_time(): void
    {
        $product = $this->product([
            'promo_starts_at' => now()->addHours(2),
            'anchor_price_cents' => 1000, 'anchor_ends_at' => now()->addHours(26),
        ]);

        $this->assertNull($product->pricePhase());
        $this->assertSame(2000, $product->currentPriceCents());
        $this->travel(3)->hours();
        $this->assertSame(1000, $product->fresh()->currentPriceCents());
    }

    public function test_price_sort_uses_the_current_stage_price(): void
    {
        $this->product(['title' => 'Cheap regular', 'price_cents' => 1200]);
        $this->product(['title' => 'Anchored', 'price_cents' => 5000, 'anchor_price_cents' => 900, 'anchor_ends_at' => now()->addDay()]);

        $this->get(route('market.browse', ['sort' => 'price_low']))->assertOk()->assertSeeInOrder(['Anchored', 'Cheap regular']);
    }

    public function test_seller_form_enforces_anchor_below_sale_and_sale_after_anchor(): void
    {
        $author = User::factory()->create(['role' => 'author']);
        $product = Product::create(['author_id' => $author->id, 'title' => 'MiniMail', 'slug' => 'mm', 'price_cents' => 2000, 'status' => 'live']);

        $this->actingAs($author)->put(route('author.products.update', $product), [
            'title' => 'MiniMail', 'price_cents' => 2000, 'sale_timezone' => 'UTC',
            'anchor_price_cents' => 1600, 'anchor_ends_at' => now()->addDays(2)->format('Y-m-d\TH:i'),
            'sale_price_cents' => 1500, 'sale_ends_at' => now()->addDay()->format('Y-m-d\TH:i'),
        ])->assertSessionHasErrors(['sale_price_cents', 'sale_ends_at']);

        $this->actingAs($author)->put(route('author.products.update', $product), [
            'title' => 'MiniMail', 'price_cents' => 2000, 'sale_timezone' => 'Africa/Lagos',
            'anchor_price_cents' => 1000, 'anchor_ends_at' => now('Africa/Lagos')->addDay()->format('Y-m-d\TH:i'),
            'sale_price_cents' => 1500, 'sale_ends_at' => now('Africa/Lagos')->addDays(3)->format('Y-m-d\TH:i'),
        ])->assertSessionHasNoErrors();

        $product->refresh();
        $this->assertSame(1000, $product->anchor_price_cents);
        $this->assertSame('anchor', $product->pricePhase());
    }

    public function test_admin_sets_countdown_on_all_products_from_percentages(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $a = $this->product(['price_cents' => 2000]);
        $b = $this->product(['price_cents' => 4999]);
        $draft = $this->product(['status' => 'draft']);

        $this->actingAs($admin)->get(route('admin.pricing.edit'))->assertOk()->assertSee('Countdown pricing');

        $this->actingAs($admin)->post(route('admin.pricing.apply'), [
            'scope' => 'all', 'anchor_pct' => 50, 'anchor_hours' => 24, 'sale_pct' => 25, 'sale_hours' => 48,
        ])->assertRedirect(route('admin.pricing.edit'))->assertSessionHas('status', 'Countdown pricing set on 2 products.');

        $a->refresh();
        $b->refresh();
        $this->assertSame([1000, 1500], [$a->anchor_price_cents, $a->sale_price_cents]);
        $this->assertSame([2500, 3749], [$b->anchor_price_cents, $b->sale_price_cents]);
        $this->assertEqualsWithDelta(now()->addHours(24)->timestamp, $a->anchor_ends_at->timestamp, 90);
        $this->assertEqualsWithDelta(now()->addHours(72)->timestamp, $a->sale_ends_at->timestamp, 90);
        $this->assertNull($draft->fresh()->anchor_price_cents);
        $this->assertSame(1, AuditLog::where('action', 'pricing.countdown_applied')->count());

        $this->actingAs($admin)->post(route('admin.pricing.clear'), ['scope' => 'all'])->assertRedirect();
        $this->assertNull($a->fresh()->anchor_price_cents);
        $this->assertNull($a->fresh()->sale_price_cents);
        $this->assertSame(2000, $a->fresh()->currentPriceCents());
    }

    public function test_bulk_countdown_for_one_category_and_validation(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $cat = Category::create(['name' => 'Email', 'slug' => 'email']);
        $in = $this->product(['category_id' => $cat->id]);
        $out = $this->product();

        $this->actingAs($admin)->post(route('admin.pricing.apply'), [
            'scope' => 'all', 'anchor_pct' => 20, 'anchor_hours' => 24, 'sale_pct' => 30, 'sale_hours' => 24,
        ])->assertSessionHasErrors('anchor_pct');

        $this->actingAs($admin)->post(route('admin.pricing.apply'), [
            'scope' => 'category', 'category_id' => $cat->id, 'sale_pct' => 10, 'sale_hours' => 12,
        ])->assertSessionHasNoErrors();

        $this->assertSame(1800, $in->fresh()->sale_price_cents);
        $this->assertNull($in->fresh()->anchor_price_cents);
        $this->assertNull($out->fresh()->sale_price_cents);
    }

    public function test_buyer_downloads_licence_certificate_pdf(): void
    {
        $customer = User::factory()->create(['role' => 'customer', 'name' => 'Adebayo Okafor']);
        $product = $this->product();
        $order = Order::create(['customer_id' => $customer->id, 'type' => 'product', 'status' => 'paid', 'subtotal_cents' => 2000, 'total_cents' => 2000]);
        $item = $order->items()->create(['product_id' => $product->id, 'description' => 'MiniMail', 'license_type' => 'regular', 'unit_price_cents' => 2000]);
        $license = License::create([
            'order_item_id' => $item->id, 'product_id' => $product->id, 'customer_id' => $customer->id,
            'license_key' => 'FORGE-7KQ2M-9XJ4T-B0WRH-PZ63D', 'license_type' => 'regular', 'status' => 'active',
        ]);

        $this->actingAs($customer)->get(route('account.licenses.show', $license))->assertSee('Download licence (PDF)');
        $this->actingAs($customer)->get(route('account.downloads.index'))->assertSee('Licence PDF');

        $response = $this->actingAs($customer)->get(route('account.licenses.certificate', $license));
        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('attachment; filename="Licence-', $response->headers->get('Content-Disposition'));
        $pdf = $response->getContent();
        $this->assertStringStartsWith('%PDF-1.4', $pdf);
        $this->assertStringContainsString('FORGE-7KQ2M-9XJ4T-B0WRH-PZ63D', $pdf);
        $this->assertStringContainsString('Adebayo Okafor', $pdf);
        $this->assertStringContainsString($order->order_number, $pdf);

        $stranger = User::factory()->create(['role' => 'customer']);
        $this->actingAs($stranger)->get(route('account.licenses.certificate', $license))->assertForbidden();
    }
}
