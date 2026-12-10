<?php

declare(strict_types=1);
use gestalt\Auth;
use gestalt\Csrf;
use gestalt\JsonResponse;
use gestalt\Request;

/**
 * gestalt - API Users Change Password
 *
 * Allows authenticated users to change their password.
 */

// Bootstrap gestalt core
require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

// Require authentication
Auth::require();

$request = Request::create();
if ($request->method() !== 'POST') {
    JsonResponse::methodNotAllowed();
    exit;
}

// Validate CSRF token
Csrf::require();

// Get input data
$currentPassword = $request->post('currentPassword', '');
$newPassword = $request->post('newPassword', '');
$confirmPassword = $request->post('confirmPassword', '');

// Validate required fields
if ($currentPassword === '' || $newPassword === '') {
    JsonResponse::error('Current password and new password are required.', [
        'currentPassword' => 'Current password is required.',
        'newPassword' => 'New password is required.',
    ], 400);
    exit;
}

// Validate that new passwords match
if ($newPassword !== $confirmPassword) {
    JsonResponse::error('New passwords do not match.', [
        'confirmPassword' => 'New passwords do not match.',
    ], 400);
    exit;
}

// Change password
$result = Auth::changePassword($currentPassword, $newPassword);

if ($result['success']) {
    echo json_encode([
        'success' => true,
        'message' => $result['message'],
    ]);
} else {
    http_response_code(400);
    echo json_encode($result);
}
