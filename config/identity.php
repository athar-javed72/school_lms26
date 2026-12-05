<?php

declare(strict_types=1);

return [
    'require_two_factor_for_sensitive' => (bool) env('IDENTITY_REQUIRE_TWO_FACTOR_FOR_SENSITIVE', true),

    'device_token_cookie' => env('IDENTITY_DEVICE_TOKEN_COOKIE', 'darsora_device'),

    'breached_password_check' => (bool) env('IDENTITY_BREACHED_PASSWORD_CHECK', true),

    'otp' => [
        'ttl_minutes' => 5,
        'max_attempts' => 5,
        'resend_seconds' => 60,
        'max_sends_per_hour' => 5,
    ],

    'password_reset' => [
        'ttl_minutes' => 60,
    ],
];
