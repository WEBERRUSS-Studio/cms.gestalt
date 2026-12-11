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
    /** Maximum number of active tokens in the pool per session */
    private const MAX_TOKENS = 5;

    /** Session key for the token pool */
    private const TOKEN_POOL_KEY = '_csrf_token_pool';

    /**
     * Get a CSRF token from the token pool.
     *
     * Uses a pool of tokens to support multi-tab usage:
     * - Up to MAX_TOKENS active tokens can exist simultaneously
     * - Each new page load gets a fresh token
     * - Old tokens remain valid until the pool is full
     *
     * @return string The current CSRF token
     */
    public static function token(): string
    {
        if (session_status() === \PHP_SESSION_NONE) {
            session_start();
        }

        // Load token pool from session
        $tokens = $_SESSION[self::TOKEN_POOL_KEY] ?? [];

        // If pool is empty or too small, generate a new token
        if (empty($tokens) || count($tokens) < 3) {
            $tokens[] = bin2hex(random_bytes(32));
        }

        // Clean up: keep only the last MAX_TOKENS tokens
        if (count($tokens) > self::MAX_TOKENS) {
            $tokens = array_slice($tokens, -self::MAX_TOKENS);
        }

        // Save updated pool
        $_SESSION[self::TOKEN_POOL_KEY] = $tokens;

        // Return the most recent token
        return end($tokens);
    }

    /**
     * Validate a CSRF token against the token pool.
     *
     * If validation succeeds, the token is removed from the pool
     * to prevent replay attacks.
     *
     * @param string|null $token The token to validate
     * @return bool true if valid, false otherwise
     */
    public static function validate(?string $token): bool
    {
        if (session_status() === \PHP_SESSION_NONE) {
            session_start();
        }

        $tokens = $_SESSION[self::TOKEN_POOL_KEY] ?? [];

        if (empty($token) || empty($tokens)) {
            return false;
        }

        // Check if token exists in the pool
        $found = false;
        foreach ($tokens as $t) {
            if (hash_equals($t, $token)) {
                $found = true;
                break;
            }
        }

        if (!$found) {
            return false;
        }

        // Remove the validated token from the pool (prevents replay attacks)
        $_SESSION[self::TOKEN_POOL_KEY] = array_values(array_filter($tokens, function ($t) use ($token) {
            return !hash_equals($t, $token);
        }));

        return true;
    }

    /**
     * Validate CSRF token from request
     */
    public static function validateRequest(): bool
    {
        // Header-based API-token auth is CSRF-immune: a token in a custom
        // request header cannot be attached by a cross-origin request, so
        // token-authenticated clients skip CSRF validation entirely.
        if (Auth::isApiTokenAuth()) {
            return true;
        }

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
     * Require CSRF validation; answer 419 when the token did not validate.
     *
     * C40: every answer carries the token the NEXT request must use in
     * `X-CSRF-Token`. Tokens are single-use (validate() removes the one that
     * validated), so a client that posts a token itself - the panel API client and a
     * extension settings page - could otherwise write exactly once per page render, and
     * would have to re-implement this hand-out plus the 419 replay on its own.
     * weberruss.studio measured nine settings doors that had (board row B27,
     * docs/audits/2026-10-30-b27-extension-settings-token-lifecycle.md).
     *
     * The hand-out runs AFTER validation, deliberately: token() returns the newest
     * member of the pool, which is the very token this request just spent when it is
     * read before validate(). It sits outside the branch so both answers carry it -
     * the 419 is the one a client replays from.
     */
    public static function require(): void
    {
        $validated = self::validateRequest();

        self::handOutToken();

        if (!$validated) {
            // 419 (not 403) so the frontend's CSRF-expiry retry logic (which
            // only triggers on 419) can refresh the token and retry automatically.
            http_response_code(419);
            header('Content-Type: application/json; charset=utf-8');

            echo json_encode([
                'success' => false,
                'message' => 'CSRF token validation failed.',
                'errors' => ['_csrf_token' => 'The CSRF token is invalid or missing.']
            ]);

            exit;
        }
    }

    /**
     * Emit the token the next request of this session must carry.
     *
     * @return string The token put on the response
     */
    public static function handOutToken(): string
    {
        $next = self::token();
        header('X-CSRF-Token: ' . $next);

        return $next;
    }
}

// Global helper function
function csrf_token(): string
{
    return Csrf::token();
}
