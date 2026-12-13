<?php

declare(strict_types=1);

$envFile = dirname(__DIR__) . '/.env';

if (!is_file($envFile)) {
    throw new RuntimeException('.env file tidak ditemukan.');
}

$env = parse_ini_file($envFile, false, INI_SCANNER_RAW);

if ($env === false) {
    throw new RuntimeException('Gagal membaca konfigurasi .env');
}

return [
    'timezone' => $env['APP_TIMEZONE'] ?? 'UTC',

    'database' => [
        'host' => $env['DB_HOST'] ?? '127.0.0.1',
        'port' => (int) ($env['DB_PORT'] ?? 3306),
        'name' => $env['DB_NAME'] ?? '',
        'user' => $env['DB_USER'] ?? '',
        'pass' => $env['DB_PASS'] ?? '',
    ],

    'auth' => [
        'me_url' => $env['AUTH_ME_URL'] ?? '',
    ],

    'sse' => [
        'poll_interval' => max(
            1,
            (int) ($env['SSE_POLL_INTERVAL'] ?? 1)
        ),

        'heartbeat_interval' => max(
            5,
            (int) ($env['SSE_HEARTBEAT_INTERVAL'] ?? 15)
        ),

        'max_execution_time' => (int) (
            $env['SSE_MAX_EXECUTION_TIME'] ?? 0
        ),

        'cors_origin' => array_filter(
            array_map(
                'trim',
                explode(',', $env['SSE_CORS_ORIGIN'] ?? '')
            )
        ),
    ],
];