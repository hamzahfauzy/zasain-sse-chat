<?php

declare(strict_types=1);

namespace App;

final class Authenticator
{
    public static function userId(): int
    {
        $token = self::bearerToken();

        $config = require dirname(__DIR__) . '/config/app.php';
        $url = $config['auth']['me_url'];

        if (!$url) {
            self::abort(500, 'Auth endpoint belum dikonfigurasi.');
        }

        $curl = curl_init($url);

        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $token,
                'Accept: application/json',
            ],
        ]);

        $response = curl_exec($curl);
        $httpCode = (int) curl_getinfo(
            $curl,
            CURLINFO_HTTP_CODE
        );

        $curlError = curl_error($curl);

        curl_close($curl);

        if ($response === false) {
            error_log('SSE Auth error: ' . $curlError);

            self::abort(503, 'Authentication service unavailable.');
        }

        if ($httpCode === 401 || $httpCode === 403) {
            self::abort(401, 'Unauthenticated.');
        }

        if ($httpCode < 200 || $httpCode >= 300) {
            self::abort(503, 'Authentication service unavailable.');
        }

        $result = json_decode($response, true);

        if (!is_array($result)) {
            self::abort(503, 'Invalid authentication response.');
        }

        // Mengikuti response API ZasainAja:
        // data berisi objek pengguna secara langsung.
        $userId = $result['data']['id'] ?? null;

        if (
            !is_numeric($userId) ||
            (int) $userId < 1
        ) {
            self::abort(401, 'Invalid user identity.');
        }

        return (int) $userId;
    }

    private static function bearerToken(): string
    {
        $header = $_SERVER['HTTP_AUTHORIZATION'] ?? '';

        if (
            !preg_match(
                '/^Bearer\s+([a-zA-Z0-9._~-]+)$/i',
                trim($header),
                $matches
            )
        ) {
            self::abort(401, 'Bearer token required.');
        }

        return $matches[1];
    }

    private static function abort(
        int $code,
        string $message
    ): never {
        http_response_code($code);

        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');

        echo json_encode([
            'status' => 'error',
            'message' => $message,
            'data' => [],
        ]);

        exit;
    }
}