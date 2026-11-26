<?php

declare(strict_types=1);
use gestalt\Auth;
use gestalt\Csrf;
use gestalt\RateLimiter;
use gestalt\Request;
use gestalt\Sanitizer;

/**
 * gestalt - API Users Create
 *
 * Creates a new user.
 */

require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

Auth::requirePermission('user.manage');

$request = Request::create();
if ($request->method() !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'method not allowed.']);
    exit;
}

Csrf::require();

// Rate limit: 10 attempts per 15 minutes (strict — user creation is sensitive)
if (!RateLimiter::attempt('user-create', 10, 900)) {
    http_response_code(429);
    echo json_encode(['success' => false, 'message' => 'Too many requests.']);
    exit;
}

$username = Sanitizer::string($request->post('username', ''), 64);
$password = $request->post('password', '');
$role     = Auth::normalizeRole($request->post('role', 'mitarbeiter'));
if (!in_array($role, Auth::availableRoles(), true)) {
    $role = 'mitarbeiter';
}
$email    = Sanitizer::string($request->post('email', ''), 255);

if ($username === '') {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Username is required.',
        'errors'  => ['username' => 'Username is required.'],
    ]);
    exit;
}

// The same strength requirements the change-password form enforces
// (Auth::validatePasswordStrength): min length, one uppercase, one lowercase,
// one digit. The user-create modal is an admin door — a weak password here
// is a weak first credential, not a convenience.
if ($password === '') {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Password is required.',
        'errors'  => ['password' => 'Password is required.'],
    ]);
    exit;
}

$passwordCheck = Auth::validatePasswordStrength($password);
if (!$passwordCheck['valid']) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Password does not meet requirements.',
        'errors'  => ['password' => $passwordCheck['message']],
    ]);
    exit;
}

try {
    // The whole read-modify-write runs under a lock: config.php is rewritten by
    // rename, so without one two concurrent requests both start from the same
    // list and the later write silently drops the other account — the endpoint
    // then answers "created successfully" for a user that is not there.
    $conflict = false;
    $created = withSiteConfigLock(function (array &$config) use ($username, $password, $email, $role, &$conflict) {
        $users = $config['users'] ?? [];

        foreach ($users as $existing) {
            if (($existing['username'] ?? '') === $username) {
                $conflict = true;

                return false;   // nothing to write
            }
        }

        $users[] = [
            'username' => $username,
            'password' => Auth::hash($password),
            'email'    => $email,
            'role'     => $role,
            'enabled'  => true,
        ];
        $config['users'] = $users;

        return true;
    });

    if ($conflict) {
        http_response_code(409);
        echo json_encode([
            'success' => false,
            'message' => 'A user with this username already exists.',
            'errors'  => ['username' => 'Username already taken.'],
        ]);
        exit;
    }

    if ($created === false) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Failed to save configuration.']);
        exit;
    }

    echo json_encode([
        'success' => true,
        'message' => 'User created successfully.',
        'data'    => [
            'username' => $username,
            'email'    => $email,
            'role'     => $role,
            'enabled'  => true,
        ],
    ]);
} catch (\Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => defined('DEBUG') && DEBUG ? $e->getMessage() : 'An internal error occurred.',
        'error'   => defined('DEBUG') && DEBUG ? $e->getMessage() : null,
    ]);
}
