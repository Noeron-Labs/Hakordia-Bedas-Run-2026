<?php

return [
    'enabled' => (bool) env('ADMISSION_ENABLED', false),
    'limit' => (int) env('ADMISSION_LIMIT', 40),
    // Compatibility with existing cached configuration; vacant positions now fill up to limit.
    'rate' => (int) env('ADMISSION_RATE', 1),
    'entry_seconds' => 120,
    'waiting_seconds' => 90,
    'resume_seconds' => 1800,
    'max_waiting' => 20000,
    'prefix' => env('ADMISSION_PREFIX', 'hakordia:admission:v1:'),
    'host' => env('REDIS_HOST', '127.0.0.1'),
    'port' => (int) env('REDIS_PORT', 6379),
    'password' => env('REDIS_PASSWORD'),
    'database' => (int) env('REDIS_DB', 0),
    'secure_cookie' => (bool) env('SESSION_SECURE_COOKIE', true),
];
