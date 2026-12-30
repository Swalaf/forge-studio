<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'stripe' => [
        'key' => env('STRIPE_KEY'),
        'secret' => env('STRIPE_SECRET'),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
        'currency' => env('STRIPE_CURRENCY', 'usd'),
    ],

    'paystack' => [
        'public_key' => env('PAYSTACK_PUBLIC_KEY'),
        'secret_key' => env('PAYSTACK_SECRET_KEY'),
        'currency' => env('PAYSTACK_CURRENCY', 'NGN'),
        'base_url' => env('PAYSTACK_BASE_URL', 'https://api.paystack.co'),
    ],

    // Bachs: cards, NGN bank transfer, African mobile money and crypto (USDT, USDC, ETH, BNB, SOL).
    'google_analytics' => [
        'id' => env('GOOGLE_ANALYTICS_ID'),
    ],

    'bachs' => [
        'secret_key' => env('BACHS_SECRET_KEY'),          // sk_sandbox_... or sk_live_...
        'webhook_secret' => env('BACHS_WEBHOOK_SECRET'),
        'currency' => 'USD',
        // Currency the buyer is charged in on the Bachs page. USD keeps every buyer paying in dollars.
        'billing_currency' => env('BACHS_BILLING_CURRENCY', 'USD'),
        // Optional comma list to limit methods, e.g. "USD_CARD,CRYPTO". Empty = all enabled on the account.
        'payment_methods' => env('BACHS_PAYMENT_METHODS', ''),
        'base_url' => env('BACHS_BASE_URL'),              // optional; chosen from the key prefix
    ],

    // Optional: writes blog drafts for review. Off while the key is empty.
    'indexnow' => [
        'key' => env('INDEXNOW_KEY'),
    ],

    'gemini' => [
        'key' => env('GEMINI_API_KEY'),
        'model' => env('GEMINI_MODEL', 'gemini-3.8-flash'),
    ],

    // Optional: second choice for sorting imported feedback when Gemini is off or busy.
    'openrouter' => [
        'key' => env('OPENROUTER_API_KEY'),
        'model' => env('OPENROUTER_MODEL'),
    ],

    // Optional: channel totals on the homepage and importing comments by video link.
    'youtube' => [
        'key' => env('YOUTUBE_API_KEY'),
    ],

    // Floating WhatsApp enquiry button on the public storefront. Admin →
    // Settings overrides this. International format (234…) or a local 0… number.
    'whatsapp' => [
        'number' => env('WHATSAPP_NUMBER', '2349017317245'),
    ],

];
