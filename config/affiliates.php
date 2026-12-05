<?php

return [

    // Rate given to new scripts; owners can change it per product (0 disables affiliates).
    'default_pct' => (int) env('AFFILIATE_DEFAULT_PCT', 20),

    // How long a referral link keeps credit for a visitor.
    'cookie_days' => (int) env('AFFILIATE_COOKIE_DAYS', 30),

    // Commissions become payable after the refund window has passed.
    'hold_days' => (int) env('AFFILIATE_HOLD_DAYS', 14),

    'cookie' => 'forge_ref',

];
