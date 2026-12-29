<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Tables that remember which visit and campaign brought the person in. */
    private const TRACKED = ['orders', 'service_requests', 'users'];

    public function up(): void
    {
        // One row per browsing session. No IP address or persistent visitor ID is stored.
        Schema::create('visits', function (Blueprint $table) {
            $table->id();
            $table->string('source', 100);
            $table->string('medium', 100);
            $table->string('campaign', 150)->nullable();
            $table->string('content', 150)->nullable();
            $table->string('landing_path')->nullable();
            $table->timestamp('product_viewed_at')->nullable();
            $table->timestamp('checkout_started_at')->nullable();
            $table->timestamps();
            $table->index('created_at');
        });

        // Copied onto the record so attribution survives when old visits are pruned.
        foreach (self::TRACKED as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->foreignId('visit_id')->nullable()->constrained()->nullOnDelete();
                $table->string('traffic_source', 100)->nullable();
                $table->string('traffic_medium', 100)->nullable();
                $table->string('traffic_campaign', 150)->nullable();
                $table->string('traffic_content', 150)->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (self::TRACKED as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropConstrainedForeignId('visit_id');
                $table->dropColumn(['traffic_source', 'traffic_medium', 'traffic_campaign', 'traffic_content']);
            });
        }

        Schema::dropIfExists('visits');
    }
};
