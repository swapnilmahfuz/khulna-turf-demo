<?php

return [
    // none = online booking is off; fake = a test page that pretends to be the gateway (NEVER on the live site); bkash = bKash PGW (R41); sslcommerz = the card/bank gateway (not planned)
    'driver' => env('PAYMENT_DRIVER', 'none'),
    // the fake gateway is refused when APP_ENV=production unless this is true (for a demo site only)
    'allow_fake_in_production' => (bool) env('PAYMENT_ALLOW_FAKE', false),
    'currency' => 'BDT',
    'bkash' => [
        'app_key' => env('BKASH_APP_KEY'),
        'app_secret' => env('BKASH_APP_SECRET'),
        'username' => env('BKASH_USERNAME'),
        'password' => env('BKASH_PASSWORD'),
        'sandbox' => (bool) env('BKASH_SANDBOX', true),
        // from bKash's documentation; check them against the sandbox account on the first real run
        'sandbox_url' => env('BKASH_SANDBOX_URL', 'https://tokenized.sandbox.bka.sh/v1.2.0-beta'),
        'live_url' => env('BKASH_LIVE_URL', 'https://tokenized.pay.bka.sh/v1.2.0-beta'),
    ],
    'sslcommerz' => [
        'store_id' => env('SSLCOMMERZ_STORE_ID'),
        'store_password' => env('SSLCOMMERZ_STORE_PASSWORD'),
        'sandbox' => (bool) env('SSLCOMMERZ_SANDBOX', true),
        'hosts' => ['sandbox.sslcommerz.com', 'securepay.sslcommerz.com'],   // the payment page may only be on these
    ],
];
