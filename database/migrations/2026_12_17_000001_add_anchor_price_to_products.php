<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->timestamp('promo_starts_at')->nullable()->after('compare_at_price_cents');
            $table->unsignedInteger('anchor_price_cents')->nullable()->after('promo_starts_at');
            $table->timestamp('anchor_ends_at')->nullable()->after('anchor_price_cents');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['promo_starts_at', 'anchor_price_cents', 'anchor_ends_at']);
        });
    }
};
