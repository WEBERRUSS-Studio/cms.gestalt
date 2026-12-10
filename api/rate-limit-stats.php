<?php

declare(strict_types=1);
use gestalt\Auth;
use gestalt\RateLimiter;

/**
 * gestalt - Rate Limiter Stats Endpoint
 *
 * Returns rate limiter statistics for the admin dashboard.
 */

require_once __DIR__ . '/../api/bootstrap.php';

Auth::requireRole('admin');

$stats = RateLimiter::getStats();

header('Content-Type: application/json');
echo json_encode([
    'success' => true,
    'stats' => $stats,
]);
