<?php

return [
    // The first Owner account, created by `php artisan db:seed`. The password comes from .env and has NO default.
    'owner' => [
        'name' => env('OWNER_NAME', 'Owner'),
        'login' => env('OWNER_LOGIN'),
        'password' => env('OWNER_PASSWORD'),
    ],
    'turf' => [
        'name' => env('TURF_NAME', 'Khulna Turf'),
        'code' => env('TURF_CODE', 'KT'),
    ],
];
