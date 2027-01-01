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
        // How many sites one person can have without a plan.
        'sites.count' => 1,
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

    // The same for chatbots and the calendar (App\Services\Ai\AiPlans). 0 or missing = needs a plan.
    'free_tools' => [
        'ai.assistants' => 1,
        'ai.storefront_chatbot' => 1,
        'ai.deployments' => 1,
        'ai.sources' => 5,
        'ai.knowledge_bytes' => 2 * 1024 ** 2,
        'calendar.event_types' => 1,
    ],
    // AI credits everybody gets once, to try a chatbot. 0 = none.
    'free_credits' => 20,
];
