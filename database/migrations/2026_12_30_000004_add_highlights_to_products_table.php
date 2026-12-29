<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The owner's words, checked against what each script's page says it does. */
    private const HIGHLIGHTS = [
        'bulksend' => ['Launch your own SMS business with confidence.', 'Built by developers with hands-on experience in messaging platforms, Android gateways and SaaS deployment.'],
        'swiftsms' => ['Take control of your SMS infrastructure.', 'Manage your messaging operations using your own Android device, SIM card and server infrastructure.'],
        'swiftdesk' => ['Give your business a 24/7 AI receptionist.', 'Automate customer enquiries, engagement and follow-ups across supported communication platforms.'],
        'minimail' => ['Own your email marketing infrastructure.', 'Manage subscribers, campaigns and SMTP integrations without increasing software subscription costs.'],
        'swiftcart' => ['Your store. Your brand. Your business.', 'Sell physical and digital products through your own self-hosted eCommerce platform.'],
        'swiftlms' => ['Turn your knowledge into an online business.', 'Launch a branded academy and sell courses through supported international and local payment gateways.'],
    ];

    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('highlight_title', 120)->nullable()->after('tagline');
            $table->string('highlight_body', 400)->nullable()->after('highlight_title');
        });

        foreach (self::HIGHLIGHTS as $title => [$heading, $body]) {
            DB::table('products')->whereRaw('lower(title) = ?', [$title])->where('listing_type', 'software')
                ->update(['highlight_title' => $heading, 'highlight_body' => $body]);
        }
    }

    public function down(): void
    {
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn(['highlight_title', 'highlight_body']));
    }
};
