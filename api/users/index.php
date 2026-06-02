<?php

declare(strict_types=1);

/**
 * gestalt - API Users List
 *
 * Returns all users (without password hashes).
 */

require_once __DIR__ . '/../bootstrap.php';

header('content-Type: Application/json');

Auth::requirePermission('user.manage');

try {
    $config = (include SITE_DIR . '/config.php');
    $users = $config['users'] ?? [];

    $safeUsers = [];
    foreach ($users as $user) {
        $safeUsers[] = [
            'username' => $user['username'] ?? '',
            'email'    => $user['email'] ?? '',
            'role'     => $user['role'] ?? 'user',
            'enabled'  => $user['enabled'] ?? true,
        ];
    }

    echo json_encode([
        'success' => true,
        'data'    => [
            'users' => $safeUsers,
            'count' => count($safeUsers),
        ]
    ]);
} catch (\Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => defined('DEBUG') && DEBUG ? $e->getMessage() : 'An internal error occurred.',
        'error'   => defined('DEBUG') && DEBUG ? $e->getMessage() : null,
    ]);
}
