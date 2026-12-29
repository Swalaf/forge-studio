<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('review_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admin_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('source', 20);
            $table->string('label', 150);
            $table->string('file_path')->nullable(); // private disk
            $table->json('options')->nullable();
            $table->string('status', 20)->default('queued'); // queued | ready | failed
            $table->string('message', 500)->nullable();
            $table->unsignedInteger('skipped_count')->default(0);
            $table->timestamps();
        });

        Schema::create('review_import_rows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('review_import_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('review_id')->nullable()->constrained()->nullOnDelete();
            $table->text('source_text'); // encrypted, never shown to the public
            $table->text('author_name')->nullable(); // encrypted
            $table->text('contact')->nullable(); // encrypted
            $table->string('country', 60)->nullable();
            $table->unsignedTinyInteger('rating')->nullable();
            $table->string('title', 150)->nullable();
            $table->text('body');
            $table->date('reviewed_on')->nullable();
            $table->char('fingerprint', 40);
            $table->string('duplicate_note', 150)->nullable();
            $table->boolean('ai_checked')->default(false);
            $table->string('ai_note', 200)->nullable();
            $table->string('status', 20)->default('waiting'); // waiting | skipped | published
            $table->timestamps();
            $table->index(['review_import_id', 'status']);
            $table->index('fingerprint');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('review_import_rows');
        Schema::dropIfExists('review_imports');
    }
};
