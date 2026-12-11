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


Auth::requirePermission('user.manage');

$request = Request::create();
if ($request->method() !== 'POST' && $request->method() !== 'DELETE') {
    jsonApiResponse(['success' => false, 'message' => 'method not allowed.'], 405);
}

Csrf::require();

// Rate limit: 10 attempts per 15 minutes (strict — user deletion is sensitive)
if (!RateLimiter::attempt('user-delete', 10, 900)) {
    jsonApiResponse(['success' => false, 'message' => 'Too many requests.'], 429);
}

// The panel's api.delete() helper prefixes every field with "_", so only
// reading `username` made every delete-from-UI attempt fail with
// "Username is required.". Accept both spellings, like entries/delete.php.
$username = Sanitizer::string($request->post('_username', $request->post('username', '')) ?? '', 64);

if ($username === '') {
    jsonApiError('Username is required.', 400, ['username' => 'Username is required.']);
}

// Prevent deleting yourself
$currentUsername = Auth::username();
if ($username === $currentUsername) {
    jsonApiResponse(['success' => false, 'message' => 'You cannot delete your own account.'], 400);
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
            jsonApiResponse(['success' => false, 'message' => 'User not found.'], 404);
        }

        // Prevent removing the last admin
        $adminCount = 0;
        foreach ($newUsers as $u) {
            if (($u['role'] ?? 'user') === 'admin') {
                $adminCount++;
            }
        }
        if ($adminCount === 0) {
            jsonApiResponse([
                'success' => false,
                'message' => 'Cannot delete the last admin user.',
            ], 400);
        }

        $config['users'] = $newUsers;

        return true;
    });

    if ($saved === false) {
        jsonApiResponse(['success' => false, 'message' => 'Failed to save configuration.'], 500);
    }

    jsonApiResponse([
        'success' => true,
        'message' => 'User deleted successfully.',
    ]);
} catch (\Exception $e) {
    jsonApiResponse([
        'success' => false,
        'message' => defined('DEBUG') && DEBUG ? $e->getMessage() : 'An internal error occurred.',
        'error'   => defined('DEBUG') && DEBUG ? $e->getMessage() : null,
    ], 500);
}
