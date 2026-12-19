<?php

// invAIse SDK configuration (invaise #764). Values come from your .env; never commit real secrets.
return [
    // https://app.invaise.com, or another invAIse server you were given for testing.
    'base_url' => env('INVAISE_BASE_URL', 'https://app.invaise.com'),

    // Brands -> (brand) -> Checkout API
    'checkout_key' => env('INVAISE_CHECKOUT_KEY'),
    'checkout_secret' => env('INVAISE_CHECKOUT_SECRET'),

    // Organisation -> Products & licences -> License API (or a product line's own pair)
    'license_key' => env('INVAISE_LICENSE_KEY'),
    'license_secret' => env('INVAISE_LICENSE_SECRET'),

    // Organisation -> API
    'api_key' => env('INVAISE_API_KEY'),

    // Product line -> Webhook: signing secret (whsec_...)
    'webhook_secret' => env('INVAISE_WEBHOOK_SECRET'),

    // Seconds before a request to invAIse gives up.
    'timeout' => env('INVAISE_TIMEOUT', 15),
];
