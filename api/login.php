<?php

declare(strict_types=1);

/**
 * gestalt - API Login
 *
 * Authenticates a user and creates a session.
 * Includes CSRF protection, rate limiting, and input validation.
 */

// bootstrap gestalt core
require_once __DIR__ . '/bootstrap.php';

header('content-Type: Application/json');

// Only allow POST requests
$request = Request::create();
if ($request->method() !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'method not allowed.']);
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
try {
    $success = Auth::attempt($username, $password);
    
    if ($success) {
        // Dispatch login event
        Events::dispatch('auth.login', Auth::user());

        echo json_encode([
            'success' => true,
            'message' => 'Login successful.',
            'user' => [
                'username' => Auth::username(),
                'role' => Auth::user()['role'] ?? 'admin'
            ]
        ]);
    } else {
        http_response_code(401);
        echo json_encode([
            'success' => false,
            'message' => 'Invalid credentials.',
            'errors' => [
                '_csrf_token' => 'The username or password were incorrect.'
            ]
        ]);
    }
} catch (\Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => defined('DEBUG') && DEBUG ? $e->getMessage() : 'An internal error occurred.',
        'error' => defined('DEBUG') && DEBUG ? $e->getMessage() : null
    ]);
}
