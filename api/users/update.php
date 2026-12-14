<?php

declare(strict_types=1);
use gestalt\ApiTokenManager;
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


Auth::requirePermission('user.manage');

$request = Request::create();
if ($request->method() !== 'POST') {
    jsonApiResponse(['success' => false, 'message' => 'method not allowed.'], 405);
}

Csrf::require();

// Rate limit: 10 attempts per 15 minutes (strict — user modification is sensitive)
if (!RateLimiter::attempt('user-update', 10, 900)) {
    jsonApiResponse(['success' => false, 'message' => 'Too many requests.'], 429);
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
        jsonApiError('Password does not meet requirements.', 400, ['password' => $passwordCheck['message']]);
    }
}
if (!in_array($role, Auth::availableRoles(), true)) {
    $role = null; // keep the user's current role
}
$email    = Sanitizer::string($request->post('email', ''), 255);
$enabled  = $request->post('enabled', null) !== null ? (bool) $request->post('enabled') : null;

if ($username === '') {
    jsonApiError('Username is required.', 400, ['username' => 'Username is required.']);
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
                    // Decision 0069 D4 (measured missing): a reset that never
                    // stamps leaves the session compare blind — the stamp is
                    // what makes the reset visible to the door.
                    $user['password_changed_at'] = time();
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
        jsonApiResponse(['success' => false, 'message' => 'User not found.'], 404);
    }

    if ($saved === false) {
        jsonApiResponse(['success' => false, 'message' => 'Failed to save configuration.'], 500);
    }

    // Decision 0069 D3/D4: an admin-set password is a reset — the target's
    // tokens die by removal (named here), their sessions at the next request.
    $tokensRevoked = $password !== '' ? ApiTokenManager::dropForUser($username) : [];

    jsonApiResponse([
        'success' => true,
        'message' => 'User updated successfully.',
        'tokens_revoked' => $tokensRevoked,
    ]);
} catch (\Exception $e) {
    jsonApiResponse([
        'success' => false,
        'message' => defined('DEBUG') && DEBUG ? $e->getMessage() : 'An internal error occurred.',
        'error'   => defined('DEBUG') && DEBUG ? $e->getMessage() : null,
    ], 500);
}
