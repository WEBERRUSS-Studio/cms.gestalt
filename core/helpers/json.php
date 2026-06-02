<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - JSON response Helper
 *
 * Utilities for generating JSON API responses.
 */

class JsonResponse
{
    private static function send($data, int $status = 200): void
    {
        http_response_code($status);
        header('content-Type: Application/json');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public static function success(mixed $data = null, string $message = '', int $httpCode = 200): void
    {
        $response = ['success' => true];
        if ($message !== '') $response['message'] = $message;
        if ($data !== null) $response['data'] = $data;
        self::send($response, $httpCode);
    }

    public static function error(string $message, ?array $errors = null, int $httpCode = 400): void
    {
        $response = ['success' => false, 'message' => $message];
        if ($errors !== null && !empty($errors)) $response['errors'] = $errors;
        self::send($response, $httpCode);
    }

    public static function validationFailure(array $errors, int $httpCode = 422): void
    {
        self::send(['success' => false, 'message' => 'Validation failed.', 'errors' => $errors], $httpCode);
    }

    public static function notFound(string $message = 'Resource not found.'): void
    {
        self::send(['success' => false, 'message' => $message], 404);
    }

    public static function conflict(string $message = 'Resource already exists.'): void
    {
        self::send(['success' => false, 'message' => $message], 409);
    }

    public static function methodNotAllowed(string $message = 'Method not allowed.'): void
    {
        self::send(['success' => false, 'message' => $message], 405);
    }

    public static function unauthorized(string $message = 'Unauthorized.'): void
    {
        self::send(['success' => false, 'message' => $message], 401);
    }

    public static function forbidden(string $message = 'Forbidden.'): void
    {
        self::send(['success' => false, 'message' => $message], 403);
    }

    public static function tooManyRequests(string $message = 'Too many requests.', ?int $retryAfter = null): void
    {
        http_response_code(429);
        header('content-Type: Application/json');
        header('Retry-After: ' . ($retryAfter ?? 60));
        $response = ['success' => false, 'message' => $message];
        if ($retryAfter !== null) $response['retryAfter'] = $retryAfter;
        echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public static function serverError(string $message, bool $debug = false): void
    {
        $response = ['success' => false, 'message' => $debug ? $message : 'An internal error occurred.'];
        if ($debug) $response['error'] = $message;
        self::send($response, 500);
    }

    public static function make(array $data, int $httpCode = 200): void
    {
        self::send($data, $httpCode);
    }

    public static function paginated(array $items, int $currentPage, int $perPage, int $total, string $message = ''): void
    {
        $lastPage = max(1, (int) ceil($total / $perPage));
        $response = [
            'success' => true,
            'data' => $items,
            'pagination' => [
                'currentPage' => $currentPage,
                'perPage' => $perPage,
                'total' => $total,
                'lastPage' => $lastPage,
                'hasMore' => $currentPage < $lastPage,
            ],
        ];
        if ($message !== '') $response['message'] = $message;
        self::send($response);
    }
}
