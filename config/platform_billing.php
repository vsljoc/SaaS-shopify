<?php

return [
    'stripe' => [
        'secret_key' => env('STRIPE_SECRET_KEY'),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
    ],
    'razorpay' => [
        'key_id' => env('RAZORPAY_KEY_ID'),
        'key_secret' => env('RAZORPAY_KEY_SECRET'),
        'webhook_secret' => env('RAZORPAY_WEBHOOK_SECRET'),
    ],

    // What people can use without a plan (App\Services\Billing\PlanLimits). null = no limit, 0 = needs a plan.
    // What a plan includes is set under Platform → Plans. Sites of the platform owner have no limits.
    'free' => [
        // Sites without a plan one person can have; the next one needs a plan on one of them.
        'sites' => 1,
        'products.count' => 20,
        'storage.media_bytes' => 250 * 1024 ** 2,
        // The owner is one of them.
        'staff.seats' => 1,
        'inventory.marketplaces' => 0,
        'inventory.orders' => 0,
        'inventory.places' => 1,
        'inventory.purchases' => 0,
        'mcp.connect' => 1,
    ],
];
