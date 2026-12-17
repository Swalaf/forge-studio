<?php

namespace Tests\Feature;

use App\Models\AuditLog;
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
            'price_cents' => 2000, 'status' => 'live', 'sales_count' => 3,
        ]);
    }

    public function test_admin_edits_the_sales_count_buyers_see_and_it_is_audited(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $product = $this->product();

        $this->actingAs($admin)->get(route('admin.products.edit', $product))
            ->assertOk()->assertSee('Sales count shown to buyers')->assertSee('Paid orders on SwiftForge');

        $this->actingAs($admin)->put(route('admin.products.update', $product), [
            'title' => 'MiniMail', 'price_cents' => 2000, 'status' => 'live', 'sales_count' => 37,
        ])->assertRedirect(route('admin.products.index'))->assertSessionHasNoErrors();

        $this->assertSame(37, $product->fresh()->sales_count);
        $log = AuditLog::where('action', 'product.sales_count_changed')->sole();
        $this->assertSame(['from' => 3, 'to' => 37], array_intersect_key((array) $log->meta, ['from' => 1, 'to' => 1]));

        auth()->logout();
        $this->get(route('market.show', $product))->assertOk()->assertSee('37');
    }

    public function test_saving_without_the_field_keeps_the_count_and_negative_is_rejected(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $product = $this->product();

        $this->actingAs($admin)->put(route('admin.products.update', $product), [
            'title' => 'MiniMail', 'price_cents' => 2000, 'status' => 'live',
        ])->assertSessionHasNoErrors();
        $this->assertSame(3, $product->fresh()->sales_count);
        $this->assertSame(0, AuditLog::where('action', 'product.sales_count_changed')->count());

        $this->actingAs($admin)->put(route('admin.products.update', $product), [
            'title' => 'MiniMail', 'price_cents' => 2000, 'status' => 'live', 'sales_count' => -5,
        ])->assertSessionHasErrors('sales_count');
    }

    public function test_authors_cannot_change_the_sales_count(): void
    {
        $product = $this->product();
        $author = $product->author;

        $this->actingAs($author)->put(route('author.products.update', $product), [
            'title' => 'MiniMail', 'price_cents' => 2000, 'sales_count' => 999,
        ]);
        $this->assertSame(3, $product->fresh()->sales_count);
    }
}
