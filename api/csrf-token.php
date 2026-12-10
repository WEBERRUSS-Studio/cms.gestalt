<?php

declare(strict_types=1);
use gestalt\Csrf;

/**
 * gestalt - CSRF Token Endpoint
 *
 * Returns a fresh CSRF token for the current session.
 * Used by the frontend to refresh tokens when a 419 response is received.
 */

require_once __DIR__ . '/../api/bootstrap.php';

header('Content-Type: application/json');

$token = Csrf::token();

echo json_encode([
    'success' => true,
    'token' => $token,
]);
