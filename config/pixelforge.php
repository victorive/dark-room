<?php

return [

    'base_url' => env('PIXELFORGE_BASE_URL', 'https://pixelforge.promptedit.dev/v1'),

    'api_key' => env('PIXELFORGE_API_KEY'),

    'webhook_secret' => env('PIXELFORGE_WEBHOOK_SECRET'),

    'webhook_tolerance' => (int) env('PIXELFORGE_WEBHOOK_TOLERANCE', 300),

    // A decimal string, never a float.
    'markup' => env('PIXELFORGE_MARKUP', '1.25'),

    'http' => [
        'connect_timeout' => 3,
        'timeout' => 8,
        'max_inline_retry_after' => 2,
    ],

    'pricing_cache_seconds' => 300,

    'submission' => [
        'max_attempts' => 8,
        'give_up_after_minutes' => 15,
    ],

    'reconcile' => [
        'stale_after_seconds' => 45,
        // Pixelforge allows 60 requests/minute per account.
        'max_requests_per_run' => 20,
    ],

];
