<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('articles', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20)->default('post');
            $table->string('status', 20)->default('idea');
            $table->string('keyword', 150)->unique();
            $table->string('title', 150);
            $table->string('slug', 170)->unique();
            $table->string('excerpt', 300)->nullable();
            $table->longText('body')->nullable();
            $table->text('faqs')->nullable();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('competitor', 100)->nullable();
            $table->text('comparison')->nullable();
            $table->date('checked_on')->nullable();
            $table->timestamp('publish_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('draft_requested_at')->nullable();
            $table->timestamp('ai_drafted_at')->nullable();
            $table->string('draft_error', 300)->nullable();
            $table->timestamps();
            $table->index(['status', 'publish_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('articles');
    }
};
