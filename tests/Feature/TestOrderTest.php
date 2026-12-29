<?php

namespace Tests\Feature;

use App\Models\AffiliateCommission;
use App\Models\AuditLog;
use App\Models\License;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\Growth\CommandCentre;
use App\Services\Reviews\MarketplaceStats;
use App\Services\Reviews\ReviewSubmitter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TestOrderTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-10 12:00:00');
        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->product = Product::create([
            'author_id' => User::factory()->create(['role' => 'author'])->id, 'title' => 'MiniMail', 'slug' => 'minimail', 'price_cents' => 1000, 'status' => 'live',
            'direct_sales_count' => 29, 'direct_sales_note' => 'WhatsApp', 'direct_sales_confirmed_at' => now(),
        ]);
    }

    private function paidOrder(int $cents): Order
    {
        $order = Order::create([
            'customer_id' => User::factory()->create(['role' => 'customer'])->id, 'type' => 'product', 'status' => 'paid', 'paid_at' => now()->subSecond(),
            'subtotal_cents' => $cents, 'total_cents' => $cents,
        ]);
        $order->items()->create(['product_id' => $this->product->id, 'kind' => 'product', 'description' => 'MiniMail', 'unit_price_cents' => $cents, 'author_share_cents' => $cents]);
        MarketplaceStats::refreshForOrder($order);

        return $order;
    }

    public function test_a_test_order_leaves_every_figure_and_can_come_back(): void
    {
        $test = $this->paidOrder(123400);
        $this->paidOrder(5500);
        $this->assertSame(31, $this->product->fresh()->sales_count);

        $this->actingAs($this->admin)->get(route('admin.orders.show', $test))->assertOk()->assertSee('Mark as test');
        $this->actingAs($this->admin)->post(route('admin.orders.test', $test))->assertSessionHasNoErrors();

        $this->assertTrue($test->fresh()->is_test);
        $this->assertSame('paid', $test->fresh()->status);
        $this->assertSame(30, $this->product->fresh()->sales_count);
        $this->assertSame(1, $this->product->fresh()->recentPurchases()['count']);
        $this->assertSame(5500, app(CommandCentre::class)->goal()['earned_cents']);
        $this->assertSame(1, AuditLog::where('action', 'order.marked_test')->count());
        foreach (['admin.overview', 'admin.orders.index', 'admin.growth.index', 'admin.command.index', 'admin.sales-figures.index', 'admin.customers.index'] as $route) {
            $html = $this->actingAs($this->admin)->get(route($route))->assertOk();
            if ($route !== 'admin.orders.index') {
                $html->assertDontSee('1,234')->assertDontSee('1,289');
            }
        }
        $this->actingAs($this->admin)->get(route('admin.orders.index'))->assertSee('$55')->assertDontSee('$1,289')->assertSee('Test');

        $this->actingAs($this->product->author)->get(route('author.overview'))->assertOk()->assertSee('$55')->assertDontSee('1,289');
        $this->actingAs($this->product->author)->get(route('author.sales.index'))->assertOk()->assertSee('$55')->assertDontSee('1,289');

        $this->actingAs($this->admin)->post(route('admin.orders.test', $test));
        $this->assertSame(31, $this->product->fresh()->sales_count);
        $this->assertSame(128900, app(CommandCentre::class)->goal()['earned_cents']);
    }

    public function test_the_licence_keeps_working_but_its_review_is_not_a_verified_purchase(): void
    {
        $order = $this->paidOrder(1000);
        $license = License::create([
            'product_id' => $this->product->id, 'customer_id' => $order->customer_id, 'order_item_id' => $order->items()->value('id'),
            'license_key' => 'TEST-KEY-1', 'type' => 'regular', 'status' => 'active',
        ]);
        $this->assertTrue(ReviewSubmitter::isPaid($license));

        $this->actingAs($this->admin)->post(route('admin.orders.test', $order));

        $this->assertTrue($license->fresh()->isUsable());
        $this->get('/')->assertSee('All sales so far were made directly before SwiftForge.');
        $this->assertFalse(ReviewSubmitter::isPaid($license->fresh()));
    }

    public function test_only_an_admin_can_label_an_order_and_not_one_with_a_commission(): void
    {
        $order = $this->paidOrder(1000);
        $this->actingAs($order->customer)->post(route('admin.orders.test', $order))->assertForbidden();

        $affiliate = User::factory()->create();
        AffiliateCommission::create([
            'affiliate_id' => $affiliate->id, 'order_id' => $order->id, 'order_item_id' => $order->items()->value('id'), 'product_id' => $this->product->id,
            'sale_cents' => 1000, 'rate_pct' => 20, 'amount_cents' => 200, 'status' => 'pending', 'available_at' => now()->addDays(14),
        ]);
        $this->actingAs($this->admin)->post(route('admin.orders.test', $order))->assertSessionHasErrors('test');
        $this->assertFalse($order->fresh()->is_test);
    }
}
