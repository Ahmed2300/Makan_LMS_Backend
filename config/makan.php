<?php

return [
    'staging_domain' => env('MAKAN_STAGING_DOMAIN', 'staging.makanedu.com'),
    'frontend_url' => env('MAKAN_FRONTEND_URL', 'https://staging.makanedu.com'),

    'captcha' => [
        'enabled' => env('MAKAN_CAPTCHA_ENABLED', false),
        'provider' => env('MAKAN_CAPTCHA_PROVIDER', 'turnstile'),
        'secret_key' => env('MAKAN_CAPTCHA_SECRET', ''),
        'verify_url' => env('MAKAN_CAPTCHA_VERIFY_URL', 'https://challenges.cloudflare.com/turnstile/v0/siteverify'),
    ],

    'tokens' => [
        'user_access_ttl_minutes' => (int) env('MAKAN_USER_ACCESS_TTL', 120),      // 2 hours (FR-SEC-001)
        'admin_access_ttl_minutes' => (int) env('MAKAN_ADMIN_ACCESS_TTL', 30),     // 30 mins (FR-SEC-001)
        'admin_idle_timeout_minutes' => (int) env('MAKAN_ADMIN_IDLE_TIMEOUT', 30), // 30 mins idle lock (A2)
        'refresh_ttl_days' => (int) env('MAKAN_REFRESH_TTL_DAYS', 7),              // 7 days sliding (FR-SEC-001)
    ],

    'lockout' => [
        'max_attempts' => (int) env('MAKAN_LOCKOUT_MAX_ATTEMPTS', 5), // 5 attempts (Section 07)
        'decay_minutes' => (int) env('MAKAN_LOCKOUT_DECAY_MINUTES', 15), // 15 mins lockout
    ],
];
