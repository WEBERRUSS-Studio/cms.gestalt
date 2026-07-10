<?php

declare(strict_types=1);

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
    $config = (include SITE_DIR . '/config.php');
    $users  = $config['users'] ?? [];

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
            if ($password !== '' && strlen($password) >= 4) {
                $user['password'] = Auth::hash($password);
            }
            break;
        }
    }
    unset($user);

    if (!$found) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'User not found.']);
        exit;
    }

    $config['users'] = $users;

    $phpContent = "<?php\n\nreturn " . var_export($config, true) . ";\n";

    if (atomicFilePutContents(SITE_DIR . '/config.php', $phpContent) === false) {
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
