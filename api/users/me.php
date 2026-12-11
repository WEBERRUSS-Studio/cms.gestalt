<?php

declare(strict_types=1);
use gestalt\Auth;

/**
 * gestalt - API Users Me
 *
 * Returns current user info (without password hash).
 */

require_once __DIR__ . '/../bootstrap.php';


Auth::require();

try {
    $user = Auth::user();

    jsonApiSuccess([
        'username' => $user['username'] ?? '',
        'role'     => $user['role'] ?? 'user',
    ]);
} catch (\Exception $e) {
    jsonApiResponse([
        'success' => false,
        'message' => defined('DEBUG') && DEBUG ? $e->getMessage() : 'An internal error occurred.',
        'error'   => defined('DEBUG') && DEBUG ? $e->getMessage() : null,
    ], 500);
}
