<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Pixelforge API
    |--------------------------------------------------------------------------
    */

    'base_url' => env('PIXELFORGE_BASE_URL', 'https://pixelforge.promptedit.dev/v1'),

    'api_key' => env('PIXELFORGE_API_KEY'),

    'webhook_secret' => env('PIXELFORGE_WEBHOOK_SECRET'),

    // HTTP timeouts in seconds.
    'timeout' => (int) env('PIXELFORGE_TIMEOUT', 10),
    'connect_timeout' => (int) env('PIXELFORGE_CONNECT_TIMEOUT', 5),

    // After a 401 the key is treated as revoked for this long, so we stop
    // calling the API with a dead key.
    'revoked_key_cache_seconds' => 300,

    /*
    |--------------------------------------------------------------------------
    | Webhooks
    |--------------------------------------------------------------------------
    |
    | Set the public URL of this path as the webhook URL of the API key in the
    | Pixelforge dashboard. Signatures older than the tolerance are rejected
    | to stop replays.
    |
    */

    'webhook' => [
        'path' => 'webhooks/pixelforge',
        'tolerance_seconds' => 300,
    ],

    /*
    |--------------------------------------------------------------------------
    | Submitting generations
    |--------------------------------------------------------------------------
    |
    | Rate limits, concurrency limits and overloads are retried (respecting
    | Retry-After, with exponential backoff) for at most `retry_for_seconds`.
    |
    */

    'submit' => [
        'retry_for_seconds' => 600,
        'base_backoff_seconds' => 2,
        'max_backoff_seconds' => 60,
    ],

    /*
    |--------------------------------------------------------------------------
    | Polling fallback
    |--------------------------------------------------------------------------
    |
    | Webhook delivery isn't guaranteed. In-flight generations that haven't been
    | updated for this long are polled with GET /v1/generations/{id}.
    |
    */

    'sync' => [
        'stale_after_seconds' => 120,
    ],

    /*
    |--------------------------------------------------------------------------
    | Images
    |--------------------------------------------------------------------------
    |
    | Pixelforge image URLs expire 24 hours after completion, so finished
    | images are downloaded and kept on this disk.
    |
    */

    'images' => [
        'disk' => 'public',
        'directory' => 'generations',
    ],

    'queue' => env('PIXELFORGE_QUEUE', 'default'),

    'log_channel' => env('PIXELFORGE_LOG_CHANNEL', 'pixelforge'),

    /*
    |--------------------------------------------------------------------------
    | Pricing
    |--------------------------------------------------------------------------
    |
    | Users pay Pixelforge's cost plus this markup, in basis points
    | (2500 = 25%). All money in the app is integer nanodollars (1e-9 USD).
    |
    */

    'markup_bps' => 2500,

    /*
    |--------------------------------------------------------------------------
    | Pricing fallback
    |--------------------------------------------------------------------------
    |
    | The live values come from GET /v1/pricing (cached). These are only used
    | if that endpoint can't be reached. Rates are USD per 1M tokens.
    |
    */

    'pricing' => [
        'rates' => [
            'input_text_tokens' => '5.00',
            'input_image_tokens' => '10.00',
            'output_tokens' => '40.00',
            'reasoning_tokens' => '12.50',
        ],
        'tokens' => [
            'characters_per_text_token' => 4,
            'text_token_variance' => 0.15,
            'per_reference_image' => 765,
            'output' => [
                'low' => ['1024x1024' => 280, '1536x1024' => 420, '1024x1536' => 420],
                'medium' => ['1024x1024' => 1100, '1536x1024' => 1650, '1024x1536' => 1650],
                'high' => ['1024x1024' => 4300, '1536x1024' => 6450, '1024x1536' => 6450],
            ],
            'reasoning' => [
                'low' => ['min' => 0, 'max' => 500],
                'medium' => ['min' => 200, 'max' => 2000],
                'high' => ['min' => 1000, 'max' => 8000],
            ],
        ],
    ],

    'pricing_cache_seconds' => 600,

    /*
    |--------------------------------------------------------------------------
    | Credit packages (fake purchases), in whole US dollars
    |--------------------------------------------------------------------------
    */

    'credit_packages' => [5, 10, 25],

];
