<?php

return [
    // none = online booking is off; fake = a test page that pretends to be the gateway (NEVER on the live site); sslcommerz = the real one
    'driver' => env('PAYMENT_DRIVER', 'none'),
    // the fake gateway is refused when APP_ENV=production unless this is true (for a demo site only)
    'allow_fake_in_production' => (bool) env('PAYMENT_ALLOW_FAKE', false),
    'currency' => 'BDT',
    'sslcommerz' => [
        'store_id' => env('SSLCOMMERZ_STORE_ID'),
        'store_password' => env('SSLCOMMERZ_STORE_PASSWORD'),
        'sandbox' => (bool) env('SSLCOMMERZ_SANDBOX', true),
        'hosts' => ['sandbox.sslcommerz.com', 'securepay.sslcommerz.com'],   // the payment page may only be on these
    ],
];
