<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
        'scheme' => 'https',
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'supabase' => [
        'url' => env('SUPABASE_URL', ''),
        // Public browser key only (anon). Never use the service-role key here.
        'anon_key' => env('SUPABASE_ANON_KEY', ''),
        'key' => env('SUPABASE_SERVICE_ROLE_KEY', ''),
        'bucket' => env('SUPABASE_BUCKET', 'proofs'),
        // Keep existing public-bucket deployments working. Set this to false
        // when the Supabase bucket is private so the app issues short-lived
        // signed object URLs instead of redirecting to a public URL.
        'bucket_public' => env('SUPABASE_BUCKET_PUBLIC', true),
        // Server-declared realtime channel names. Keep payloads signal-only.
        'realtime_dashboard_channel' => env('SUPABASE_REALTIME_DASHBOARD_CHANNEL', 'trifair-dashboard'),
        'realtime_public_stats_channel' => env('SUPABASE_REALTIME_PUBLIC_STATS_CHANNEL', 'trifair-public-stats'),
        'realtime_user_channel_prefix' => env('SUPABASE_REALTIME_USER_CHANNEL_PREFIX', 'trifair-user-'),
        // Server-only JWT secret used to mint short-lived Realtime auth tokens.
        // Never expose this to the browser. Required for private realtime.
        'jwt_secret' => env('SUPABASE_JWT_SECRET', ''),
        'realtime_jwt_ttl' => (int) env('SUPABASE_REALTIME_JWT_TTL', 300),
        // Disabled by default. Enable only after approved DB/RLS/channel auth.
        'realtime_private_enabled' => (bool) env('SUPABASE_REALTIME_PRIVATE_ENABLED', false),
        'realtime_public_enabled' => (bool) env('SUPABASE_REALTIME_PUBLIC_ENABLED', false),
    ],

    'cleanup_token' => env('CLEANUP_TOKEN', ''),

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI'),
    ],

    'sendinblue' => [
        'key_identifier' => env('SENDINBLUE_KEY_IDENTIFIER', 'api-key'),
        // Trimmed so a key pasted into a dashboard with a stray space or newline
        // still works — a raw space makes the HTTP header invalid and the send fails.
        'key' => trim((string) env('SENDINBLUE_KEY')),
    ],

    // Gmail API transport (no custom domain required). When all four values are
    // present, TransactionalMail sends every notification through Gmail so the
    // mailbox provider sees a genuinely authenticated Gmail message.
    'gmail_api' => [
        'client_id' => trim((string) env('GMAIL_API_CLIENT_ID')),
        'client_secret' => trim((string) env('GMAIL_API_CLIENT_SECRET')),
        'refresh_token' => trim((string) env('GMAIL_API_REFRESH_TOKEN')),
        'sender' => trim((string) env('GMAIL_API_SENDER', env('MAIL_FROM_ADDRESS'))),
    ],

];
