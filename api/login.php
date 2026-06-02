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
