<?php

return [
    'gemini' => [
        'api_key' => env('GEMINI_API_KEY'),
        'model' => env('GEMINI_MODEL', 'gemini-3.5-flash-lite'),
        'timeout' => (int) env('GEMINI_TIMEOUT', 20),
    ],
    // How appointment and consultation emails leave the outbox: 'immediate' (after the response) or 'queue' (needs a worker).
    'outbox' => [
        'delivery' => env('OUTBOX_DELIVERY', 'immediate'),
    ],
    'meeting' => [
        'provider' => env('MEETING_PROVIDER', 'manual'),
    ],
    'google_apps_script' => [
        'web_app_url' => env('GOOGLE_APPS_SCRIPT_WEB_APP_URL'),
        'shared_secret' => env('GOOGLE_APPS_SCRIPT_SHARED_SECRET'),
    ],
    'resend' => [
        'api_key' => env('RESEND_API_KEY'),
    ],
    'appointments' => [
        'selection_hold_minutes' => (int) env('APPOINTMENT_SELECTION_HOLD_MINUTES', 10),
        // How long a selected appointment slot is reserved while the parent pays. Enforced on the server.
        'payment_window_minutes' => max(1, (int) env('APPOINTMENT_PAYMENT_WINDOW_MINUTES', 15)),
    ],
    'safepay' => [
        'environment' => env('SAFEPAY_ENV', 'sandbox'),
        'production_enabled' => (bool) env('SAFEPAY_PRODUCTION_ENABLED', false),
        'api_key' => env('SAFEPAY_API_KEY'),
        'secret_key' => env('SAFEPAY_SECRET_KEY'),
        'webhook_secret' => env('SAFEPAY_WEBHOOK_SECRET'),
        'intent' => env('SAFEPAY_INTENT', 'CYBERSOURCE'),
        'hold_minutes' => (int) env('SAFEPAY_HOLD_MINUTES', 55),
        // Refund API path on the Safepay API host; {tracker} is replaced with the payment tracker.
        'refund_path' => env('SAFEPAY_REFUND_PATH', '/order/payments/v3/{tracker}/refund'),
        'api_host' => env('SAFEPAY_ENV', 'sandbox') === 'production'
            ? 'https://api.getsafepay.com'
            : 'https://sandbox.api.getsafepay.com',
        'checkout_host' => env('SAFEPAY_ENV', 'sandbox') === 'production'
            ? 'https://getsafepay.com'
            : 'https://sandbox.api.getsafepay.com',
    ],
    'brevo' => [
        'key' => env('BREVO_API_KEY'),
    ],
];
