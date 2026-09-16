<?php

declare(strict_types=1);

use gestalt\Auth;
use gestalt\Csrf;
use gestalt\RateLimiter;
use gestalt\Request;
use gestalt\Sanitizer;

/**
 * gestalt - API Users Delete
 *
 * Deletes a user.
 */

require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

Auth::requirePermission('user.manage');

$request = Request::create();
if ($request->method() !== 'POST' && $request->method() !== 'DELETE') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'method not allowed.']);
    exit;
}

Csrf::require();

// Rate limit: 10 attempts per 15 minutes (strict — user deletion is sensitive)
if (!RateLimiter::attempt('user-delete', 10, 900)) {
    http_response_code(429);
    echo json_encode(['success' => false, 'message' => 'Too many requests.']);
    exit;
}

// The panel's api.delete() helper prefixes every field with "_", so only
// reading `username` made every delete-from-UI attempt fail with
// "Username is required.". Accept both spellings, like entries/delete.php.
$username = Sanitizer::string($request->post('_username', $request->post('username', '')) ?? '', 64);

if ($username === '') {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Username is required.',
        'errors'  => ['username' => 'Username is required.'],
    ]);
    exit;
}

// Prevent deleting yourself
$currentUsername = Auth::username();
if ($username === $currentUsername) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'You cannot delete your own account.']);
    exit;
}

try {
    // Read-modify-write under a lock — see withSiteConfigLock(): a concurrent
    // create or update used to be overwritten here without any error surfacing.
    $saved = withSiteConfigLock(function (array &$config) use ($username) {
        $users  = $config['users'] ?? [];

        $found = false;
        $newUsers = [];
        foreach ($users as $user) {
            if (($user['username'] ?? '') === $username) {
                $found = true;
                continue;
            }
            $newUsers[] = $user;
        }

        if (!$found) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'User not found.']);
            exit;
        }

        // Prevent removing the last admin
        $adminCount = 0;
        foreach ($newUsers as $u) {
            if (($u['role'] ?? 'user') === 'admin') {
                $adminCount++;
            }
        }
        if ($adminCount === 0) {
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'message' => 'Cannot delete the last admin user.',
            ]);
            exit;
        }

        $config['users'] = $newUsers;

        return true;
    });

    if ($saved === false) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Failed to save configuration.']);
        exit;
    }

    echo json_encode([
        'success' => true,
        'message' => 'User deleted successfully.',
    ]);
} catch (\Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => defined('DEBUG') && DEBUG ? $e->getMessage() : 'An internal error occurred.',
        'error'   => defined('DEBUG') && DEBUG ? $e->getMessage() : null,
    ]);
}
