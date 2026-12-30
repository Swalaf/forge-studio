<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** The welcome offer. Only a store that already sells gets it; it can be paused in Admin → Coupons. */
    public function up(): void
    {
        $selling = DB::table('products')->where('status', 'live')->exists();

        if (! $selling || DB::table('coupons')->where('code', 'WELCOME10')->exists()) {
            return;
        }

        DB::table('coupons')->insert([
            'code' => 'WELCOME10', 'type' => 'percent', 'value' => 10,
            'once_per_customer' => true, 'first_purchase_only' => true,
            'is_advertised' => true, 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** Orders may point at the code, so it is paused instead of deleted. */
    public function down(): void
    {
        DB::table('coupons')->where('code', 'WELCOME10')->update(['is_active' => false]);
    }
};
