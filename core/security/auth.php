<?php

declare(strict_types=1);

namespace gestalt;

// Some PHP builds (e.g. Alpine/libc-musl) omit PHP_SESSION_DESTROYED.
if (!defined('PHP_SESSION_DESTROYED')) {
    define('PHP_SESSION_DESTROYED', 2);
}

// Runtime defaults for the tunable limits used below. Any bootstrap that
// defines these constants first keeps its values (guarded, no override).
if (!defined('SESSION_SAMESITE')) {
    define('SESSION_SAMESITE', 'Lax');
}
if (!defined('SESSION_IDLE_TIMEOUT')) {
    define('SESSION_IDLE_TIMEOUT', 1800); // 30 minutes
}
if (!defined('SESSION_ABSOLUTE_TIMEOUT')) {
    define('SESSION_ABSOLUTE_TIMEOUT', 86400); // 24 hours
}
if (!defined('PASSWORD_MAX_AGE')) {
    define('PASSWORD_MAX_AGE', 90); // 90 days
}
if (!defined('PASSWORD_MIN_LENGTH')) {
    define('PASSWORD_MIN_LENGTH', 8);
}

/**
 * gestalt - Authentication
 *
 * Session-based authentication system.
 */

class Auth
{
    protected static ?array $user = null;

    /**
     * Per-request cache for API token resolution: ['token' => ?ApiToken].
     * null = not resolved yet for this request.
     */
    protected static ?array $apiTokenCache = null;

    /**
     * The one address of the local site configuration.
     *
     * Production resolves it from SITE_CONFIG_FILE, which every entry point
     * defines next to SITE_DIR. The constant exists because the test suite runs
     * against a scratch copy (tests/bootstrap.php): Auth used to read the config
     * at a path fixed to core/security/, so the only way to test it was to
     * overwrite the file that carries the real login credentials — and an
     * interrupted Auth run destroyed a live admin account (Decision 0016).
     *
     * Same resolution as site_config_file() in core/helpers.php, kept here so
     * Auth never depends on the helpers being loaded.
     */
    public static function configFile(): string
    {
        if (defined('SITE_CONFIG_FILE')) {
            return SITE_CONFIG_FILE;
        }
        if (defined('SITE_DIR')) {
            return SITE_DIR . '/config.php';
        }
        return __DIR__ . '/../../site/config.php';
    }
    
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
     * Plaintext behind the login-miss cost pad — see verifyAgainstTimingHash().
     * It is not a credential: no user record holds it, and knowing it unlocks
     * nothing. It is shipped as text rather than as a hash literal because a
     * filled credential must not exist in the codebase (ReleaseArtifactTest::
     * testNoShippedConfigCarriesAFilledSecret refuses exactly that look), and
     * because generating it once keeps its parameters equal to whatever this
     * installation issues, which is what makes the cost match.
     */
    private const TIMING_PAD_PLAINTEXT = 'gestalt-login-cost-pad-not-a-credential';

    /**
     * Authenticate a user
     */
    public static function attempt(string $username, string $password): bool
    {
        self::startSession();
        
        // Get stored credentials
        $configFile = self::configFile();
        
        if (!file_exists($configFile)) {
            return false;
        }
        
        $config = include $configFile;
        $users = $config['users'] ?? [];
        
        $usernameMatched = false;

        foreach ($users as $storedUser) {
            if ($storedUser['username'] === $username) {
                $usernameMatched = true;
                if (password_verify($password, $storedUser['password'])) {
                    // Migrate BCRYPT → ARGON2ID if needed (transparent, after verify)
                    self::migratePasswordToArgon2id($username, $password);

                    // Regenerate session ID to prevent session fixation
                    session_regenerate_id(true);
                    
                    $sessionData = [
                        'username' => $username,
                        'role' => $storedUser['role'] ?? 'admin',
                        'logged_in_at' => time(),
                        'last_activity' => time(),
                        'password_changed_at' => $storedUser['password_changed_at'] ?? null,
                    ];
                    
                    $_SESSION['auth_user'] = $sessionData;
                    
                    // Force password change if user hasn't changed password since creation
                    if (!isset($storedUser['password_changed_at'])) {
                        $_SESSION['force_password_change'] = true;
                        Log::info('Password change forced for user: ' . $username . ' (default password)');
                    }
                    
                    return true;
                } else {
                    Log::warning('Wrong password for user: ' . substr($username, 0, 1) . '***');
                }
            }
        }
        
        if (!$usernameMatched) {
            // Cost parity: a username that is not stored must still pay for one
            // password verification. Measured live at production Argon2 parameters
            // before this existed: unknown username 5.8 ms / 5.1 ms against wrong
            // password 190.3 ms / 179.1 ms — ratio 0.03, so the response time
            // announced whether the username exists. After the pad, warm: 136.2 ms
            // / 138.3 ms against 136.8 ms / 134.3 ms — ratio 0.99. Pinned by
            // AuthTest::testTheLoginMissPathPaysATimingVerification (always runs)
            // and ...CostsTheSameForAnUnknownUser... (self-skips at the suite's
            // cheap parameters, where logging swamps the difference).
            // The RateLimiter throttles how often that can be asked; it does not
            // hide the answer.
            self::verifyAgainstTimingHash($password);
        }

        Log::warning('Failed login attempt for username: ' . substr($username, 0, 1) . '***');
        return false;
    }

    /**
     * Pay one verification on the login-miss path — a no-op for the outcome, the
     * cost is the point. Skipped only where ARGON2ID is unavailable, because then
     * no stored hash could be ARGON2ID either.
     */
    private static function verifyAgainstTimingHash(string $password): void
    {
        if (!defined('PASSWORD_ARGON2ID')) {
            return;
        }

        password_verify($password, self::timingPadHash());
    }

    /**
     * The pad hash, kept in the cache dir so it is made once per installation
     * instead of once per request.
     *
     * That distinction is the whole finding. The first version held the pad in a
     * static and commented "once per process" — but PHP userland statics live per
     * REQUEST, not per process, so every miss paid hash + verify. Measured on a
     * live route at production parameters (4 attempts, api/login.php):
     *
     *   wrong password    151.9 ms, 161.4 ms
     *   unknown username  294.7 ms, 292.0 ms      ratio 1.87
     *
     * i.e. the pad made the enumeration signal *larger* than the bug it was
     * closing — still readable, only mirrored. A cost pad must be cheaper to
     * obtain than the verification it buys.
     *
     * Regenerated when the stored pad does not meet this installation's
     * parameters (Auth::needsRehash), so a foreign or weaker file cannot sit here
     * and make the miss path cheap again. Writing is best effort: if the cache dir
     * is not writable, this request pays the generation too, and the next one
     * after it — a probe is never failed over cache posture.
     */
    private static function timingPadHash(): string
    {
        $file = self::timingPadFile();

        if (is_file($file) && is_readable($file)) {
            $hash = trim((string) @file_get_contents($file));
            if ($hash !== '' && !self::needsRehash($hash)) {
                self::tightenPadMode($file);

                return $hash;
            }
        }

        $hash = self::hash(self::TIMING_PAD_PLAINTEXT);

        $dir = dirname($file);
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        if (@file_put_contents($file, $hash) !== false) {
            @chmod($file, 0600);
        }

        return $hash;
    }

    private static function timingPadFile(): string
    {
        $dir = defined('CACHE_DIR') ? CACHE_DIR : BASE_PATH . '/.cache';

        return $dir . '/login-timing.hash';
    }

    /** Same posture as the preview key: mode set on write, and pulled in on read. */
    private static function tightenPadMode(string $file): void
    {
        clearstatcache(true, $file);
        $mode = @fileperms($file);
        if ($mode !== false && ($mode & 0777) !== 0600) {
            @chmod($file, 0600);
        }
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

        // Update last activity timestamp
        $_SESSION['auth_user']['last_activity'] = time();

        return true;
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

    /**
     * Require authentication, redirect to login if not authenticated
     */
    public static function require(): void
    {
        if (!self::check()) {
            http_response_code(401);
            header('Content-Type: application/json; charset=utf-8');
            
            echo json_encode([
                'success' => false,
                'message' => 'Authentication required.',
                'redirect' => (defined('BASE_URL') ? BASE_URL : '') . '/panel/'
            ]);
            
            exit;
        }
    }

    /**
     * Require admin role
     */
    public static function requireAdmin(): void
    {
        self::requirePermission('admin');
    }

    /**
     * Get the current user's role.
     *
     * @return string The role name, or 'none' if no user is authenticated.
     */
    public static function role(): string
    {
        $user = self::user();
        return self::normalizeRole($user['role'] ?? 'none');
    }

    /**
     * Canonical roles: admin, redakteur, autor, mitarbeiter.
     *
     * Maps legacy role names from older site/config.php files to their
     * closest current equivalent so existing installs keep working.
     */
    public static function normalizeRole(string $role): string
    {
        return match ($role) {
            'editor' => 'autor',
            'user' => 'mitarbeiter',
            default => $role,
        };
    }

    /**
     * All roles a user may be assigned to (canonical names only).
     */
    public static function availableRoles(): array
    {
        return ['admin', 'redakteur', 'autor', 'mitarbeiter'];
    }

    /**
     * Check if current user has a specific role
     */
    public static function hasRole(string $role): bool
    {
        return self::role() === $role;
    }

    /**
     * Check if current user has any of the given roles
     */
    public static function hasAnyRole(array $roles): bool
    {
        return in_array(self::role(), $roles, true);
    }

    /**
     * Get permission definitions for all roles
     */
    public static function getPermissions(string $role): array
    {
        // Role ladder (canonical roles, see normalizeRole()):
        //   admin       — everything incl. structure (blueprints/collections),
        //                 settings, users
        //   redakteur   — full content control (pages, entries, files, trash),
        //                 but NO structure changes
        //   autor       — creates and edits content, cannot delete anything
        //   mitarbeiter — read-only access to the panel
        $permissions = [
            'admin' => [
                'page.view', 'page.edit', 'page.create', 'page.delete', 'page.blueprint',
                'collection.view', 'collection.edit', 'collection.create', 'collection.delete',
                'entry.view', 'entry.edit', 'entry.create', 'entry.delete',
                'file.view', 'file.edit', 'file.create', 'file.delete',
                'site.settings', 'user.manage', 'cache.clear', 'admin'
            ],
            'redakteur' => [
                'page.view', 'page.edit', 'page.create', 'page.delete',
                'collection.view',
                'entry.view', 'entry.edit', 'entry.create', 'entry.delete',
                'file.view', 'file.edit', 'file.create', 'file.delete'
            ],
            'autor' => [
                'page.view', 'page.edit',
                'collection.view',
                'entry.view', 'entry.edit', 'entry.create',
                'file.view', 'file.create'
            ],
            'mitarbeiter' => [
                'page.view',
                'collection.view',
                'entry.view',
                'file.view'
            ]
        ];

        return $permissions[self::normalizeRole($role)] ?? [];
    }

    /**
     * Check if current user has a specific permission
     */
    public static function hasPermission(string $permission): bool
    {
        $role = self::role();

        // API tokens only exercise the permissions they were issued with —
        // even for admin-role users (least privilege). A '*' token keeps
        // the full role permission set.
        $token = self::apiToken();
        if ($token !== null && !$token->hasPermission($permission)) {
            return false;
        }

        $permissions = self::getPermissions($role);
        return in_array($permission, $permissions, true) || $role === 'admin';
    }

    /**
     * Require a specific role, exit with 403 if not met
     */
    public static function requireRole(string $role): void
    {
        self::require();
        if (self::role() !== $role) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'success' => false,
                'message' => 'Insufficient privileges.'
            ]);
            exit;
        }
    }

    /**
     * Require a specific permission, exit with 403 if not met
     */
    public static function requirePermission(string $permission): void
    {
        self::require();
        if (!self::hasPermission($permission)) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'success' => false,
                'message' => 'Insufficient privileges.'
            ]);
            exit;
        }
    }

    /**
     * Hash a password using ARGON2ID (PHP 7.3+).
     *
     * ARGON2ID is memory-hard and resistant to GPU/ASIC attacks.
     * Existing BCRYPT passwords are migrated transparently on login.
     */
    public static function hash(string $password, array $options = []): string
    {
        return password_hash($password, PASSWORD_ARGON2ID, array_merge(self::hashOptions(), $options));
    }

    /**
     * This installation's Argon2id parameters — one source, because the cost of a
     * verification is a security property here (the login-miss pad has to match
     * what a real verify costs, and needsRehash() has to compare against the same
     * numbers hash() wrote).
     */
    public static function hashOptions(): array
    {
        return [
            'memory_cost' => defined('PASSWORD_ARGON2ID_MEMORY_COST') ? constant('PASSWORD_ARGON2ID_MEMORY_COST') : 65536,
            'time_cost' => defined('PASSWORD_ARGON2ID_TIME_COST') ? constant('PASSWORD_ARGON2ID_TIME_COST') : 4,
            'threads' => defined('PASSWORD_ARGON2ID_THREADS') ? constant('PASSWORD_ARGON2ID_THREADS') : 1,
        ];
    }

    /**
     * Check if a password hash needs rehashing to ARGON2ID.
     *
     * Returns true for:
     * - BCRYPT hashes with cost < 12
     * - Any hash that is not ARGON2ID
     */
    public static function needsRehash(string $hash): bool
    {
        // Check if it's a BCRYPT hash with insufficient cost
        $info = password_get_info($hash);
        if ($info['algo'] === PASSWORD_BCRYPT) {
            // BCRYPT cost is in the format: $2y$10$...
            if (preg_match('/\$2y\$(\d+)\$/', $hash, $matches)) {
                return (int)$matches[1] < 12;
            }
            return true; // Can't parse cost — rehash to be safe
        }

        // For ARGON2ID or other algorithms, check if rehash is needed
        $options = self::hashOptions();

        // password_needs_rehash() reports true whenever ANY parameter differs,
        // even when the stored hash is stronger than the configured one. A
        // login migration must never downgrade parameters (it would rehash on
        // every login whenever the configured values are weaker), so a hash
        // whose parameters meet or exceed the configured ones is already fine.
        if (preg_match('/^\$argon2id\$v=\d+\$m=(\d+),t=(\d+),p=(\d+)\$/', $hash, $matches) === 1) {
            if ((int)$matches[1] >= $options['memory_cost']
                && (int)$matches[2] >= $options['time_cost']
                && (int)$matches[3] >= $options['threads']
            ) {
                return false;
            }
        }

        return password_needs_rehash($hash, PASSWORD_ARGON2ID, $options);
    }

    /**
     * Migrate a BCRYPT password hash to ARGON2ID.
     *
     * Used during login to transparently upgrade existing passwords.
     *
     * @param string $username The username whose password to migrate.
     * @param string $password The plain-text password (already verified).
     * @return bool True if migration was performed.
     */
    public static function migratePasswordToArgon2id(string $username, string $password): bool
    {
        $configFile = self::configFile();
        if (!file_exists($configFile)) {
            return false;
        }

        // Read-modify-write under a lock — see withSiteConfigLock(). Without it
        // a concurrent user create/update started from the same config and the
        // later rename silently discarded the other change.
        try {
            $written = withSiteConfigLock(function (array &$config) use ($username, $password) {
                $users = $config['users'] ?? [];
                foreach ($users as $index => $u) {
                    if (($u['username'] ?? '') !== $username) {
                        continue;
                    }

                    // Re-check under the lock: the hash may have been migrated
                    // or replaced by a concurrent request while we waited.
                    if (!self::needsRehash($u['password']) || !password_verify($password, $u['password'])) {
                        return false;
                    }

                    $users[$index]['password'] = self::hash($password);

                    // Preserve password_changed_at if it exists
                    if (isset($users[$index]['password_changed_at'])) {
                        $users[$index]['password_changed_at'] = time();
                    }

                    $config['users'] = $users;

                    return true;
                }

                return false;
            }, $configFile);
        } catch (\Throwable $e) {
            Log::error('Password migration failed', ['username' => $username, 'error' => $e->getMessage()]);
            return false;
        }

        return $written !== false;
    }

    /**
     * The site configuration, read from disk (this layer answers permission
     * questions outside the booted application, so it does not use config()).
     *
     * @return array<string,mixed>
     */
    private static function resourceConfig(): array
    {
        $configFile = self::configFile();
        if (!file_exists($configFile)) {
            return [];
        }

        $config = include $configFile;

        return is_array($config) ? $config : [];
    }

    /**
     * Role of a user as configured — not as the session remembers it.
     */
    private static function roleOfUser(?string $username): ?string
    {
        if ($username === null || $username === '') {
            return null;
        }

        foreach ((self::resourceConfig()['users'] ?? []) as $storedUser) {
            if (is_array($storedUser) && ($storedUser['username'] ?? '') === $username) {
                return (string) ($storedUser['role'] ?? 'user');
            }
        }

        return null;
    }

    /**
     * The resource block in force for a user.
     *
     * Three states, and the difference between the last two is the whole point:
     *  - `['*' => ['*']]`  admin: never restricted by resource.
     *  - an array          the operator restricted this user; only what is
     *                      listed is allowed (an empty array restricts to none).
     *  - null              no block configured for this user — the role
     *                      permission decided the action and there is nothing
     *                      further to check.
     *
     * @return array<string,array<string>>|null
     */
    private static function effectiveResourceBlock(?string $username = null): ?array
    {
        if ($username === null) {
            $user = self::user();
            $username = $user['username'] ?? null;
        }

        if ($username === null) {
            return null;
        }

        if (self::roleOfUser($username) === 'admin') {
            return ['*' => ['*']];
        }

        $block = self::resourceConfig()['resource_permissions']['users'][$username] ?? null;

        if (!is_array($block)) {
            return null;
        }

        // The declared shape promises an array per resource type; storage can
        // disagree (hand-edited config). Records that do not are dropped here
        // so callers can trust it — a dropped type reads as "not configured",
        // which is exactly what the callers' is_array guards used to decide
        // at their own sites (ARCH-13 batch 3).
        return array_filter($block, 'is_array');
    }

    /**
     * Get resource permissions for a user.
     *
     * Allowed resources per type (e.g. collection, page). Admin users get '*' for
     * every resource. A user with no configured block gets [] — that does not
     * mean "denied", it means "not restricted by resource"; see
     * hasResourcePermission().
     *
     * @param string|null $username Username to get permissions for (defaults to current user).
     * @return array<string, array<string>> Resource permissions keyed by resource type.
     */
    public static function getResourcePermissions(?string $username = null): array
    {
        return self::effectiveResourceBlock($username) ?? [];
    }

    /**
     * Check if current user has permission to access a specific resource.
     *
     * @param string $resourceType Resource type (e.g., 'collection', 'page').
     * @param string $resourceName Resource name (e.g., 'news', 'home').
     * @return bool True if user has access.
     */
    public static function hasResourcePermission(string $resourceType, string $resourceName): bool
    {
        $block = self::effectiveResourceBlock();

        // No block for this user: the role permission (requirePermission) already
        // decided this action. Treating "not configured" as "denied" made every
        // non-admin fail every named-resource call — redakteur and autor could not
        // write a single entry although `entry.edit` is theirs and the panel shows
        // them the buttons (audit 2026-11-28, finding 5; measured: the live
        // site/config.php has no resource_permissions block at all).
        if ($block === null) {
            return true;
        }

        // Admin check: wildcard access to all resources.
        if (isset($block['*']) && in_array('*', (array) $block['*'], true)) {
            return true;
        }

        // A configured block restricts: a type it does not name stays closed.
        // (The per-type values are arrays by the shape effectiveResourceBlock
        // enforces — the is_array check this used to carry was dead.)
        if (!isset($block[$resourceType])) {
            return false;
        }

        $allowedResources = $block[$resourceType];

        // Wildcard means all resources of this type.
        return in_array('*', $allowedResources, true)
            || in_array($resourceName, $allowedResources, true);
    }

    /**
     * Require resource permission, exit with 403 if not met.
     *
     * @param string $resourceType Resource type (e.g., 'collection', 'page').
     * @param string $resourceName Resource name (e.g., 'news', 'home').
     */
    public static function requireResourcePermission(string $resourceType, string $resourceName): void
    {
        self::require();
        if (!self::hasResourcePermission($resourceType, $resourceName)) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'success' => false,
                'message' => 'Access denied. You do not have permission to access this resource.',
            ]);
            exit;
        }
    }

    /**
     * Get all resources of a type that the current user can access.
     *
     * @param string $resourceType Resource type (e.g., 'collection', 'page').
     * @param array<string> $allResources All available resources.
     * @return array<string> Filtered list of accessible resources.
     */
    public static function filterAccessibleResources(string $resourceType, array $allResources): array
    {
        $block = self::effectiveResourceBlock();

        // Nothing configured for this user — nothing to filter (same rule as
        // hasResourcePermission(); filtering here would hide every collection
        // from the editors the role ladder is meant to serve).
        if ($block === null) {
            return $allResources;
        }

        // Admin gets all resources.
        if (isset($block['*']) && in_array('*', (array) $block['*'], true)) {
            return $allResources;
        }

        if (isset($block[$resourceType])) {
            $allowedResources = $block[$resourceType];
            // Wildcard means all resources of this type
            if (in_array('*', $allowedResources, true)) {
                return $allResources;
            }
            // Filter to only allowed resources
            return array_values(array_intersect($allResources, $allowedResources));
        }

        // A configured block that does not name this type leaves none of it open.
        return [];
    }

    /**
     * Request gate while a forced password change is pending (server-side).
     *
     * Pure classifier — it only judges the given request facts; the API
     * bootstrap enforces it with 403. State-changing verbs are blocked until
     * the password has actually been changed; the panel must keep rendering
     * (GET) and the escape routes of the flow (change password, logout, CSRF
     * token refresh) must stay reachable. Matching is on the script's
     * basename, so a path like /api/pages/change-password-evil.php cannot
     * slip through the allowlist.
     *
     * @param string $method HTTP request method.
     * @param string $scriptName Request SCRIPT_NAME, e.g. /api/pages/update.php.
     */
    public static function blocksRequestForPendingPasswordChange(string $method, string $scriptName): bool
    {
        if (!in_array(strtoupper($method), ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            return false;
        }
        $allowlist = ['change-password.php', 'logout.php', 'csrf-token.php'];
        return !in_array(basename($scriptName), $allowlist, true);
    }

    /**
     * Check if the current user needs to change their password.
     *
     * Returns true if:
     * - The user has never changed their password after initial login
     * - The user was flagged via forcePasswordChange()
     * - The password was set more than PASSWORD_MAX_AGE days ago
     *
     * @return bool True if password change is required.
     */
    public static function needsPasswordChange(): bool
    {
        $user = self::user();
        if ($user === null) {
            return false;
        }

        // Check if password change is forced via session flag
        if (isset($_SESSION['force_password_change']) && $_SESSION['force_password_change'] === true) {
            return true;
        }

        // Check if password was changed recently
        $passwordChangedAt = $user['password_changed_at'] ?? null;
        if ($passwordChangedAt === null) {
            // User has never explicitly changed their password — check if they're using a default
            $configFile = self::configFile();
            if (file_exists($configFile)) {
                $config = include $configFile;
                $users = $config['users'] ?? [];
                foreach ($users as $storedUser) {
                    if ($storedUser['username'] === $user['username']) {
                        // If password_changed_at is not set in config, treat as default password
                        if (!isset($storedUser['password_changed_at'])) {
                            return true;
                        }
                        $passwordChangedAt = $storedUser['password_changed_at'];
                        break;
                    }
                }
            }
        }

        if ($passwordChangedAt !== null) {
            // PASSWORD_MAX_AGE is defined — and configured — in DAYS, while the
            // age of a password hash is measured in SECONDS. Comparing the two
            // directly expired every password 90 seconds after it was changed
            // and forced a password change forever.
            $maxAgeDays = (int) (defined('PASSWORD_MAX_AGE') ? PASSWORD_MAX_AGE : 90);
            if ((time() - (int) $passwordChangedAt) > $maxAgeDays * 86400) {
                return true;
            }
        }

        return false;
    }

    /**
     * Force the current user to change their password on next request.
     */
    public static function forcePasswordChange(): void
    {
        self::startSession();
        $_SESSION['force_password_change'] = true;
    }

    /**
     * Change the current user's password.
     *
     * Validates:
     * - Current password is correct
     * - New password meets strength requirements
     * - New password is different from current password
     *
     * @param string $currentPassword The current password.
     * @param string $newPassword The new password.
     * @return array{success: bool, message?: string, errors?: array}
     */
    public static function changePassword(string $currentPassword, string $newPassword): array
    {
        $user = self::user();
        if ($user === null) {
            return ['success' => false, 'message' => 'Not authenticated.'];
        }

        // Validate current password
        $configFile = self::configFile();
        if (!file_exists($configFile)) {
            return ['success' => false, 'message' => 'Configuration error.'];
        }

        $config = include $configFile;
        $users = $config['users'] ?? [];
        $storedUser = null;
        foreach ($users as $u) {
            if ($u['username'] === $user['username']) {
                $storedUser = $u;
                break;
            }
        }

        if ($storedUser === null || !password_verify($currentPassword, $storedUser['password'])) {
            return ['success' => false, 'message' => 'Current password is incorrect.', 'errors' => ['currentPassword' => 'Current password is incorrect.']];
        }

        // Validate new password strength
        $validation = self::validatePasswordStrength($newPassword);
        if (!$validation['valid']) {
            return ['success' => false, 'message' => 'Password does not meet requirements.', 'errors' => ['newPassword' => $validation['message']]];
        }

        // Check if new password is different from current
        if (password_verify($newPassword, $storedUser['password'])) {
            return ['success' => false, 'message' => 'New password must be different from current password.', 'errors' => ['newPassword' => 'New password must be different from current password.']];
        }

        // Hash and save new password with ARGON2ID
        $newHash = self::hash($newPassword);
        $newPasswordChangedAt = time();
        $targetUsername = $storedUser['username'];

        // Read-modify-write under a lock — see withSiteConfigLock(). Without it
        // a concurrent user create/update started from the same config and the
        // later rename silently discarded the other change.
        $stale = false;
        $written = withSiteConfigLock(function (array &$config) use ($targetUsername, $newHash, $newPasswordChangedAt, $currentPassword, &$stale) {
            $users = $config['users'] ?? [];
            foreach ($users as $index => $u) {
                if (($u['username'] ?? '') !== $targetUsername) {
                    continue;
                }

                // Re-verify under the lock: if a concurrent request changed the
                // password while we validated, writing would roll it back.
                if (!password_verify($currentPassword, $u['password'])) {
                    $stale = true;

                    return false;
                }

                $users[$index]['password'] = $newHash;
                $users[$index]['password_changed_at'] = $newPasswordChangedAt;
                $config['users'] = $users;

                return true;
            }

            return false;
        }, $configFile);

        if ($stale) {
            return ['success' => false, 'message' => 'Current password is incorrect.', 'errors' => ['currentPassword' => 'Current password is incorrect.']];
        }

        if ($written === false) {
            return ['success' => false, 'message' => 'Failed to save password.'];
        }

        // Regenerate session ID to prevent session fixation after password change
        session_regenerate_id(true);

        // Update session
        $_SESSION['auth_user']['password_changed_at'] = $newPasswordChangedAt;
        unset($_SESSION['force_password_change']);

        Log::info('Password changed for user: ' . $user['username']);

        return ['success' => true, 'message' => 'Password changed successfully.'];
    }

    /**
     * Validate password strength.
     *
     * Requirements (configurable):
     * - Minimum 8 characters
     * - At least one uppercase letter
     * - At least one lowercase letter
     * - At least one digit
     *
     * @param string $password The password to validate.
     * @return array{valid: bool, message?: string}
     */
    public static function validatePasswordStrength(string $password): array
    {
        $minLength = defined('PASSWORD_MIN_LENGTH') ? PASSWORD_MIN_LENGTH : 8;

        if (strlen($password) < $minLength) {
            return ['valid' => false, 'message' => "Password must be at least {$minLength} characters long."];
        }

        if (!preg_match('/[A-Z]/', $password)) {
            return ['valid' => false, 'message' => 'Password must contain at least one uppercase letter.'];
        }

        if (!preg_match('/[a-z]/', $password)) {
            return ['valid' => false, 'message' => 'Password must contain at least one lowercase letter.'];
        }

        if (!preg_match('/[0-9]/', $password)) {
            return ['valid' => false, 'message' => 'Password must contain at least one digit.'];
        }

        return ['valid' => true];
    }

}
