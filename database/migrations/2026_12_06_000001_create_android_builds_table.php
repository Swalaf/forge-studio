<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('android_builds', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('license_id')->constrained()->cascadeOnDelete();
            $table->foreignId('license_activation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('domain');
            $table->string('server_url');
            $table->string('app_name', 40);
            $table->string('status')->default('queued'); // queued | ready | failed | expired
            $table->string('failure_reason')->nullable();
            $table->string('apk_path')->nullable();
            $table->unsignedInteger('apk_bytes')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['license_id', 'created_at']);
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('android_builds');
    }
};
