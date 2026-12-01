<?php

return [
    // where uploaded pictures are stored (inside public/, so the web server can show them; names are long random strings)
    'root' => env('FEED_UPLOAD_ROOT', public_path('uploads')),
    'story_hours' => 24,
    'news_days' => 15,
    'max_kb' => 5120,
    'max_side' => 1600,        // pictures are made smaller than this when the hosting has GD
    'max_pixels' => 36_000_000, // refuse huge pictures (they would use all the memory when opened)
];
