<?php

declare(strict_types=1);

/**
 * gestalt - API Login
 *
 * Authenticates a user and creates a session.
 * Includes CSRF protection, rate limiting, and input validation.
 */

// Bootstrap gestalt core
require_once __DIR__ . '/bootstrap.php';

header('Content-Type: application/json');

// Only allow POST requests
$request = Request::create();
if ($request->method() !== 'POST') {
    JsonResponse::methodNotAllowed();
    exit;
}

// Validate CSRF token
Csrf::require();

// Get input - sanitized
$username = Sanitizer::string($request->post('username', ''), 128);
$password = $request->post('password', '');

// Validate input using validator class
$validator = new Validator([
    'username' => $username,
    'password' => $password,
], [
    'username' => ['required', 'minLength:3', 'maxLength:128'],
    'password' => ['required', 'minLength:6', 'maxLength:256'],
]);

if ($validator->fails()) {
    http_response_code(400);
    echo json_encode($validator->toJsonResponse());
    exit;
}

// Rate limiting - prevent brute force attacks
$rateKey = 'login:' . ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
if (!RateLimiter::attempt($rateKey, 5, 300)) {
    http_response_code(429);
    echo json_encode([
        'success' => false,
        'message' => 'Too many login attempts. Please try again later.',
        'retryAfter' => RateLimiter::resetTime($rateKey)
    ]);
    exit;
}

// Attempt authentication
$isAuthenticated = Auth::attempt($username, $password);

if ($isAuthenticated) {
    // Destroy old session cookie with subdirectory path to prevent dual-cookie conflict.
    // The panel served via index.php previously set the session cookie with
    // path=/gestalt-dev (or similar subdirectory). The API sets path=/.
    // If both cookies coexist, PHP picks the wrong one → 401 on API calls.
    // Fix: explicitly expire the old cookie with the subdirectory path.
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

    // Dispatch login event
    Events::dispatch('auth.login', Auth::user());

    // Check for updates (cached with long TTL to avoid blocking login)
    $updateAvailable = false;
    $latestVersion = null;
    $checkInterval = 21600; // Default: 6 hours

    // Load config for update notification settings
    if (defined('SITE_DIR') && file_exists(SITE_DIR . '/config.php')) {
        $siteConfig = include SITE_DIR . '/config.php';
        if (is_array($siteConfig)) {
            if (!($siteConfig['update_notifications'] ?? true)) {
                $checkInterval = 0;
            } else {
                $checkInterval = (int) ($siteConfig['update_check_interval'] ?? 21600);
            }
        }
    }

    if ($checkInterval > 0) {
        try {
            $updater = Updater::instance();
            $updateStatus = $updater->checkForUpdatesCached($checkInterval);
            $updateAvailable = $updateStatus['update_available'] ?? false;
            $latestVersion = $updateStatus['latest_version'] ?? null;
        } catch (\Throwable $e) {
            // Silently fail — update check should not block login
        }
    }

    echo json_encode([
        'success' => true,
        'message' => 'Login successful.',
        'user' => [
            'username' => Auth::username(),
            'role' => Auth::user()['role'] ?? 'admin'
        ],
        'update_available' => $updateAvailable,
        'latest_version' => $latestVersion,
    ]);
} else {
    http_response_code(401);
    echo json_encode([
        'success' => false,
        'message' => 'Invalid credentials.',
       'errors' => [
            'username' => 'The username or password were incorrect.'
        ]
    ]);
}
