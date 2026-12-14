<?php

declare(strict_types=1);
use gestalt\Auth;
use gestalt\Csrf;
use gestalt\Request;

/**
 * gestalt - API Users Change Password
 *
 * Allows authenticated users to change their password.
 */

// Bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';


// Require authentication
Auth::require();

$request = Request::create();
if ($request->method() !== 'POST') {
    jsonApiResponse(['success' => false, 'message' => 'Method not allowed.'], 405);
}

// Validate CSRF token
Csrf::require();

// Get input data
$currentPassword = $request->post('currentPassword', '');
$newPassword = $request->post('newPassword', '');
$confirmPassword = $request->post('confirmPassword', '');

// Validate required fields
if ($currentPassword === '' || $newPassword === '') {
    jsonApiError('Current password and new password are required.', 400, [
        'currentPassword' => 'Current password is required.',
        'newPassword' => 'New password is required.',
    ]);
}

// Validate that new passwords match
if ($newPassword !== $confirmPassword) {
    jsonApiError('New passwords do not match.', 400, [
        'confirmPassword' => 'New passwords do not match.',
    ]);
}

// Change password
$result = Auth::changePassword($currentPassword, $newPassword);

if ($result['success']) {
    jsonApiResponse([
        'success' => true,
        'message' => $result['message'],
        // Decision 0069: the rotation names the tokens it dropped (D3).
        'tokens_revoked' => $result['tokens_revoked'] ?? [],
    ]);
} else {
    jsonApiResponse($result, 400);
}
