<?php
declare(strict_types=1);

if (!function_exists('api_set_headers')) {
    function api_set_headers(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Access-Control-Allow-Origin: *');
        header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
    }
}

if (!function_exists('api_success')) {
    function api_success(array $data = [], string $message = 'OK', int $statusCode = 200): void
    {
        http_response_code($statusCode);
        echo json_encode([
            'ok' => true,
            'message' => $message,
            'data' => $data,
        ], JSON_UNESCAPED_UNICODE);
    }
}

if (!function_exists('api_error')) {
    function api_error(string $message, int $statusCode = 422, ?string $code = null, array $details = []): void
    {
        http_response_code($statusCode);
        echo json_encode([
            'ok' => false,
            'message' => $message,
            'error_code' => $code,
            'details' => $details,
        ], JSON_UNESCAPED_UNICODE);
    }
}
