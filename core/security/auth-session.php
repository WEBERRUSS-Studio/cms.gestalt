<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - authentication, the session lifecycle
 *
 * GODFILE-12 split: the session lifecycle — cookie hygiene, startSession,
 * check + validateSessionTimeout (the idle/absolute timeouts), the identity
 * readers (user/username), the API-token identity (apiToken/
 * isApiTokenAuth/tokenHeaderValue/userForToken) and logout. Reason: these
 * change when a session rule changes; the gates, the credentials cost and
 * the password lifecycle do not.
 *
 * The trait is the seam that moves code with zero substitution: self::
 * calls (configFile(), the attempt() cost parity) and the static caches
 * ($user, $apiTokenCache) resolve against the composing Auth, and the
 * public surface never moves. Bodies verbatim — session behaviour is the
 * contract (cookie names, session keys, timeout semantics).
 */
trait AuthSession
{
    /**
     * Expire conflicting session cookies if installed in a subdirectory.
     *
     * If BASE_URL is not '/', browsers may store multiple session cookies
     * (e.g. one for '/' and one for '/subdir/'). This can lead to PHP loading
     * the wrong session, causing CSRF failures.
     */
    protected static function cleanupConflictingCookies(): void
    {
        $oldPath = defined('BASE_URL') && BASE_URL !== '/' ? BASE_URL : null;
        if ($oldPath) {
            $isSecure = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'
                || isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https';
            
            setcookie(session_name(), '', [
                'expires' => time() - 3600,
                'path' => $oldPath,
                'secure' => $isSecure,
                'httponly' => true,
                'samesite' => defined('SESSION_SAMESITE') ? SESSION_SAMESITE : 'Lax',
            ]);
        }
    }

    /**
     * Start the session with secure cookie settings.
     *
     * Configures secure cookie parameters BEFORE starting the session.
     * If the session is already active, this is a no-op (params were set elsewhere).
     */
    public static function startSession(): void
    {
        // If session is already active, params were set when it started — nothing to do
        if (session_status() === \PHP_SESSION_ACTIVE) {
            return;
        }

        // Session is not active — configure secure params BEFORE starting
        $sameSite = defined('SESSION_SAMESITE') ? SESSION_SAMESITE : 'Lax';

        // Resolve dual-cookie conflicts before session_start()
        self::cleanupConflictingCookies();

        $isSecure = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'
            || isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https';

        // Session cookie path MUST always be '/' so that panel, API, and frontend
        // all share the same session. Using sub-paths (e.g. '/panel/', '/api/') causes
        // the browser to send different cookies to different endpoints, breaking
        // CSRF validation and authentication across requests.
        //
        // We use ini_set() to force PHP to include Path=/ in the Set-Cookie header.
        // Without this, PHP omits the Path attribute (since / is the default), and
        // browsers/curl fall back to the request URL's directory as the cookie path.
        ini_set('session.cookie_path', '/');

        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => $isSecure,
            'httponly' => true,
            'samesite' => $sameSite,
        ]);

        session_start();

        // Force Path=/ in Set-Cookie header. PHP 8.x omits the Path attribute
        // when it equals '/' (the default), causing browsers to fall back to the
        // request URL's directory. Re-send the cookie with an explicit Path=/ to
        // ensure panel, API, and frontend all share the same session.
        $cookieParams = session_get_cookie_params();
        header(
            'Set-Cookie: ' . session_name() . '=' . session_id() . '; '
            . 'Path=/' .
            ($cookieParams['httponly'] ? '; HttpOnly' : '') .
            ($cookieParams['secure'] ? '; Secure' : '') .
            '; SameSite=' . $cookieParams['samesite'],
            false
        );
    }

    /**
     * Check if user is logged in and session is not expired.
     *
     * Validates session timeouts:
     * - Idle timeout: 30 minutes (1800 seconds) - resets on each request
     * - Absolute timeout: 24 hours (86400 seconds) - forces re-login
     *
     * @return bool True if authenticated and session is valid.
     */
    public static function check(): bool
    {
        // Stateless API-token auth (CI/headless): a valid token in a request
        // header authenticates its bound user without a session.
        $token = self::apiToken();
        if ($token !== null) {
            $user = self::userForToken($token);
            if ($user !== null) {
                self::$user = $user;
                return true;
            }
            // Token valid but bound user no longer exists — fall through.
        }

        self::startSession();

        if (!isset($_SESSION['auth_user'])) {
            self::$user = null;
            return false;
        }

        // Always validate timeout, even if user was cached earlier in this request.
        if (!self::validateSessionTimeout()) {
            self::$user = null;
            return false;
        }

        // Cache the validated user for subsequent calls within this request
        if (self::$user === null) {
            self::$user = $_SESSION['auth_user'];
        }

        // Decision 0069 (D1/D2): the session must carry the user's CURRENT
        // password stamp — a rotation ends every session of that user that
        // predates it, not only the caller's (F11: a stolen session survived
        // the incident response). Null on either side is the bounded legacy
        // seam: login always writes the field, and the absolute 24 h timeout
        // ages such sessions out. One compare, at the one door.
        if (!self::sessionCarriesCurrentPasswordStamp()) {
            self::logout();
            self::$user = null;
            return false;
        }

        // Update last activity timestamp
        $_SESSION['auth_user']['last_activity'] = time();

        return true;
    }

    /**
     * The D1 compare: session stamp against the stored user's current one.
     * A missing config or unknown user answers true — the timeout gates and
     * the endpoint's own lookups stand; this function only kills sessions
     * that provably predate a password rotation.
     */
    protected static function sessionCarriesCurrentPasswordStamp(): bool
    {
        $username = (string) ($_SESSION['auth_user']['username'] ?? '');
        $configFile = self::configFile();
        if ($username === '' || !is_file($configFile)) {
            return true;
        }

        $config = include $configFile;
        $stored = null;
        foreach ((is_array($config) ? ($config['users'] ?? []) : []) as $storedUser) {
            if (is_array($storedUser) && ($storedUser['username'] ?? '') === $username) {
                $stored = $storedUser['password_changed_at'] ?? null;
                break;
            }
        }

        $session = $_SESSION['auth_user']['password_changed_at'] ?? null;
        if ($stored === null || $session === null) {
            return true; // D2: the legacy seam, bounded by the 24 h timeout
        }

        // The session dies when it predates the current stamp — "changed
        // after your session was stamped". Equality survives (the actor's own
        // session carries the new stamp), and a newer session than the config
        // can only mean a harness or a clock, never a rotation.
        return (int) $session >= (int) $stored;
    }
    
    /**
     * Validate session timeout limits.
     *
     * @return bool True if session is within timeout limits.
     */
    protected static function validateSessionTimeout(): bool
    {
        if (!isset($_SESSION['auth_user'])) {
            return false;
        }
        
        $session = $_SESSION['auth_user'];
        $now = time();
        $idleTimeout = defined('SESSION_IDLE_TIMEOUT') ? SESSION_IDLE_TIMEOUT : 1800;     // 30 minutes
        $absoluteTimeout = defined('SESSION_ABSOLUTE_TIMEOUT') ? SESSION_ABSOLUTE_TIMEOUT : 86400; // 24 hours
        
        // Check idle timeout (no activity for 30 minutes)
        if (($now - ($session['last_activity'] ?? $session['logged_in_at'])) > $idleTimeout) {
            self::logout();
            return false;
        }
        
        // Check absolute timeout (24 hours since login)
        if (($now - $session['logged_in_at']) > $absoluteTimeout) {
            self::logout();
            return false;
        }
        
        return true;
    }

    /**
     * Get the authenticated user
     */
    public static function user(): ?array
    {
        if (self::$user !== null) {
            return self::$user;
        }

        // Stateless API-token auth (no session involved)
        $token = self::apiToken();
        if ($token !== null) {
            $user = self::userForToken($token);
            if ($user !== null) {
                self::$user = $user;
                return self::$user;
            }
        }

        self::startSession();

        if (isset($_SESSION['auth_user'])) {
            return $_SESSION['auth_user'];
        }

        return null;
    }

    /**
     * Get the authenticated username
     */
    public static function username(): ?string
    {
        $user = self::user();
        return $user['username'] ?? null;
    }

    /**
     * Resolve the API token from the current request, if any.
     *
     * Sources: X-API-Token header (preferred), Authorization: Bearer <token>.
     * Resolution is cached for the duration of the request. Returns null when
     * no header is present or the token is unknown/expired.
     */
    public static function apiToken(): ?ApiToken
    {
        if (self::$apiTokenCache !== null) {
            return self::$apiTokenCache['token'];
        }

        $header = self::tokenHeaderValue();
        if ($header === null || $header === '') {
            self::$apiTokenCache = ['token' => null];
            return null;
        }

        self::$apiTokenCache = ['token' => ApiTokenManager::validate($header)];
        return self::$apiTokenCache['token'];
    }

    /**
     * True when the current request is authenticated via API token.
     */
    public static function isApiTokenAuth(): bool
    {
        if (self::apiToken() === null) {
            return false;
        }

        // Resolves (and caches) the token user — must work even before any
        // check()/user() call, e.g. from Csrf::validateRequest().
        $user = self::user();
        return $user !== null && ($user['auth'] ?? null) === 'api-token';
    }

    /**
     * Read the token from request headers.
     */
    protected static function tokenHeaderValue(): ?string
    {
        $value = $_SERVER['HTTP_X_API_TOKEN'] ?? null;
        if (is_string($value)) {
            $value = trim($value);
            if ($value !== '') {
                return $value;
            }
        }

        $authorization = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
        if (is_string($authorization) && stripos($authorization, 'Bearer ') === 0) {
            $value = trim(substr($authorization, 7));
            if ($value !== '') {
                return $value;
            }
        }

        return null;
    }

    /**
     * Build the user array for a valid API token.
     *
     * The token is bound to the user's current config entry — if the user
     * was deleted, the token no longer authenticates (null).
     *
     * @return array|null user array with 'auth' => 'api-token'
     */
    protected static function userForToken(ApiToken $token): ?array
    {
        $configFile = self::configFile();
        if (!is_file($configFile)) {
            return null;
        }

        $config = include $configFile;
        if (!is_array($config)) {
            return null;
        }

        foreach ((array) ($config['users'] ?? []) as $storedUser) {
            if (!is_array($storedUser)) {
                continue;
            }
            if (($storedUser['username'] ?? null) !== $token->getUserId()) {
                continue;
            }

            return [
                'username' => $storedUser['username'],
                'role' => self::normalizeRole((string) ($storedUser['role'] ?? 'admin')),
                'logged_in_at' => time(),
                'last_activity' => time(),
                // Token auth is never forced into the password-change flow
                'password_changed_at' => $storedUser['password_changed_at'] ?? time(),
                'auth' => 'api-token',
            ];
        }

        return null;
    }

    /**
     * Logout the current user
     */
    public static function logout(): void
    {
        self::startSession();
        
        // Clear all session data
        $_SESSION = [];
        
        // Destroy the session cookie — use options array form (PHP 7.3+) to support SameSite
        if (isset($_COOKIE[session_name()])) {
            $isSecure = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'
                || isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https';
            setcookie(session_name(), '', [
                'expires' => time() - 3600,
                'path' => '/',
                'secure' => $isSecure,
                'httponly' => true,
                'samesite' => defined('SESSION_SAMESITE') ? SESSION_SAMESITE : 'Lax',
            ]);
        }
        
        // Destroy the session
        session_destroy();
        
        self::$user = null;
    }
}
