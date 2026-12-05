<?php

return [
    'url' => env('FGXLOGISTICS_API_URL', 'http://localhost:8000'),
    'username' => env('FGXMART_API_USERNAME'),
    'password' => env('FGXMART_API_PASSWORD'),
    // Both endpoints share a 60-request/minute limit.
    'request_interval_ms' => 1100,
];
