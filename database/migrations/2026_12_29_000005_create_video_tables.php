<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('video_channels', function (Blueprint $table) {
            $table->id();
            $table->string('youtube_id', 30)->unique();
            $table->string('name', 150)->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->string('sync_error', 300)->nullable();
            $table->timestamps();
        });

        Schema::create('videos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('video_channel_id')->nullable()->constrained()->nullOnDelete();
            $table->string('youtube_id', 20)->unique();
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->longText('transcript')->nullable();
            $table->unsignedBigInteger('views')->nullable();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('coupon_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('show_on_product')->default(false);
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
        });

        Schema::table('articles', function (Blueprint $table) {
            $table->foreignId('video_id')->nullable()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('articles', fn (Blueprint $table) => $table->dropConstrainedForeignId('video_id'));
        Schema::dropIfExists('videos');
        Schema::dropIfExists('video_channels');
    }
};
