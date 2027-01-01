<?php

declare(strict_types=1);

return [
    // Seconds one background run may work before it hands over to the next (workers stop a job after 150).
    'run_seconds' => (int) env('INVENTORY_RUN_SECONDS', 60),

    'amazon' => [
        'token_url' => 'https://api.amazon.com/auth/o2/token',
        // Store => [marketplace id, API address of its region].
        'stores' => [
            'IN' => ['A21TJRUUN4KGV', 'https://sellingpartnerapi-eu.amazon.com', 'India (amazon.in)'],
            'AE' => ['A2VIGQ35RCS4UG', 'https://sellingpartnerapi-eu.amazon.com', 'United Arab Emirates (amazon.ae)'],
            'UK' => ['A1F83G8C2ARO7P', 'https://sellingpartnerapi-eu.amazon.com', 'United Kingdom (amazon.co.uk)'],
            'DE' => ['A1PA6795UKMFR9', 'https://sellingpartnerapi-eu.amazon.com', 'Germany (amazon.de)'],
            'US' => ['ATVPDKIKX0DER', 'https://sellingpartnerapi-na.amazon.com', 'United States (amazon.com)'],
            'CA' => ['A2EUQ1WTGCTBG2', 'https://sellingpartnerapi-na.amazon.com', 'Canada (amazon.ca)'],
            'AU' => ['A39IBJ37TRP1C6', 'https://sellingpartnerapi-fe.amazon.com', 'Australia (amazon.com.au)'],
            'SG' => ['A19VAU5U5O7RUS', 'https://sellingpartnerapi-fe.amazon.com', 'Singapore (amazon.sg)'],
        ],
    ],

    'flipkart' => [
        'token_url' => 'https://api.flipkart.net/oauth-service/oauth/token',
        // Flipkart's pages give this address for orders; for listings they only give the path.
        'base_url' => env('FLIPKART_API_URL', 'https://api.flipkart.net/sellers'),
    ],

    'shopify' => ['version' => env('SHOPIFY_API_VERSION', '2026-10')],

    // Sellers sign in at these three. The keys of our own apps there are entered under Platform → Marketplace apps.
    'ebay' => [
        'sign_in_url' => 'https://auth.ebay.com/oauth2/authorize',
        'api_url' => 'https://api.ebay.com',
        'identity_url' => 'https://apiz.ebay.com/commerce/identity/v1/user/',
        'graphql_url' => 'https://graphqlapi.ebay.com/graphql',
    ],
    'etsy' => ['sign_in_url' => 'https://www.etsy.com/oauth/connect', 'api_url' => 'https://api.etsy.com/v3'],
    'walmart' => ['sign_in_url' => 'https://login.account.wal-mart.com/authorize', 'api_url' => 'https://marketplace.walmartapis.com'],
];
