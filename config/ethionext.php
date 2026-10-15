<?php

return [
    'otp' => [
        'ttl_minutes' => env('OTP_TTL_MINUTES', 10),
        'ttl_seconds' => env('OTP_TTL_MINUTES', 10) * 60,
        'max_attempts' => env('OTP_MAX_ATTEMPTS', 5),

        'delivery' => env('OTP_DELIVERY', 'log'),

        'reveal_in_dev' => env('OTP_REVEAL_IN_DEV', true),
        'log_channel' => env('OTP_LOG_CHANNEL', 'stack'),

        'resend_cooldown_seconds' => env('OTP_RESEND_COOLDOWN_SECONDS', 60),
        'max_per_target_per_day' => env('OTP_MAX_PER_TARGET_PER_DAY', 10),
    ],
];
