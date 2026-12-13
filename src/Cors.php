<?php

declare(strict_types=1);

final class Cors
{
    public static function handle(array $config): void
    {
        $allowedOrigins = $config['sse']['cors_origin'] ?? [];

        $origin = $_SERVER['HTTP_ORIGIN'] ?? '';

        header('Vary: Origin');

        if (
            $origin !== '' &&
            in_array($origin, $allowedOrigins, true)
        ) {
            header('Access-Control-Allow-Origin: ' . $origin);
        }

        header('Access-Control-Allow-Methods: GET, OPTIONS');
        header('Access-Control-Allow-Headers: Authorization, Accept, Content-Type, Last-Event-ID');
        header('Access-Control-Max-Age: 86400');

        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
            http_response_code(204);
            exit;
        }
    }
}
