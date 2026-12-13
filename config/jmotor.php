<?php

return [
    'otp_mode' => env('OTP_MODE', 'demo'),
    'sms_gateway' => [
        'url' => env('SMS_GATEWAY_URL', ''),
        'api_key' => env('SMS_GATEWAY_API_KEY', ''),
        'from' => env('SMS_GATEWAY_FROM', ''),
        'token' => env('SMS_GATEWAY_TOKEN', ''),
        'username' => env('SMS_GATEWAY_USERNAME', ''),
        'password' => env('SMS_GATEWAY_PASSWORD', ''),
        'timeout' => (int) env('SMS_GATEWAY_TIMEOUT', 10),
        'fallback_to_demo' => filter_var(env('SMS_GATEWAY_FALLBACK_TO_DEMO', true), FILTER_VALIDATE_BOOL),
    ],
    'paymongo' => [
        'enabled' => filter_var(env('PAYMONGO_ENABLED', false), FILTER_VALIDATE_BOOL),
        'secret_key' => env('PAYMONGO_SECRET_KEY', ''),
        'webhook_secret' => env('PAYMONGO_WEBHOOK_SECRET', ''),
    ],
];
