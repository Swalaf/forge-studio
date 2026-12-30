<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Everything found so far is in Nigeria.
        Schema::table('prospects', fn (Blueprint $table) => $table->char('country', 2)->default('NG')->index());
    }

    public function down(): void
    {
        Schema::table('prospects', fn (Blueprint $table) => $table->dropColumn('country'));
    }
};
