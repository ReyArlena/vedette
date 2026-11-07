<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Ingestion
    |--------------------------------------------------------------------------
    |
    | Limits for the Sentry compatible ingest endpoints. Bodies over the
    | compressed limit are rejected before decoding, and decoding stops at
    | the decompressed limit to guard against compression bombs.
    |
    */

    'ingest' => [
        'max_compressed_bytes' => (int) env('VEDETTE_INGEST_MAX_COMPRESSED_BYTES', 5 * 1024 * 1024),
        'max_decompressed_bytes' => (int) env('VEDETTE_INGEST_MAX_DECOMPRESSED_BYTES', 20 * 1024 * 1024),
        'rate_limit_per_minute' => (int) env('VEDETTE_INGEST_RATE_LIMIT', 600),
        'queue' => env('VEDETTE_INGEST_QUEUE', 'default'),
    ],

];
