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

        // Default for the Settings page: the largest single event stored, in
        // kilobytes. Larger events are dropped and users are emailed. Sentry
        // itself allows 1 MB. 0 means no limit beyond the body limits above.
        'max_event_kb' => (int) env('VEDETTE_INGEST_MAX_EVENT_KB', 1024),
        'queue' => env('VEDETTE_INGEST_QUEUE', 'default'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Alerts
    |--------------------------------------------------------------------------
    |
    | Defaults for the Settings page. Users who receive alerts are emailed
    | once when an issue is new, every time a resolved issue comes back, and
    | when an issue spikes.
    |
    */

    'alerts' => [
        'enabled' => (bool) env('VEDETTE_ALERTS_ENABLED', true),
        // An unresolved issue that is still happening this many hours after
        // its last email sends one "still occurring" reminder. 0 means never.
        'reminder_hours' => (int) env('VEDETTE_ALERTS_REMINDER_HOURS', 24),

        // A project emails about events dropped for being too large at most
        // once per this many minutes; later drops are counted in the next one.
        'dropped_notice_minutes' => (int) env('VEDETTE_DROPPED_NOTICE_MINUTES', 60),

        // Alert emails and the jobs that decide on them use their own queue,
        // so they never wait behind a backlog of events. Horizon works it
        // with the "supervisor-alerts" supervisor; a plain queue worker
        // needs --queue=alerts,default.
        'queue' => env('VEDETTE_ALERTS_QUEUE', 'alerts'),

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
    | Default for the Settings page. Events older than this many days are
    | deleted by vedette:prune, along with issues that have no events left.
    | 0 keeps everything forever.
    |
    */

    'retention_days' => (int) env('VEDETTE_RETENTION_DAYS', 0),

    // Default for the Settings page. Only this many of an issue's latest
    // events keep their details (stack trace, request, breadcrumbs). Older
    // ones stay counted, with their time, level, environment and release.
    // 0 keeps the details of every event.
    'event_details_per_issue' => (int) env('VEDETTE_EVENT_DETAILS_PER_ISSUE', 0),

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
