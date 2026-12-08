<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('documentation_url')->nullable()->after('demo_url');
            // Public demo logins shown on the product page (e.g. "Admin: demo@site.com / demo123").
            $table->text('demo_credentials')->nullable()->after('documentation_url');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['documentation_url', 'demo_credentials']);
        });
    }
};
