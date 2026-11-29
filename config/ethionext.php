<?php

return [
    'accounts' => ['reset_ttl_minutes' => 60],
    'otp' => [
        'ttl_minutes' => (int) env('OTP_TTL_MINUTES', 10),
        'max_attempts' => (int) env('OTP_MAX_ATTEMPTS', 5),
        'delivery' => env('OTP_DELIVERY', 'email'),
        'resend_cooldown_seconds' => (int) env('OTP_RESEND_COOLDOWN_SECONDS', 60),
        'send_window_seconds' => (int) env('OTP_SEND_WINDOW_SECONDS', 600),
        'max_per_target_per_window' => (int) env('OTP_MAX_PER_TARGET_PER_WINDOW', 3),
        // This quota is a rolling 24-hour window, independent of challenge rotation.
        'max_per_target_per_day' => (int) env('OTP_MAX_PER_TARGET_PER_DAY', 10),
        'send_per_ip_per_ten_minutes' => (int) env('OTP_SEND_PER_IP_PER_TEN_MINUTES', 10),
        'verify_per_ip_per_ten_minutes' => (int) env('OTP_VERIFY_PER_IP_PER_TEN_MINUTES', 15),
    ],
];
