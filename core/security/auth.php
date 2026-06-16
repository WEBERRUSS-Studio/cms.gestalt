<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - Authentication
 *
 * Session-based authentication system.
 */

class Auth
{
    protected static ?array $user = null;
    
    /**
     * Start the session with secure cookie settings.
     *
     * Always configures secure cookie parameters, even if the session
     * was already started elsewhere. This ensures the Secure, HttpOnly
     * and SameSite flags are applied consistently.
     */
    public static function startSession(): void
    {
        // Configure SameSite cookie attribute - default to Lax for better compatibility
        $sameSite = defined('SESSION_SAMESITE') ? SESSION_SAMESITE : 'Lax';

        // Determine if connection is secure (including behind proxies)
        $isSecure = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'
            || isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https';

        $basePath = defined('BASE_URL') && BASE_URL !== '/' ? BASE_URL : '/';

        // Always set secure cookie params — even if session was started elsewhere.
        // PHP 7.3+: session_set_cookie_params() updates params for the current request.
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => $basePath,
            'secure' => $isSecure,
            'httponly' => true,
            'samesite' => $sameSite,
        ]);

        // Only start the session if it hasn't been started yet
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
    }

    /**
     * Authenticate a user
     */
    public static function attempt(string $username, string $password): bool
    {
        self::startSession();
        
        // Get stored credentials
        $configFile = __DIR__ . '/../../site/config.php';
        
        if (!file_exists($configFile)) {
            return false;
        }
        
        $config = include $configFile;
        $users = $config['users'] ?? [];
        
        foreach ($users as $storedUser) {
            if ($storedUser['username'] === $username) {
                if (password_verify($password, $storedUser['password'])) {
                    // Regenerate session ID to prevent session fixation
                    session_regenerate_id(true);
                    
                    $_SESSION['auth_user'] = [
                        'username' => $username,
                        'role' => $storedUser['role'] ?? 'admin',
                        'logged_in_at' => time(),
                        'last_activity' => time()
                    ];
                    
                    return true;
                } else {
                    Log::warning('Wrong password for user: ' . substr($username, 0, 1) . '***');
                }
            }
        }
        
        Log::warning('Failed login attempt for username: ' . substr($username, 0, 1) . '***');
        return false;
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
        self::startSession();
        
        if (self::$user !== null) {
            return self::$user;
        }
        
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
            header('Content-Type: application/json');
            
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
        return $user['role'] ?? 'none';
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
        $permissions = [
            'admin' => [
                'page.view', 'page.edit', 'page.create', 'page.delete',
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
            'editor' => [
                'page.view', 'page.edit',
                'collection.view',
                'entry.view', 'entry.edit', 'entry.create'
            ],
            'user' => [
                'page.view',
                'collection.view',
                'entry.view'
            ]
        ];

        return $permissions[$role] ?? [];
    }

    /**
     * Check if current user has a specific permission
     */
    public static function hasPermission(string $permission): bool
    {
        $role = self::role();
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
            header('Content-Type: application/json');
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
            header('Content-Type: application/json');
            echo json_encode([
                'success' => false,
                'message' => 'Insufficient privileges.'
            ]);
            exit;
        }
    }

    /**
     * Hash a password
     */
    public static function hash(string $password): string
    {
        return password_hash($password, PASSWORD_BCRYPT);
    }

    /**
     * Check if password needs rehashing
     */
    public static function needsRehash(string $hash): bool
    {
        return password_needs_rehash($hash, PASSWORD_BCRYPT);
    }
}

// Global helper function
function auth(): Auth
{
    return new class {
        public static function check(): bool
        {
            return Auth::check();
        }
        
        public static function user(): ?array
        {
            return Auth::user();
        }
        
        public static function logout(): void
        {
            Auth::logout();
        }
    };
}
