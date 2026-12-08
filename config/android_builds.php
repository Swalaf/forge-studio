<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Android app builds for buyers
    |--------------------------------------------------------------------------
    |
    | Scripts whose buyers need their own Android app (e.g. Sandroid SMS) can
    | ask this server to build it. Forge Studio checks the licence, then starts
    | a GitHub Actions workflow in the product's repository; the workflow
    | uploads the finished APK back to the callback route.
    |
    | github_token: fine-grained token with "Actions: read and write" on the
    | build repositories. callback_secret: the same random value stored as the
    | FORGE_CALLBACK_SECRET secret in each build repository.
    |
    */

    'github_token' => env('ANDROID_BUILD_GITHUB_TOKEN'),

    'callback_secret' => env('ANDROID_BUILD_CALLBACK_SECRET'),

    /*
    | Product slug => repository, workflow file and branch to build from.
    */
    'products' => [
        'swiftsms-jLyqx' => [ // Sandroid SMS
            'repository' => env('ANDROID_BUILD_SANDROID_REPOSITORY', 'adeluxs/sandroid-sms'),
            'workflow' => 'build-buyer-apk.yml',
            'ref' => env('ANDROID_BUILD_SANDROID_REF', 'main'),
        ],
    ],

    'max_builds_per_day' => (int) env('ANDROID_BUILD_MAX_PER_DAY', 5),

    'timeout_minutes' => (int) env('ANDROID_BUILD_TIMEOUT_MINUTES', 45),

    'keep_days' => (int) env('ANDROID_BUILD_KEEP_DAYS', 7),

    'max_apk_kilobytes' => (int) env('ANDROID_BUILD_MAX_APK_KB', 150 * 1024),

];
