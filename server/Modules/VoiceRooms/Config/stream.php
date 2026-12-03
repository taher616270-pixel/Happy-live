<?php

// The voice rooms' real-time engine client (UtdStreamEngine); merged under `voice_rooms.stream`.
return [
    // The direct backend endpoint (bypasses the CDN/proxy layer that was dropping ~0.75-2% of concurrent connections). The admin-set
    // `voice_rooms.utd_stream.base_url` setting wins; this is the default (a clone points elsewhere through the env).
    'base_url' => env('UTD_STREAM_BASE_URL', 'https://engine.udt-stream.com/api/v1'),

    'timeout_seconds' => env('UTD_STREAM_TIMEOUT_SECONDS', 10),

    // send-data path only: short timeout + a single extra attempt bounds the worst-case worker hold to ~2 x 6s (vs 3 x 10s with the shared timeout).
    'send_data_timeout_seconds' => env('UTD_STREAM_SEND_TIMEOUT_SECONDS', 6),
    'send_data_retries' => env('UTD_STREAM_SEND_RETRIES', 1),
    'retry_backoff_ms' => env('UTD_STREAM_RETRY_BACKOFF_MS', 150),

    // Read-only seat-mirror measurement (rooms:probe-seat-mirror). OFF everywhere by default so it can ship to every deployment and be
    // enabled on exactly one while the drift is sized. It never writes.
    'seat_probe_enabled' => env('UTD_STREAM_SEAT_PROBE', false),
];
