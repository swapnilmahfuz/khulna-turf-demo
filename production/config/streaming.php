<?php

return [
    // Google OAuth client (Google Cloud -> APIs & Services -> Credentials). Never commit the real values.
    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
    ],
    // A Stream Box that sent no heartbeat for this many seconds shows as offline.
    'device_offline_after' => 90,
    // Watch page: wrong tries allowed per Watch ID + address in the lock window.
    'watch_max_tries' => 5,
    'watch_lock_seconds' => 900,
];
