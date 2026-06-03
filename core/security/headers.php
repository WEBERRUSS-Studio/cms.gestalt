<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - Security headers
 *
 * Provides security-related HTTP headers to protect against common web attacks.
 */

class Headers
{
    /**
     * Set security headers on the current response.
     *
     * headers set:
     * - X-content-Type-Options: Prevents MIME type sniffing
     * - X-Frame-Options: Prevents clickjacking
     * - content-Security-Policy: Restricts resource loading
     * - Strict-Transport-Security: Enforces HTTPS (HSTS)
     * - Referrer-Policy: Controls referrer information
     * - Permissions-Policy: Restricts browser feature access
     */
    public static function security(): void
    {
        header('X-content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');

        // content-Security-Policy — configurable via HEADERS_CSP_POLICY constant
        $csp = defined('HEADERS_CSP_POLICY') ? HEADERS_CSP_POLICY : "default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline' fonts.googleapis.com; img-src 'self' data:; font-src 'self' fonts.gstatic.com; connect-src 'self'; frame-ancestors 'self'";
        header('content-Security-Policy: ' . $csp);

        // Strict-Transport-Security — configurable via HEADERS_HSTS_MAX_AGE constant
        $hstsMaxAge = defined('HEADERS_HSTS_MAX_AGE') ? HEADERS_HSTS_MAX_AGE : 31536000;
        header('Strict-Transport-Security: max-age=' . $hstsMaxAge . '; includeSubDomains; preload');

        // Note: X-XSS-Protection removed — deprecated per OWASP 2024 guidance.
        // CSP frame-ancestors and origin policies provide equivalent or better protection.
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Permissions-Policy: geolocation=(), microphone=(), camera=()');
    }
}
