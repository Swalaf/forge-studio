<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('prospect_messages', function (Blueprint $table) {
            $table->string('mailbox', 30)->nullable(); // which outreach mailer sent it
        });
    }

    public function down(): void
    {
        Schema::table('prospect_messages', function (Blueprint $table) {
            $table->dropColumn('mailbox');
        });
    }
};
