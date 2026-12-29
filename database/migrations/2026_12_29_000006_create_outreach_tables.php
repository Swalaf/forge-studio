<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('outreach_contacts', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 20);
            $table->string('name', 150);
            $table->string('url', 300);
            $table->string('email')->nullable()->unique();
            $table->unsignedBigInteger('audience')->nullable();
            $table->string('status', 20)->default('found')->index();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->text('notes')->nullable();
            $table->date('follow_up_on')->nullable();
            $table->timestamps();
        });

        Schema::create('outreach_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('outreach_contact_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            $table->string('subject', 200);
            $table->text('body');
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
        });

        Schema::create('backlinks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('outreach_contact_id')->nullable()->constrained()->nullOnDelete();
            $table->text('page_url');
            $table->char('page_hash', 64)->unique();
            $table->string('status', 20)->default('waiting')->index();
            $table->string('target_url', 500)->nullable();
            $table->string('anchor', 300)->nullable();
            $table->boolean('is_followed')->nullable();
            $table->string('check_error', 300)->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->timestamp('live_since')->nullable();
            $table->timestamp('lost_at')->nullable();
            $table->timestamps();
        });

        Schema::create('submissions', function (Blueprint $table) {
            $table->id();
            $table->string('place', 60)->unique();
            $table->string('status', 20)->default('todo');
            $table->string('listing_url', 500)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('submissions');
        Schema::dropIfExists('backlinks');
        Schema::dropIfExists('outreach_messages');
        Schema::dropIfExists('outreach_contacts');
    }
};
