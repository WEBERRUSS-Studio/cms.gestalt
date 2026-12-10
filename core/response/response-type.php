<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - Response Type Enum
 *
 * Standardized response types for API endpoints.
 * Replaces magic string constants with a typed enum.
 */
enum ResponseType: string
{
    /**
     * Success response
     */
    case SUCCESS = 'success';

    /**
     * Error response
     */
    case ERROR = 'error';

    /**
     * Created resource (201)
     */
    case CREATED = 'created';

    /**
     * Deleted resource (204)
     */
    case DELETED = 'deleted';

    /**
     * Validation error response
     */
    case VALIDATION_ERROR = 'validation_error';

    /**
     * Unauthorized response
     */
    case UNAUTHORIZED = 'unauthorized';

    /**
     * Forbidden response
     */
    case FORBIDDEN = 'forbidden';

    /**
     * Not found response
     */
    case NOT_FOUND = 'not_found';

    /**
     * Conflict response (e.g., duplicate resource)
     */
    case CONFLICT = 'conflict';

    /**
     * Method not allowed response (405)
     */
    case METHOD_NOT_ALLOWED = 'method_not_allowed';

    /**
     * Server error response
     */
    case SERVER_ERROR = 'server_error';

    /**
     * Get the HTTP status code for this response type.
     */
    public function statusCode(): int
    {
        return match ($this) {
            self::SUCCESS => 200,
            self::CREATED => 201,
            self::DELETED => 204,
            self::VALIDATION_ERROR => 422,
            self::UNAUTHORIZED => 401,
            self::FORBIDDEN => 403,
            self::NOT_FOUND => 404,
            self::CONFLICT => 409,
            self::METHOD_NOT_ALLOWED => 405,
            self::ERROR => 400,
            self::SERVER_ERROR => 500,
        };
    }

    /**
     * Check if this response type indicates an error.
     */
    public function isError(): bool
    {
        return match ($this) {
            self::ERROR,
            self::VALIDATION_ERROR,
            self::UNAUTHORIZED,
            self::FORBIDDEN,
            self::NOT_FOUND,
            self::CONFLICT,
            self::METHOD_NOT_ALLOWED,
            self::SERVER_ERROR => true,
            default => false,
        };
    }

    /**
     * Get a ResponseType from a string value.
     *
     * @param string $value The string value.
     * @return self The corresponding ResponseType.
     * @throws \ValueError If the value is not a case value (enum's own contract —
     * the @throws used to name InvalidArgumentException, which nothing throws).
     */
    public static function fromString(string $value): self
    {
        return self::from($value);
    }

    /**
     * Get all response type labels.
     *
     * @return list<string>
     */
    public static function labels(): array
    {
        return array_map(fn(self $type) => $type->value, self::cases());
    }
}
