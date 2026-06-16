<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - CSRF Protection
 *
 * Provides CSRF token generation and validation.
 */

class Csrf
{
    /**
     * Flag to rotate token after successful validation.
     */
    private static bool $rotateAfterValidate = false;

    /**
     * Get the current CSRF token
     */
    public static function token(): string
    {
        if (session_status() === \PHP_SESSION_NONE) {
            session_start();
        }

        if (empty($_SESSION['_csrf_token'])) {
            $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
        }

        return $_SESSION['_csrf_token'];
    }

    /**
     * Rotate the CSRF token: invalidate the old one and generate a fresh token.
     * Returns the new token.
     */
    public static function rotate(): string
    {
        if (session_status() === \PHP_SESSION_NONE) {
            session_start();
        }

        $oldToken = $_SESSION[self::class . '_token'] ?? $_SESSION['_csrf_token'] ?? null;
        $newToken = self::token();

        // Mark old tokens as used (store in a separate array, bounded to prevent memory leak)
        if (!isset($_SESSION['csrf_used_tokens'])) {
            $_SESSION['csrf_used_tokens'] = [];
        }
        if ($oldToken) {
            $_SESSION['csrf_used_tokens'][] = $oldToken;
            // Keep only the last 50 used tokens to prevent unbounded growth
            if (count($_SESSION['csrf_used_tokens']) > 50) {
                $_SESSION['csrf_used_tokens'] = array_slice($_SESSION['csrf_used_tokens'], -50);
            }
        }

        return $newToken;
    }

    /**
     * Enable automatic token rotation after successful validation.
     */
    public static function enableRotationAfterValidate(): void
    {
        self::$rotateAfterValidate = true;
    }

    /**
     * Validate a CSRF token
     */
    public static function validate(?string $token): bool
    {
        if (session_status() === \PHP_SESSION_NONE) {
            session_start();
        }

        if (empty($token) || empty($_SESSION['_csrf_token'] ?? null)) {
            return false;
        }

        // Check against the current valid token
        if (!hash_equals($_SESSION['_csrf_token'], $token)) {
            return false;
        }

        // Check that the token hasn't been used before
        $usedTokens = $_SESSION['csrf_used_tokens'] ?? [];
        foreach ($usedTokens as $usedToken) {
            if (hash_equals($usedToken, $token)) {
                return false;
            }
        }

        // Rotate token after successful validation if enabled
        if (self::$rotateAfterValidate) {
            self::rotate();
            self::$rotateAfterValidate = false;
        }

        return true;
    }

    /**
     * Validate CSRF token from request
     */
    public static function validateRequest(): bool
    {
        $token = $_POST['_csrf_token'] ?? null;

        // Also check X-CSRF-Token request header (case-insensitive)
        if ($token === null) {
            $token = self::headerValue('X-CSRF-Token');
        }

        return self::validate($token);
    }

    private static function headerValue(string $name): ?string
    {
        // PHP stores HTTP headers as HTTP_<UPPER_UNDERSCORED>
        $key = 'HTTP_' . strtoupper(str_replace('-', '_', $name));
        return $_SERVER[$key] ?? null;
    }

    /**
     * Require CSRF validation, throw exception if invalid
     */
    public static function require(): void
    {
        if (!self::validateRequest()) {
            http_response_code(403);
            header('Content-Type: application/json');
            
            echo json_encode([
                'success' => false,
                'message' => 'CSRF token validation failed.',
                'errors' => ['_csrf_token' => 'The CSRF token is invalid or missing.']
            ]);
            
            exit;
        }
    }
}

// Global helper function
function csrf_token(): string
{
    return Csrf::token();
}
