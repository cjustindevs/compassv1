<?php

return [
    'enabled' => env('VOICE_CALLS_ENABLED', false),
    'metered_domain' => env('METERED_DOMAIN'),
    'metered_secret' => env('METERED_SECRET_KEY'),
    'ws_host' => env('VOICE_WS_HOST'),
    'ws_port' => (int) env('VOICE_WS_PORT', 443),
    'ws_scheme' => env('VOICE_WS_SCHEME', 'https'),
    'render_hostname' => env('RENDER_EXTERNAL_HOSTNAME'),
    'ring_seconds' => 45,
    'connection_seconds' => 60,
    'heartbeat_seconds' => 45,

    // Call recordings (Privacy Notice, Appendix Q). Audio is encrypted before it is stored.
    // In production, RECORDING_DISK=s3 points at the private Cloudflare R2 bucket (same AWS_* settings
    // as backups); Render's own disk is wiped on every deploy.
    'recording' => [
        'disk' => env('RECORDING_DISK', 'local'),
        'path' => 'compass-voice-recordings',
        'retention_days' => (int) env('RECORDING_RETENTION_DAYS', 365),
        'chunk_seconds' => 10,
        'max_chunk_kb' => 1024,
        // 90-minute session limit at 10-second pieces is 540; the rest is room for restarts.
        'max_chunks' => 700,
        // The last piece arrives just after hang-up.
        'grace_seconds' => 120,
    ],
];
