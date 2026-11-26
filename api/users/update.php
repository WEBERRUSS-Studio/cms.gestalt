<?php

declare(strict_types=1);
use gestalt\Auth;
use gestalt\Csrf;
use gestalt\RateLimiter;
use gestalt\Request;
use gestalt\Sanitizer;

/**
 * gestalt - API Users Update
 *
 * Updates an existing user.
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

// Rate limit: 10 attempts per 15 minutes (strict — user modification is sensitive)
if (!RateLimiter::attempt('user-update', 10, 900)) {
    http_response_code(429);
    echo json_encode(['success' => false, 'message' => 'Too many requests.']);
    exit;
}

$username = Sanitizer::string($request->post('username', ''), 64);
$password = $request->post('password', '');
$role     = Auth::normalizeRole($request->post('role', ''));

// A password change must meet the same strength requirements the change-password
// form enforces (Auth::validatePasswordStrength). An empty password means
// "no change" and stays legal; a non-empty one must pass like a fresh set.
if ($password !== '') {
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
}
if (!in_array($role, Auth::availableRoles(), true)) {
    $role = null; // keep the user's current role
}
$email    = Sanitizer::string($request->post('email', ''), 255);
$enabled  = $request->post('enabled', null) !== null ? (bool) $request->post('enabled') : null;

if ($username === '') {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Username is required.',
        'errors'  => ['username' => 'Username is required.'],
    ]);
    exit;
}

try {
    // Read-modify-write under a lock — see withSiteConfigLock(). Without it a
    // concurrent create or delete was silently overwritten.
    $notFound = false;
    $saved = withSiteConfigLock(function (array &$config) use ($username, $role, $email, $enabled, $password, &$notFound) {
        $users = $config['users'] ?? [];
        $found = false;
        foreach ($users as &$user) {
            if (($user['username'] ?? '') === $username) {
                $found = true;

                if ($role !== null) {
                    $user['role'] = $role;
                }
                if ($email !== '') {
                    $user['email'] = $email;
                }
                if ($enabled !== null) {
                    $user['enabled'] = $enabled;
                }
                if ($password !== '') {
                    $user['password'] = Auth::hash($password);
                }
                break;
            }
        }
        unset($user);

        if (!$found) {
            $notFound = true;

            return false;   // nothing to write
        }

        $config['users'] = $users;

        return true;
    });

    if ($notFound) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'User not found.']);
        exit;
    }

    if ($saved === false) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Failed to save configuration.']);
        exit;
    }

    echo json_encode([
        'success' => true,
        'message' => 'User updated successfully.',
    ]);
} catch (\Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => defined('DEBUG') && DEBUG ? $e->getMessage() : 'An internal error occurred.',
        'error'   => defined('DEBUG') && DEBUG ? $e->getMessage() : null,
    ]);
}
