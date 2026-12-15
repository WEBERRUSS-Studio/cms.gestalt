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
    /** @var string|null Generated nonce for this request */
    private static ?string $nonce = null;

    /**
     * Reset static state at the start of each request.
     * Call this from bootstrap to prevent nonce leakage across requests
     * in persistent PHP workers (PHP-FPM, Swoole, etc.).
     */
    public static function reset(): void
    {
        self::$nonce = null;
    }

    /**
     * Set security headers on the current response.
     *
     * The posture (QUALITY-76 / Decision 0088) decides two things: the CSP's
     * nonce source ('app' embeds the per-request nonce — the panel and API
     * ship inline scripts; 'frontend' carries none — the frontend templates
     * ship no inline scripts, measured) and the cache floor ('app' emits
     * Cache-Control: no-store; 'frontend' emits none — the router applies
     * the per-response-class posture where the class is known: the anonymous
     * page answer is cacheable, the error answer is not).
     *
     * Headers set:
     * - X-Content-Type-Options: nosniff
     *   Prevents MIME type sniffing — forces browser to respect declared Content-Type.
     *   Mitigates drive-by download attacks via content-type confusion.
     *
     * - X-Frame-Options: SAMEORIGIN
     *   Prevents clickjacking — disallows embedding in frames from other origins.
     *   CSP frame-ancestors provides additional/override control.
     *
     * - Content-Security-Policy: (configurable)
     *   Restricts resource loading sources. Configurable via HEADERS_CSP_POLICY constant.
     *   Uses CSP nonces for inline script/style allowlisting.
     *   Mitigates XSS, data injection, and other code injection attacks.
     *
     * - Strict-Transport-Security: max-age={HSTS_MAX_AGE}; includeSubDomains; preload
     *   Enforces HTTPS for this domain and subdomains for the specified max-age.
     *   Configurable via HEADERS_HSTS_MAX_AGE (default: 31536000 = 1 year).
     *   includeSubDomains: applies to all subdomains.
     *   preload: eligible for browser HSTS preload lists (chromium, firefox, safari).
     *
     * - Cross-Origin-Opener-Policy: same-origin
     *   Isolates this document's browsing context to same-origin windows/tabs.
     *   Prevents cross-origin scripts from accessing window.opener after navigation.
     *   Mitigates tabnabbing and reverse tabnapping attacks.
     *
     * - Cross-Origin-Embedder-Policy: require-corp (optional)
     *   Blocks cross-origin content that doesn't explicitly grant permission.
     *   ONLY enable when site is fully self-hosted with no cross-origin resources.
     *   Off by default because require-corp breaks:
     *     - Embedded Google Maps, analytics pixels
     *     - Third-party fonts/CDNs without CORP headers
     *     - Image hosting services
     *   Enable via HEADERS_COEP constant (set to 'require-corp').
     *
     * - Cross-Origin-Resource-Policy: same-origin
     *   Prevents other origins from reading this resource's content.
     *   Works with COEP to enforce a strict cross-origin isolation model.
     *
     * - Referrer-Policy: strict-origin-when-cross-origin
     *   Controls referrer information sent with requests.
     *   Sends full URL for same-origin, origin only for cross-origin, nothing for downgrade.
     *
     * - Permissions-Policy: geolocation=(), microphone=(), camera=()
     *   Restricts browser feature access — disables geolocation, microphone, camera.
     *   Additional features can be restricted by extending this header.
     */
    public static function security(string $posture = 'app'): void
    {
        // Ensure nonce is fresh for this request (prevents cross-request leakage)
        self::$nonce = null;

        // X-Content-Type-Options: Prevents MIME type sniffing
        header('X-Content-Type-Options: nosniff');

        // X-Frame-Options: Prevents clickjacking
        header('X-Frame-Options: SAMEORIGIN');

        // Content-Security-Policy: restricts resource loading. The posture
        // decides the nonce source (QUALITY-76 / Decision 0088): the app
        // posture (panel, API) keeps the per-request nonce — those surfaces
        // ship inline scripts; the frontend posture carries none — the
        // frontend templates ship no inline scripts (measured), and on a
        // cacheable page a shared nonce would be false comfort anyway.
        $nonce = $posture === 'frontend' ? null : self::generateNonce();
        $csp = self::buildCspPolicy($nonce, $posture, self::declaredEmbedHosts());
        header('Content-Security-Policy: ' . $csp);

        if ($posture !== 'frontend') {
            // Prevent caching of pages with CSP nonces (nonce changes per request)
            header('Cache-Control: no-store, no-cache, must-revalidate');
            header('Pragma: no-cache');
        }
        // The frontend posture emits no Cache-Control here: the page cache's
        // freshness depends on the response class, and the router applies it
        // where the class is known (cacheable page answer vs no-store error)
        // — a second Cache-Control header from this door would be invalid.

        // Strict-Transport-Security: Enforces HTTPS (configurable max-age, includeSubDomains, preload)
        $hstsMaxAge = defined('HEADERS_HSTS_MAX_AGE') ? HEADERS_HSTS_MAX_AGE : 31536000;
        $hstsIncludeSubDomains = defined('HEADERS_HSTS_INCLUDE_SUBDOMAINS') ? HEADERS_HSTS_INCLUDE_SUBDOMAINS : true;
        $hstsPreload = defined('HEADERS_HSTS_PRELOAD') ? HEADERS_HSTS_PRELOAD : true;

        $hstsValue = 'max-age=' . $hstsMaxAge;
        if ($hstsIncludeSubDomains) {
            $hstsValue .= '; includeSubDomains';
        }
        if ($hstsPreload) {
            $hstsValue .= '; preload';
        }
        header('Strict-Transport-Security: ' . $hstsValue);

        // Cross-Origin-Opener-Policy: Isolates browsing context to same-origin
        // Prevents cross-origin scripts from accessing window.opener after navigation
        header('Cross-Origin-Opener-Policy: same-origin');

        // Cross-Origin-Embedder-Policy: Blocks cross-origin content without explicit permission
        // OFF BY DEFAULT — only enable when site is fully self-hosted
        if (defined('HEADERS_COEP')) {
            header('Cross-Origin-Embedder-Policy: ' . HEADERS_COEP);
        }

        // Cross-Origin-Resource-Policy: Prevents other origins from reading this resource
        header('Cross-Origin-Resource-Policy: same-origin');

        // Note: X-XSS-Protection removed — deprecated per OWASP 2024 guidance.
        // CSP frame-ancestors and origin policies provide equivalent or better protection.

        // Referrer-Policy: Controls referrer information sent with requests
        header('Referrer-Policy: strict-origin-when-cross-origin');

        // Permissions-Policy: Restricts browser feature access
        header('Permissions-Policy: geolocation=(), microphone=(), camera=()');
    }

    /**
     * Generate a cryptographically secure random nonce.
     *
     * @return string 32-character hex string (16 bytes)
     */
    private static function generateNonce(): string
    {
        if (self::$nonce === null) {
            self::$nonce = bin2hex(random_bytes(16));
        }
        return self::$nonce;
    }

    /**
     * Build the CSP policy string with the given nonce.
     *
     * If HEADERS_CSP_POLICY is defined, it is used as-is (backwards compatibility).
     * Otherwise, a nonce-based policy is built.
     *
     * @param string $nonce The nonce to embed in script-src and style-src
     * @return string The complete CSP policy string
     */
    /**
     * Build the effective Content-Security-Policy string for this build.
     *
     * Public for introspection/tests; the header itself is emitted via
     * self::security(). The posture decides the nonce source: 'app' embeds
     * the nonce in script-src (the panel's inline scripts); 'frontend'
     * carries no nonce source (QUALITY-76 / Decision 0088 — the frontend
     * ships no inline scripts, and a cached nonce-pair is public).
     *
     * @param string|null $nonce The nonce to embed in script-src (app posture)
     * @param string $posture 'app' (default) or 'frontend'
     * @return string The complete CSP policy string
     */
    public static function buildCspPolicy(?string $nonce = null, string $posture = 'app', array $frameSrc = []): string
    {
        // If a custom policy is defined, use it (backwards compatibility)
        if (defined('HEADERS_CSP_POLICY')) {
            return HEADERS_CSP_POLICY;
        }

        // Default CSP policy. QUALITY-76 / Decision 0088: the nonce source
        // rides where inline code lives — the frontend templates carry no
        // inline scripts (measured: the panel is the only surface reading
        // getNonce()), and on a cacheable page the nonce is false comfort
        // anyway: a shared cached nonce-pair is readable by any public fetch.
        // The frontend's real injection defense is the escape-first content
        // sink (Decision 0045). The app posture (panel, API) is unchanged.
        $policy = "default-src 'self'; ";
        $policy .= $posture === 'frontend'
            ? "script-src 'self'; "
            : "script-src 'self' 'nonce-{$nonce}'; ";
        // No nonce here: per the CSP spec, a nonce in a directive's source list
        // makes the browser ignore 'unsafe-inline' for that directive entirely.
        // The panel relies on inline style="" attributes throughout (show/hide
        // toggles, dynamic widths, positioning) — with a nonce present, every one
        // of those was silently blocked, so 'unsafe-inline' alone is used instead.
        $policy .= "style-src 'self' 'unsafe-inline' fonts.googleapis.com; ";
        $policy .= "img-src 'self' data:; ";
        // data: is required for inline icon fonts (e.g. swiper-icons ships its
        // font as a data: URI); data: carries no exfiltratable origin.
        $policy .= "font-src 'self' fonts.gstatic.com data:; ";
        // blob: is required for media the page builds itself in memory: MSE (the
        // only path to HLS in Chrome/Firefox) hands the <video> a blob: URL, and
        // with no media-src that falls back to default-src 'self' and is refused
        // (weberruss.studio C32). blob: names no network origin and no
        // exfiltration target - only objects this origin created.
        $policy .= "media-src 'self' blob:; ";
        $policy .= "connect-src 'self'; ";
        // SEC-12 / Decision 0089: frame-src — default-deny stays. The shipped
        // video block renders youtube-nocookie/vimeo iframes; with no frame-src
        // the fallback refused every cross-origin frame and the block loaded
        // empty. The declared hosts (the design packages' manifests, aggregated
        // by security()) ride; a package that declares nothing gets 'self'
        // only — the effective behavior of today, named as a directive. The
        // manifest is package data: malformed entries are ignored, never
        // admitted (scheme, path and port are not bare origins).
        $frameSources = ["'self'"];
        foreach ($frameSrc as $host) {
            if (is_string($host) && self::isBareOrigin($host)) {
                $frameSources[] = $host;
            }
        }
        $policy .= 'frame-src ' . implode(' ', array_unique($frameSources)) . '; ';
        $policy .= "frame-ancestors 'self'; ";
        $policy .= "object-src 'none'; ";
        $policy .= "base-uri 'self'; ";
        $policy .= "form-action 'self';";

        return $policy;
    }

    /**
     * SEC-12 / Decision 0089 — the embed hosts the activated design packages
     * declare. The declaration surface is the manifest (`embed_hosts`): the
     * package that renders an embed declares the hosts it renders. Default-deny
     * stays — a package declaring nothing contributes nothing, and the policy's
     * frame-src carries 'self' only. The malformed-entry rule lives in the
     * builder (isBareOrigin); this aggregation keeps the list clean at the
     * source so the directive never carries a value the builder would refuse.
     *
     * @return list<string> bare origins (or `*.`-prefixed source expressions)
     */
    public static function declaredEmbedHosts(): array
    {
        $hosts = [];

        foreach (ExtensionManager::instance()->getActivated() as $extension) {
            if (!$extension->isDesignExtension()) {
                continue;
            }
            foreach ((array) ($extension->manifest()['embed_hosts'] ?? []) as $host) {
                if (is_string($host) && self::isBareOrigin($host)) {
                    $hosts[] = $host;
                }
            }
        }

        return array_values(array_unique($hosts));
    }

    /**
     * A bare origin (CSP convention): a hostname, optionally `*.`-prefixed (the
     * subdomain wildcard — a CSP source expression, not a scheme or a path).
     * Scheme, path, port and whitespace are not bare origins.
     */
    private static function isBareOrigin(string $host): bool
    {
        return (bool) preg_match(
            '/^(?:\*\.)?[a-z0-9](?:[a-z0-9-]*[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]*[a-z0-9])?)+$/i',
            $host
        );
    }

    /**
     * Get the current request nonce for use in HTML script/style tags.
     *
     * @return string The nonce string
     * @throws \RuntimeException if called before security() was invoked
     */
    public static function getNonce(): string
    {
        if (self::$nonce === null) {
            throw new \RuntimeException('Nonce not generated. Headers::security() must be called first.');
        }
        return self::$nonce;
    }

    /**
     * Check if a nonce has been generated for the current request.
     *
     * @return bool true if a nonce exists
     */
    public static function hasNonce(): bool
    {
        return self::$nonce !== null;
    }
}
