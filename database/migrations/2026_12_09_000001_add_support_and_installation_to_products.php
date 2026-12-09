<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            // Paid support after the free month; null = package not offered.
            $table->unsignedInteger('support_6m_cents')->nullable()->after('extended_price_cents');
            $table->unsignedInteger('support_12m_cents')->nullable()->after('support_6m_cents');
            $table->unsignedInteger('installation_fee_cents')->nullable()->after('support_12m_cents');
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->string('kind')->default('product')->after('order_id'); // product | support
            $table->foreignId('license_id')->nullable()->after('product_id')->constrained()->nullOnDelete();
            $table->unsignedTinyInteger('support_months')->default(0)->after('unit_price_cents');
            $table->unsignedInteger('support_cents')->default(0)->after('support_months');
            $table->unsignedInteger('installation_cents')->default(0)->after('support_cents');
        });

        Schema::create('installation_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_item_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('license_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('customer_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status')->default('awaiting_details'); // awaiting_details | submitted | in_progress | completed
            $table->string('site_url')->nullable();
            $table->text('access_details')->nullable(); // encrypted; wiped on completion
            $table->text('customer_notes')->nullable();
            $table->text('owner_notes')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['owner_id', 'status']);
            $table->index(['customer_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('installation_requests');

        Schema::table('order_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('license_id');
            $table->dropColumn(['kind', 'support_months', 'support_cents', 'installation_cents']);
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['support_6m_cents', 'support_12m_cents', 'installation_fee_cents']);
        });
    }
};
