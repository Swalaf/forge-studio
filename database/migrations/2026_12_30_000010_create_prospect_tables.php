<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prospects', function (Blueprint $table) {
            $table->id();
            $table->string('app', 30)->index();
            $table->string('pitch', 40); // key in config/prospects.php
            $table->string('name', 150);
            $table->string('category', 60);
            $table->string('city', 100)->nullable();
            $table->string('email')->unique(); // always lower case
            $table->string('website', 300)->nullable();
            $table->string('source_url', 300); // where the business published its email
            $table->string('status', 20)->default('new')->index();
            $table->date('follow_up_on')->nullable();
            $table->timestamps();
        });

        Schema::create('prospect_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('prospect_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20); // pitch | follow_up
            $table->string('subject', 200);
            $table->text('body');
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('sent_at')->nullable()->index();
            $table->string('error', 300)->nullable();
            $table->timestamps();
            $table->unique(['prospect_id', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prospect_messages');
        Schema::dropIfExists('prospects');
    }
};
