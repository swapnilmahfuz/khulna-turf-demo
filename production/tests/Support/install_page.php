<?php

// Runs public/install.php the way a browser would: argv[1] = app folder, argv[2] = JSON of POST fields (or "[]" for a plain visit).
$base = $argv[1];
$post = json_decode($argv[2] ?? '[]', true);
$_SERVER['REQUEST_METHOD'] = $post ? 'POST' : 'GET';
$_SERVER['HTTP_HOST'] = 'turf.example.test';
$_POST = $post;
chdir($base.'/public');
require $base.'/public/install.php';
