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
    private static function send(mixed $data, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * Send a success response.
     *
     * @param mixed $data Optional data payload.
     * @param string $message Optional success message.
     * @param int $httpCode HTTP status code (default 200).
     */
    public static function success(mixed $data = null, string $message = '', int $httpCode = 200): void
    {
        $response = ['success' => true];
        if ($message !== '') $response['message'] = $message;
        if ($data !== null) $response['data'] = $data;
        self::send($response, $httpCode);
    }

    /**
     * Send an error response.
     *
     * @param string $message Error message.
     * @param array|null $errors Optional structured error details.
     * @param int $httpCode HTTP status code (default 400).
     */
    public static function error(string $message, ?array $errors = null, int $httpCode = 400): void
    {
        $response = ['success' => false, 'message' => $message];
        if ($errors !== null && !empty($errors)) $response['errors'] = $errors;
        self::send($response, $httpCode);
    }

    /**
     * Send a validation failure response.
     *
     * @param array $errors Validation errors.
     * @param int $httpCode HTTP status code (default 422).
     */
    public static function validationFailure(array $errors, int $httpCode = 422): void
    {
        self::send(['success' => false, 'message' => 'Validation failed.', 'errors' => $errors], $httpCode);
    }

    /**
     * Send a not-found response.
     *
     * @param string $message Error message.
     */
    public static function notFound(string $message = 'Resource not found.'): void
    {
        self::send(['success' => false, 'message' => $message], 404);
    }

    /**
     * Send a conflict response.
     *
     * @param string $message Error message.
     */
    public static function conflict(string $message = 'Resource already exists.'): void
    {
        self::send(['success' => false, 'message' => $message], 409);
    }

    /**
     * Send a method-not-allowed response.
     *
     * @param string $message Error message.
     */
    public static function methodNotAllowed(string $message = 'Method not allowed.'): void
    {
        self::send(['success' => false, 'message' => $message], 405);
    }

    /**
     * Send an unauthorized response.
     *
     * @param string $message Error message.
     */
    public static function unauthorized(string $message = 'Unauthorized.'): void
    {
        self::send(['success' => false, 'message' => $message], 401);
    }

    /**
     * Send a forbidden response.
     *
     * @param string $message Error message.
     */
    public static function forbidden(string $message = 'Forbidden.'): void
    {
        self::send(['success' => false, 'message' => $message], 403);
    }

    /**
     * Send a too-many-requests response.
     *
     * @param string $message Error message.
     * @param int|null $retryAfter Seconds to wait before retrying.
     */
    public static function tooManyRequests(string $message = 'Too many requests.', ?int $retryAfter = null): void
    {
        http_response_code(429);
        header('Content-Type: application/json');
        header('Retry-After: ' . ($retryAfter ?? 60));
        $response = ['success' => false, 'message' => $message];
        if ($retryAfter !== null) $response['retryAfter'] = $retryAfter;
        echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * Send a server-error response.
     *
     * @param string $message Exception message (used when debug is true).
     * @param bool $debug Whether to expose the exception message.
     */
    public static function serverError(string $message, bool $debug = false): void
    {
        $response = ['success' => false, 'message' => $debug ? $message : 'An internal error occurred.'];
        if ($debug) $response['error'] = $message;
        self::send($response, 500);
    }

    /**
     * Send a custom JSON response.
     *
     * @param array $data Full response array.
     * @param int $httpCode HTTP status code.
     */
    public static function make(array $data, int $httpCode = 200): void
    {
        self::send($data, $httpCode);
    }

    /**
     * Send a paginated response.
     *
     * @param array $items List of items for the current page.
     * @param int $currentPage Current page number.
     * @param int $perPage Items per page.
     * @param int $total Total items across all pages.
     * @param string $message Optional message.
     */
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
