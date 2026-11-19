<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Ingestion
    |--------------------------------------------------------------------------
    |
    | Limits for the Sentry compatible ingest endpoints. Bodies over the
    | compressed limit are rejected before decoding, and decoding stops at
    | the decompressed limit to guard against compression bombs. The rate
    | limit is the default for the Settings page: events accepted per
    | project per minute, where 0 means unlimited.
    |
    */

    'ingest' => [
        'max_compressed_bytes' => (int) env('VEDETTE_INGEST_MAX_COMPRESSED_BYTES', 5 * 1024 * 1024),
        'max_decompressed_bytes' => (int) env('VEDETTE_INGEST_MAX_DECOMPRESSED_BYTES', 20 * 1024 * 1024),
        'rate_limit_per_minute' => (int) env('VEDETTE_INGEST_RATE_LIMIT', 0),
        'queue' => env('VEDETTE_INGEST_QUEUE', 'default'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Alerts
    |--------------------------------------------------------------------------
    |
    | Defaults for the Settings page. Users who receive alerts are emailed
    | when an issue is new or regresses (at most once per throttle window
    | per issue), and once more when an issue spikes.
    |
    */

    'alerts' => [
        'enabled' => (bool) env('VEDETTE_ALERTS_ENABLED', true),
        'throttle_minutes' => (int) env('VEDETTE_ALERTS_THROTTLE_MINUTES', 60),

        // One extra email when an issue gets busy: "threshold" events within
        // "window_minutes" send a spike alert, then that issue's spike alerts
        // pause for "mute_minutes". Other issues and projects are unaffected.
        'spike' => [
            'enabled' => (bool) env('VEDETTE_SPIKE_ALERTS_ENABLED', true),
            'threshold' => (int) env('VEDETTE_SPIKE_THRESHOLD', 5),
            'window_minutes' => (int) env('VEDETTE_SPIKE_WINDOW_MINUTES', 10),
            'mute_minutes' => (int) env('VEDETTE_SPIKE_MUTE_MINUTES', 60),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Retention
    |--------------------------------------------------------------------------
    |
    | Events older than this many days are deleted by vedette:prune, along
    | with issues that have no events left.
    |
    */

    'retention_days' => (int) env('VEDETTE_RETENTION_DAYS', 30),

    /*
    |--------------------------------------------------------------------------
    | Magic links
    |--------------------------------------------------------------------------
    |
    | How long the "View issue" login links in alert emails stay valid.
    |
    */

    'magic_link_hours' => (int) env('VEDETTE_MAGIC_LINK_HOURS', 24),

    /*
    |--------------------------------------------------------------------------
    | API
    |--------------------------------------------------------------------------
    |
    | Default for the Settings page: /api/v1 requests allowed per user per
    | minute. 0 means unlimited.
    |
    */

    'api' => [
        'rate_limit_per_minute' => (int) env('VEDETTE_API_RATE_LIMIT', 0),
    ],

];
