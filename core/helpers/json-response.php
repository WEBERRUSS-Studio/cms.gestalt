<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - JSON response Helper
 *
 * Utilities for generating JSON API responses.
 * Uses ResponseType enum for consistent status code mapping.
 */
class JsonResponse
{
    /**
     * Send a JSON response.
     *
     * @param ResponseType $type The response type.
     * @param mixed $data Optional data payload.
     * @param string $message Optional message.
     * @param array|null $errors Optional error details.
     */
    private static function sendJson(ResponseType $type, mixed $data = null, string $message = '', ?array $errors = null, int $overrideStatus = 0, ?array $fieldErrors = null): void
    {
        $status = $overrideStatus > 0 ? $overrideStatus : $type->statusCode();

        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');

        $response = ['success' => !$type->isError()];
        if ($message !== '') $response['message'] = $message;
        if ($data !== null) $response['data'] = $data;
        if ($errors !== null) $response['errors'] = $errors;
        // E34: field-keyed validation errors (field => list of messages) - the flat
        // list cannot be mapped back to a control, this can.
        if ($fieldErrors !== null && $fieldErrors !== []) $response['fieldErrors'] = $fieldErrors;

        echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * Send a success response.
     *
     * @param mixed $data Optional data payload.
     * @param string $message Optional success message.
     * @param int $httpCode HTTP status code override (default 200).
     */
    public static function success(mixed $data = null, string $message = '', int $httpCode = 200): void
    {
        self::sendJson(ResponseType::SUCCESS, $data, $message, overrideStatus: $httpCode);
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
        self::sendJson(ResponseType::ERROR, message: $message, errors: $errors, overrideStatus: $httpCode);
    }

    /**
     * Send a validation failure response.
     *
     * @param array $errors Validation errors.
     * @param string $message Optional message.
     * @param array|null $fieldErrors Optional field-keyed map (field => list of messages).
     */
    public static function validationFailure(array $errors, string $message = 'Validation failed.', ?array $fieldErrors = null): void
    {
        self::sendJson(ResponseType::VALIDATION_ERROR, message: $message, errors: $errors, fieldErrors: $fieldErrors);
    }

    /**
     * Send a not-found response.
     *
     * @param string $message Error message.
     */
    public static function notFound(string $message = 'Resource not found.'): void
    {
        self::sendJson(ResponseType::NOT_FOUND, message: $message);
    }

    /**
     * Send a conflict response.
     *
     * @param string $message Error message.
     */
    public static function conflict(string $message = 'Resource already exists.'): void
    {
        self::sendJson(ResponseType::CONFLICT, message: $message);
    }

    /**
     * Send a method-not-allowed response.
     *
     * @param string $message Error message.
     * @param string $allow Comma-separated allowed methods (sets the Allow header).
     */
    public static function methodNotAllowed(string $message = 'Method not allowed.', string $allow = ''): void
    {
        if ($allow !== '') {
            header('Allow: ' . $allow);
        }
        self::sendJson(ResponseType::METHOD_NOT_ALLOWED, message: $message);
    }

    /**
     * Send an unauthorized response.
     *
     * @param string $message Error message.
     */
    public static function unauthorized(string $message = 'Unauthorized.'): void
    {
        self::sendJson(ResponseType::UNAUTHORIZED, message: $message);
    }

    /**
     * Send a forbidden response.
     *
     * @param string $message Error message.
     */
    public static function forbidden(string $message = 'Forbidden.'): void
    {
        self::sendJson(ResponseType::FORBIDDEN, message: $message);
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

        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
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
        header('Content-Type: application/json; charset=utf-8');
        header('Retry-After: ' . ($retryAfter ?? 60));
        $response = ['success' => false, 'message' => $message];
        if ($retryAfter !== null) $response['retryAfter'] = $retryAfter;
        echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * Send a custom JSON response.
     *
     * @param array $data Full response array.
     * @param int $httpCode HTTP status code.
     */
    public static function make(array $data, int $httpCode = 200): void
    {
        http_response_code($httpCode);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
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
        $data = [
            'items' => $items,
            'pagination' => [
                'currentPage' => $currentPage,
                'perPage' => $perPage,
                'total' => $total,
                'lastPage' => $lastPage,
                'hasMore' => $currentPage < $lastPage,
            ],
        ];
        self::sendJson(ResponseType::SUCCESS, $data, $message);
    }
}
