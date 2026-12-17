<?php

declare(strict_types=1);
use gestalt\Auth;
use gestalt\Csrf;
use gestalt\Events;
use gestalt\HookNames;
use gestalt\RateLimiter;
use gestalt\Request;
use gestalt\Sanitizer;
use gestalt\Updater;
use gestalt\Validator;

/**
 * gestalt - API Login
 *
 * Authenticates a user and creates a session.
 * Includes CSRF protection, rate limiting, and input validation.
 */

// Bootstrap gestalt core
require_once __DIR__ . '/bootstrap.php';


// Only allow POST requests
$request = Request::create();
if ($request->method() !== 'POST') {
    jsonApiResponse(['success' => false, 'message' => 'Method not allowed.'], 405);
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
    jsonApiResponse($validator->toJsonResponse(), 400);
}

// Rate limiting - prevent brute force attacks. The key is the address the
// request is attributed to (C37): REMOTE_ADDR, or the client behind a declared
// proxy — keying by REMOTE_ADDR alone puts every visitor behind one proxy into
// one bucket, so the first five failed attempts anywhere lock out everyone.
$rateKey = 'login:' . RateLimiter::clientIp();
if (!RateLimiter::attempt($rateKey, 5, 300)) {
    // PRD-06 (issue #578): the ONE envelope — errors rides, retryAfter
    // stays the login gate's NAMED optional member (the OpenAPI schema
    // names it next to rate_limit and redirect).
    jsonApiResponse([
        'success' => false,
        'message' => 'Too many login attempts. Please try again later.',
        'errors' => [],
        'retryAfter' => RateLimiter::resetTime($rateKey)
    ], 429);
}

// Attempt authentication
$isAuthenticated = Auth::attempt($username, $password);

if ($isAuthenticated) {
    // Dispatch login event
    Events::dispatch(HookNames::AUTH_LOGIN, Auth::user());

    // Check for updates (cached with long TTL to avoid blocking login)
    $updateAvailable = false;
    $latestVersion = null;
    $checkInterval = 21600; // Default: 6 hours

    // Load config for update notification settings
    if (is_file(site_config_file())) {
        $siteConfig = include site_config_file();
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
            $updateAvailable = $updateStatus['update_available'];
            $latestVersion = $updateStatus['latest_version'] ?? null;
        } catch (\Throwable $e) {
            // Silently fail — update check should not block login
        }
    }

    jsonApiResponse([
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
    jsonApiError('Invalid credentials.', 401, [
        'username' => 'The username or password were incorrect.'
    ]);
}
