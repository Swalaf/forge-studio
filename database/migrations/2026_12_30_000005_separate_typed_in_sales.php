<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * sales_count used to mix paid orders with a number typed in by an admin.
 * The typed part moves to direct_sales_count, unchanged. The owner confirmed on
 * 29 December 2026 that these were real direct sales, so they keep counting and
 * the totals stay the same.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->unsignedInteger('direct_sales_count')->default(0)->after('sales_count');
            $table->string('direct_sales_note', 300)->nullable()->after('direct_sales_count');
            $table->timestamp('direct_sales_confirmed_at')->nullable()->after('direct_sales_note');
        });

        foreach (DB::table('products')->where('sales_count', '>', 0)->get(['id', 'sales_count']) as $product) {
            $paid = $this->paid($product->id);
            $typed = max(0, (int) $product->sales_count - $paid);

            DB::table('products')->where('id', $product->id)->update(['sales_count' => $paid + $typed, 'direct_sales_count' => $typed] + ($typed ? [
                'direct_sales_note' => 'Sold directly to customers outside this site. Confirmed by the owner on 29 December 2026.',
                'direct_sales_confirmed_at' => now(),
            ] : []));
            DB::table('audit_logs')->insert([
                'actor_id' => null, 'action' => 'product.sales_reconciled', 'subject_type' => 'App\\Models\\Product', 'subject_id' => $product->id,
                'meta' => json_encode(['shown_before' => (int) $product->sales_count, 'paid_orders' => $paid, 'typed_in' => $typed]),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        foreach (DB::table('products')->get(['id', 'direct_sales_count']) as $product) {
            DB::table('products')->where('id', $product->id)->update(['sales_count' => $this->paid($product->id) + $product->direct_sales_count]);
        }

        Schema::table('products', fn (Blueprint $table) => $table->dropColumn(['direct_sales_count', 'direct_sales_note', 'direct_sales_confirmed_at']));
    }

    private function paid(int $productId): int
    {
        return DB::table('order_items')->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('order_items.product_id', $productId)->where('order_items.kind', 'product')->where('orders.status', 'paid')->count();
    }
};
