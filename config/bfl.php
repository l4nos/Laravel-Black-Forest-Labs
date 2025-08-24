<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Black Forest Labs API Key
    |--------------------------------------------------------------------------
    |
    | Your Black Forest Labs API key. You can get this from your BFL dashboard.
    | It's recommended to store this in your .env file as BFL_API_KEY.
    |
    */

    'api_key' => env('BFL_API_KEY'),

    /*
    |--------------------------------------------------------------------------
    | File Storage Configuration
    |--------------------------------------------------------------------------
    |
    | Configure how generated images should be stored when jobs complete.
    |
    */

    'storage' => [
        // Whether to automatically store generated files
        'store_files' => env('BFL_STORE_FILES', true),

        // Storage disk to use (must be configured in config/filesystems.php)
        'disk' => env('BFL_STORAGE_DISK', 'local'),

        // Path prefix for stored files
        'path_prefix' => env('BFL_STORAGE_PATH_PREFIX', 'generated-bfl-images'),

        // Whether to make stored files publicly accessible
        'public' => env('BFL_STORAGE_PUBLIC', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Job Processing Configuration
    |--------------------------------------------------------------------------
    |
    | Settings for how BFL jobs are processed and tracked.
    |
    */

    'jobs' => [
        // Default queue connection for BFL queue jobs
        'queue_connection' => env('BFL_QUEUE_CONNECTION', 'default'),

        // Default queue name for BFL queue jobs
        'queue_name' => env('BFL_QUEUE_NAME', 'default'),

        // Default polling settings for sync mode
        'polling' => [
            'max_attempts' => env('BFL_POLLING_MAX_ATTEMPTS', 120),
            'delay_seconds' => env('BFL_POLLING_DELAY_SECONDS', 3),
            'timeout_seconds' => env('BFL_POLLING_TIMEOUT_SECONDS', 600), // 10 minutes
        ],

        // Automatic cleanup of completed jobs (in days, null to disable)
        'cleanup_after_days' => env('BFL_CLEANUP_AFTER_DAYS', 30),
    ],

    /*
    |--------------------------------------------------------------------------
    | HTTP Client Options
    |--------------------------------------------------------------------------
    |
    | Options to pass to the underlying HTTP client (Guzzle).
    |
    */

    'http_client_options' => [
        'timeout' => env('BFL_HTTP_TIMEOUT', 60),
        'connect_timeout' => env('BFL_HTTP_CONNECT_TIMEOUT', 10),
        'verify' => env('BFL_HTTP_VERIFY_SSL', true),
        'headers' => [
            'User-Agent' => 'Laravel-BFL/' . (defined('BFL_VERSION') ? BFL_VERSION : '1.0.0'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Default Generation Settings
    |--------------------------------------------------------------------------
    |
    | Default settings for image generation requests.
    |
    */

    'defaults' => [
        'model' => env('BFL_DEFAULT_MODEL', 'flux-1-pro'),
        'safety_tolerance' => env('BFL_DEFAULT_SAFETY_TOLERANCE', 2),
        'steps' => env('BFL_DEFAULT_STEPS', 28),
        'guidance' => env('BFL_DEFAULT_GUIDANCE', 2.5),
        'output_format' => env('BFL_DEFAULT_OUTPUT_FORMAT', 'jpeg'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Webhook Configuration
    |--------------------------------------------------------------------------
    |
    | Configure webhooks for job completion notifications.
    |
    */

    'webhooks' => [
        // Default webhook URL for job completion
        'url' => env('BFL_WEBHOOK_URL'),

        // Webhook secret for verification
        'secret' => env('BFL_WEBHOOK_SECRET'),

        // Whether to use webhooks by default
        'enabled' => env('BFL_WEBHOOKS_ENABLED', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Logging Configuration
    |--------------------------------------------------------------------------
    |
    | Configure logging for BFL operations.
    |
    */

    'logging' => [
        // Log channel to use (must be configured in config/logging.php)
        'channel' => env('BFL_LOG_CHANNEL', 'default'),

        // Log level for BFL operations
        'level' => env('BFL_LOG_LEVEL', 'info'),

        // Whether to log API requests and responses
        'log_api_calls' => env('BFL_LOG_API_CALLS', false),
    ],

];