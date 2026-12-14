<?php

$envOrigins = array_values(array_filter(array_map(
    static fn (string $origin) => rtrim(trim($origin), '/'),
    explode(',', (string) env('CORS_ALLOWED_ORIGINS', 'http://localhost:5173,http://127.0.0.1:5173'))
)));

$frontendUrl = rtrim(trim((string) env('FRONTEND_URL', '')), '/');
if ($frontendUrl !== '' && !in_array($frontendUrl, $envOrigins, true)) {
    $envOrigins[] = $frontendUrl;
}

$allowVercelPreviews = filter_var(
    env('CORS_ALLOW_VERCEL_PREVIEWS', true),
    FILTER_VALIDATE_BOOLEAN
);

return [
    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['*'],

    'allowed_origins' => $envOrigins,

    'allowed_origins_patterns' => $allowVercelPreviews
        ? ['#^https://[a-z0-9-]+(-[a-z0-9-]+)*\.vercel\.app$#']
        : [],

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 0,

    'supports_credentials' => false,
];
