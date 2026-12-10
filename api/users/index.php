<?php

declare(strict_types=1);
use gestalt\Auth;

/**
 * gestalt - API Users List
 *
 * Returns all users (without password hashes).
 */

require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

Auth::requirePermission('user.manage');

$config = (include site_config_file());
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
