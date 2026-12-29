<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('review_campaigns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admin_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name', 120);
            $table->string('audience', 20); // buyers | contacts
            $table->timestamp('started_at')->nullable();
            $table->timestamps();
        });

        Schema::create('review_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('review_campaign_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('license_id')->nullable()->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->foreignId('review_id')->nullable()->constrained()->nullOnDelete();
            $table->string('email')->nullable(); // someone reached only on WhatsApp has none
            $table->string('name', 120)->nullable();
            $table->text('phone')->nullable(); // encrypted
            $table->string('status', 20)->default('draft'); // draft | active | done | reviewed | stopped
            $table->string('stop_reason', 100)->nullable();
            $table->unsignedTinyInteger('sent_count')->default(0);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('next_send_at')->nullable();
            $table->timestamp('last_sent_at')->nullable();
            $table->timestamp('whatsapp_opened_at')->nullable();
            $table->timestamps();
            $table->unique(['email', 'product_id']);
            $table->index(['status', 'next_send_at']);
        });

        Schema::table('users', fn (Blueprint $table) => $table->boolean('wants_review_emails')->default(true));
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('wants_review_emails'));
        Schema::dropIfExists('review_requests');
        Schema::dropIfExists('review_campaigns');
    }
};
