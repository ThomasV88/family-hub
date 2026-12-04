<?php

return [

    /*
    | Directory holding oauth-private.key and oauth-public.key. Dev: storage (php artisan passport:keys).
    | Servers: a read-only secret mount per stack (never committed, repo is public).
    */
    'keys_path' => env('PASSPORT_KEYS_PATH', storage_path()),

    // Lifetimes in force between explicit mints and for the OAuth flow of phase 18.
    // Staging gets 2-minute access tokens by default so the refresh path is exercised constantly (APP_ENV=staging).
    'access_token_minutes' => (int) env('API_ACCESS_TOKEN_MINUTES', env('APP_ENV') === 'staging' ? 2 : 60),
    'refresh_token_days' => (int) env('API_REFRESH_TOKEN_DAYS', 30),
    'personal_default_days' => (int) env('API_PERSONAL_DEFAULT_DAYS', 30),

    /*
    | Token lifetimes offered to the admin, in days. null = unlimited: the JWT still gets a finite exp (20 years);
    | api_grants.expires_at (null = unlimited) is the authority.
    */
    'lifetimes' => [
        'd30' => 30,
        'd90' => 90,
        'y1' => 365,
        'unlimited' => null,
    ],

    // Requests per minute per token (AI: per hour and per day); unauthenticated per IP.
    'throttles' => [
        'default' => 120,
        'sensitive' => 60,
        'ai_hour' => 10,
        'ai_day' => 30,
        'unauthenticated' => 30,
    ],

    // The MCP transport (plan 18-07): result size cap and the per-grant request limit.
    'mcp' => [
        'max_result_bytes' => 65536,
        'transport_per_minute' => 240,
    ],

];
