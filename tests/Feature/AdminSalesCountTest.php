<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminSalesCountTest extends TestCase
{
    use RefreshDatabase;

    private function product(): Product
    {
        $author = User::factory()->create(['role' => 'author']);

        return Product::create([
            'author_id' => $author->id, 'title' => 'MiniMail', 'slug' => 'minimail',
            'price_cents' => 2000, 'status' => 'live',
            'sales_count' => 3, 'direct_sales_count' => 3, 'direct_sales_note' => 'WhatsApp', 'direct_sales_confirmed_at' => now(),
        ]);
    }

    public function test_direct_sales_need_a_note_are_added_to_paid_orders_and_are_audited(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $product = $this->product();

        $this->actingAs($admin)->get(route('admin.products.edit', $product))
            ->assertOk()->assertSee('Direct sales outside this site');

        Order::create(['customer_id' => User::factory()->create()->id, 'status' => 'paid', 'paid_at' => now(), 'total_cents' => 2000])
            ->items()->create(['product_id' => $product->id, 'kind' => 'product', 'description' => 'MiniMail']);
        $form = ['title' => 'MiniMail', 'price_cents' => 2000, 'status' => 'live', 'direct_sales_count' => 37];

        $this->actingAs($admin)->put(route('admin.products.update', $product), $form)->assertSessionHasErrors('direct_sales_note');
        $this->actingAs($admin)->put(route('admin.products.update', $product), $form + ['direct_sales_note' => 'WhatsApp, 2022 to 2024'])
            ->assertRedirect(route('admin.products.index'))->assertSessionHasNoErrors();

        $this->assertSame(38, $product->fresh()->sales_count);
        $log = AuditLog::where('action', 'product.direct_sales_changed')->sole();
        $this->assertSame(['from' => 3, 'to' => 37], array_intersect_key((array) $log->meta, ['from' => 1, 'to' => 1]));

        auth()->logout();
        $this->get(route('market.show', $product))->assertOk()->assertSee('38 sales')->assertSee('37 made directly before SwiftForge');
        $this->get('/')->assertOk()->assertSee('37 of the sales were made directly before SwiftForge');
    }

    public function test_saving_without_the_field_keeps_the_count_and_negative_is_rejected(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $product = $this->product();

        $this->actingAs($admin)->put(route('admin.products.update', $product), [
            'title' => 'MiniMail', 'price_cents' => 2000, 'status' => 'live',
        ])->assertSessionHasNoErrors();
        $this->assertSame(3, $product->fresh()->sales_count);
        $this->assertSame(0, AuditLog::where('action', 'product.direct_sales_changed')->count());

        $this->actingAs($admin)->put(route('admin.products.update', $product), [
            'title' => 'MiniMail', 'price_cents' => 2000, 'status' => 'live', 'direct_sales_count' => -5,
        ])->assertSessionHasErrors('direct_sales_count');
    }

    public function test_authors_cannot_change_the_sales_count(): void
    {
        $product = $this->product();
        $author = $product->author;

        $this->actingAs($author)->put(route('author.products.update', $product), [
            'title' => 'MiniMail', 'price_cents' => 2000, 'sales_count' => 999, 'direct_sales_count' => 999,
        ]);
        $this->assertSame(3, $product->fresh()->sales_count);
    }
}
