<?php

declare(strict_types=1);

/**
 * gestalt - API Users Me
 *
 * Returns current user info (without password hash).
 */

require_once __DIR__ . '/../bootstrap.php';

header('content-Type: application/json');

auth::require();

try {
    $user = auth::user();

    echo json_encode([
        'success' => true,
        'data'    => [
            'username' => $user['username'] ?? '',
            'role'     => $user['role'] ?? 'user',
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
