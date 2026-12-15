<?php

$baseDomain = preg_quote((string) env('APP_BASE_DOMAIN', 'ktipen.test'), '#');
$appUrl = rtrim((string) env('APP_URL', 'http://localhost/KTipen/public'), '/');
$isProduction = env('APP_ENV', 'production') === 'production';

$allowedOrigins = array_values(array_unique(array_filter([
    $appUrl,
    'https://' . env('APP_BASE_DOMAIN', 'ktipen.test'),
    'https://app.' . env('APP_BASE_DOMAIN', 'ktipen.test'),
    'https://console.' . env('APP_BASE_DOMAIN', 'ktipen.test'),
    'https://localhost',
    'http://localhost',
])));

$allowedPatterns = [
    "#^https://([a-z0-9-]+\\.)?{$baseDomain}$#i",
];

if (!$isProduction) {
    $allowedPatterns[] = '#^https?://localhost(:[0-9]+)?$#i';
    $allowedPatterns[] = '#^https?://127\\.0\\.0\\.1(:[0-9]+)?$#i';
    $allowedPatterns[] = '#^https?://([a-z0-9-]+\\.)?ktipen\\.test(:[0-9]+)?$#i';
}

return [
    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['*'],

    'allowed_origins' => $allowedOrigins,

    'allowed_origins_patterns' => $allowedPatterns,

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 3600,

    'supports_credentials' => true,
];
