<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            // Percentage of the sale price paid to a referring affiliate. Set by the script's owner; 0 disables.
            $table->unsignedTinyInteger('affiliate_pct')->default(20)->after('extended_price_cents');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('affiliate_code', 16)->nullable()->unique()->after('remember_token');
            $table->text('affiliate_payout_details')->nullable()->after('affiliate_code');
        });

        Schema::table('order_items', function (Blueprint $table) {
            // Snapshot taken at checkout: later rate changes never touch earlier sales.
            $table->foreignId('affiliate_id')->nullable()->after('author_share_cents')->constrained('users')->nullOnDelete();
            $table->unsignedTinyInteger('affiliate_pct')->nullable()->after('affiliate_id');
            $table->unsignedInteger('affiliate_cents')->default(0)->after('affiliate_pct');
        });

        Schema::create('affiliate_commissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('affiliate_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_item_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedTinyInteger('rate_pct');
            $table->unsignedInteger('sale_cents');
            $table->unsignedInteger('amount_cents');
            $table->string('status')->default('pending'); // pending | paid | reversed
            $table->timestamp('available_at');
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('reversed_at')->nullable();
            $table->timestamps();

            $table->index(['affiliate_id', 'status']);
            $table->index(['status', 'available_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('affiliate_commissions');

        Schema::table('order_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('affiliate_id');
            $table->dropColumn(['affiliate_pct', 'affiliate_cents']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['affiliate_code']);
            $table->dropColumn(['affiliate_code', 'affiliate_payout_details']);
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('affiliate_pct');
        });
    }
};
