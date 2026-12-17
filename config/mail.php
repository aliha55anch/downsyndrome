<?php

return [
    'default' => env('MAIL_MAILER', 'log'),

    'mailers' => [
        'log' => [
            'transport' => 'log',
            'channel' => env('MAIL_LOG_CHANNEL'),
        ],
        'smtp' => [
            'transport' => 'smtp',
            'scheme' => env('MAIL_SCHEME'),
            'url' => env('MAIL_URL'),
            'host' => env('MAIL_HOST', '127.0.0.1'),
            'port' => env('MAIL_PORT', 2525),
            'username' => env('MAIL_USERNAME'),
            'password' => env('MAIL_PASSWORD'),
            'timeout' => null,
            'local_domain' => env('MAIL_EHLO_DOMAIN', parse_url((string) env('APP_URL', 'http://localhost'), PHP_URL_HOST)),
        ],
        // Resend's supported SMTP endpoint uses the API key as its password.
        'resend' => [
            'transport' => 'smtp',
            'scheme' => 'smtps',
            'url' => null,
            'host' => env('RESEND_SMTP_HOST', 'smtp.resend.com'),
            'port' => (int) env('RESEND_SMTP_PORT', 465),
            'username' => env('RESEND_SMTP_USERNAME', 'resend'),
            'password' => env('RESEND_API_KEY'),
            'timeout' => 30,
            'local_domain' => env('MAIL_EHLO_DOMAIN', parse_url((string) env('APP_URL', 'http://localhost'), PHP_URL_HOST)),
        ],
        // Brevo over its HTTPS API (registered in AppServiceProvider); used where outbound SMTP is blocked.
        'brevo' => [
            'transport' => 'brevo',
        ],
        'array' => [
            'transport' => 'array',
        ],
        'failover' => [
            'transport' => 'failover',
            'mailers' => ['smtp', 'log'],
            'retry_after' => 60,
        ],
    ],

    'from' => [
        'address' => env('MAIL_FROM_ADDRESS', 'noreply@example.com'),
        'name' => env('MAIL_FROM_NAME', 'Little Steps'),
    ],

    'reply_to' => env('MAIL_REPLY_TO_ADDRESS')
        ? ['address' => env('MAIL_REPLY_TO_ADDRESS'), 'name' => env('MAIL_FROM_NAME', 'Little Steps')]
        : ['address' => null],
    'logo_url' => env('MAIL_LOGO_URL'),

    'markdown' => [
        'theme' => 'default',
        'paths' => [
            resource_path('views/vendor/mail'),
        ],
    ],
];
