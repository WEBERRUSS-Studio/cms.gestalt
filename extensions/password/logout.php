<?php

declare(strict_types=1);

/**
 * password — gate logout endpoint.
 *
 * URL: extensions/password/logout.php — drops the gate from the current session
 * and sends the visitor to the site root (the challenge page appears
 * there). POST + CSRF only; when the gate is not armed the endpoint
 * answers the same 404 as login.php.
 *
 * The redirect is relative (../../): this endpoint sits two levels below
 * the site root, so ../../ resolves to the root at any deployment depth —
 * domain root, subpath, behind a proxy.
 */

// Bootstrap gestalt core (aliases, session, error handler, helpers).
require_once dirname(__DIR__, 2) . '/api/bootstrap.php';

require_once __DIR__ . '/lib/bootstrap.php';

use PasswordGate\Gate;

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));

if (!Gate::isArmed(Gate::config()) || $method !== 'POST') {
    http_response_code(404);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode(['success' => false, 'message' => 'Not found.']);
    exit;
}

\gestalt\Csrf::require();

Gate::invalidate();
Gate::log('info', 'gate: visitor logged out');

header('Location: ../../', true, 303);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
echo json_encode(['success' => true]);
