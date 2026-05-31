<?php

/**
 * gestalt - Authentication
 * 
 * Session-based authentication system.
 */

class auth
{
    protected static ?array $user = null;
    
    /**
     * Start the session with secure cookie settings
     */
    public static function startSession(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            // Configure SameSite cookie attribute - default to Lax for better compatibility
            $sameSite = defined('SESSION_SAMESITE') ? SESSION_SAMESITE : 'Lax';
            
            // Determine if connection is secure (including behind proxies)
            $isSecure = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'
                || isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https'
                || isset($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) === 'on';
            
            $basePath = defined('BASE_URL') && BASE_URL !== '/' ? BASE_URL : '/';
            
            session_set_cookie_params([
                'lifetime' => 0,
                'path' => $basePath,
                'secure' => $isSecure,
                'httponly' => true,
                'samesite' => $sameSite
            ]);
            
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
                    log::warning('Wrong password for user: ' . $username);
                }
            }
        }
        
        log::warning('Failed login attempt for username: ' . $username);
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
        
        if (self::$user !== null) {
            return true;
        }
        
        if (!isset($_SESSION['auth_user'])) {
            return false;
        }
        
        // Check for session timeouts
        if (!self::validateSessionTimeout()) {
            return false;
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
        
        // Destroy the session cookie
          if (isset($_COOKIE[session_name()])) {
            $basePath = defined('BASE_URL') && BASE_URL !== '/' ? BASE_URL : '/';
            setcookie(session_name(), '', time() - 3600, $basePath);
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
            header('content-Type: application/json');
            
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
        $user = self::user();
        
        if (!$user || ($user['role'] ?? 'admin') !== 'admin') {
            http_response_code(403);
            header('content-Type: application/json');
            
            echo json_encode([
                'success' => false,
                'message' => 'Admin privileges required.'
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
function auth(): auth
{
    return new class {
        public static function check(): bool
        {
            return auth::check();
        }
        
        public static function user(): ?array
        {
            return auth::user();
        }
        
        public static function logout(): void
        {
            auth::logout();
        }
    };
}
