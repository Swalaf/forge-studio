<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->index();
            $table->string('phone', 20)->nullable(); // digits with country code
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('topic', 20); // question | demo | custom | install
            $table->text('message')->nullable();
            $table->dateTime('starts_at'); // UTC
            $table->unsignedSmallInteger('minutes');
            $table->string('timezone', 64); // where the visitor is
            $table->string('meeting_url')->nullable();
            $table->string('status', 20)->default('booked'); // booked | done | missed | cancelled
            $table->string('slot_key', 20)->nullable()->unique(); // one call per time; empty again once cancelled
            $table->timestamp('reminded_at')->nullable();
            $table->foreignId('visit_id')->nullable()->constrained()->nullOnDelete();
            $table->string('traffic_source', 100)->nullable();
            $table->string('traffic_medium', 100)->nullable();
            $table->string('traffic_campaign', 150)->nullable();
            $table->string('traffic_content', 150)->nullable();
            $table->timestamps();
            $table->index(['status', 'starts_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bookings');
    }
};
