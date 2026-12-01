<?php

return [
    // log = write the message to the Laravel log (development, and until a provider is chosen, O17).
    'driver' => env('SMS_DRIVER', 'log'),
    'max_attempts' => 5,
    'backoff_minutes' => [1, 2, 5, 10, 15],
    'brand' => env('SMS_BRAND', 'Khulna Turf'),
];
