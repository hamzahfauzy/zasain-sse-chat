<?php

declare(strict_types=1);

$config = require dirname(__DIR__) . '/config/app.php';

require dirname(__DIR__) . '/src/Cors.php';

// Gunakan konfigurasi yang sudah dibaca dari .env
Cors::handle($config);

date_default_timezone_set($config['timezone']);

require dirname(__DIR__) . '/src/Database.php';
require dirname(__DIR__) . '/src/Authenticator.php';
require dirname(__DIR__) . '/src/StreamController.php';

use App\Database;
use App\StreamController;

$path = parse_url(
    $_SERVER['REQUEST_URI'] ?? '/',
    PHP_URL_PATH
);

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($path === '/health' && $method === 'GET') {
    try {
        Database::connection()->query('SELECT 1');

        http_response_code(200);
        header('Content-Type: application/json');

        echo json_encode([
            'status' => 'success',
            'message' => 'SSE service is running.',
            'data' => [
                'service' => 'conversation-sse',
                'database' => 'connected',
            ],
        ]);
    } catch (Throwable $e) {
        error_log('Health check: ' . $e->getMessage());

        http_response_code(503);
        header('Content-Type: application/json');

        echo json_encode([
            'status' => 'error',
            'message' => 'Service unavailable.',
            'data' => [],
        ]);
    }

    exit;
}

if ($path === '/stream' && $method === 'GET') {
    (new StreamController())->handle();
    exit;
}

http_response_code(404);
header('Content-Type: application/json');

echo json_encode([
    'status' => 'error',
    'message' => 'Endpoint not found.',
    'data' => [],
]);
