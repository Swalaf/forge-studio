<?php

use App\Models\EmailStep;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            $table->string('email')->unique(); // always lower case
            $table->string('name')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 20)->default('new'); // new | contacted | qualified | customer | lost
            $table->unsignedSmallInteger('score')->default(0);
            $table->json('tags')->nullable();
            $table->text('notes')->nullable();
            $table->string('origin', 40); // what first made them a lead: offer | signup | enquiry | checkout | unsubscribe
            $table->foreignId('visit_id')->nullable()->constrained()->nullOnDelete();
            $table->string('traffic_source', 100)->nullable();
            $table->string('traffic_medium', 100)->nullable();
            $table->string('traffic_campaign', 150)->nullable();
            $table->string('traffic_content', 150)->nullable();
            $table->timestamp('confirmation_sent_at')->nullable();
            $table->timestamp('confirmed_at')->nullable(); // agreed to marketing email
            $table->timestamp('unsubscribed_at')->nullable();
            $table->timestamp('last_activity_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'score']);
        });

        Schema::create('email_steps', function (Blueprint $table) {
            $table->id();
            $table->string('key', 40)->unique();
            $table->string('sequence', 20); // welcome | abandoned | post_purchase | upsell | win_back
            $table->unsignedInteger('delay_hours');
            $table->string('subject');
            $table->text('body');
            $table->string('button', 60);
            $table->boolean('is_enabled')->default(false);
            $table->timestamps();
        });

        Schema::create('email_sends', function (Blueprint $table) {
            $table->id();
            $table->foreignId('email_step_id')->constrained()->cascadeOnDelete();
            $table->string('email');
            $table->string('reference', 60); // the lead or order this email is about
            $table->timestamp('created_at');
            $table->unique(['email_step_id', 'email', 'reference']);
            $table->index(['email', 'created_at']);
        });

        // Every email starts switched off until the owner turns it on.
        foreach (EmailStep::DEFAULTS as $step) {
            DB::table('email_steps')->insert($step + ['is_enabled' => false, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('email_sends');
        Schema::dropIfExists('email_steps');
        Schema::dropIfExists('leads');
    }
};
