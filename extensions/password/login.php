<?php

declare(strict_types=1);

/**
 * password — gate login endpoint.
 *
 * URL: extensions/password/login.php (a real file on disk — the hosting setup
 * maps every URL to a .php file, so no rewrite rule is involved).
 *
 * Visitors without a panel account POST here from the 401 challenge page,
 * so there is deliberately no Auth::require(). The gates are instead:
 *  - POST only (GET answers the same 404 as a missing file — the endpoint
 *    stays unremarkable)
 *  - CSRF token (session pool, same as the panel forms)
 *  - tight per-IP rate limit (10 attempts per minute)
 *  - Argon2id verify; the failure response is uniform (303 to the site
 *    root with an error flag) so a wrong password is indistinct from "no
 *    password set" or "gate off".
 *
 * All redirects are relative: this endpoint sits two levels below the site
 * root (extensions/password/), so ../../ resolves to the root at any
 * deployment depth — domain root, subpath, behind a proxy. No base path is
 * derived on the server, nothing can point at the wrong host or root.
 */

// Bootstrap gestalt core (aliases, session, error handler, helpers).
require_once dirname(__DIR__, 2) . '/api/bootstrap.php';

require_once __DIR__ . '/lib/bootstrap.php';

use PasswordGate\Gate;

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));

$config = Gate::config();

if (!Gate::isArmed($config) || $method !== 'POST') {
    http_response_code(404);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode(['success' => false, 'message' => 'Not found.']);
    exit;
}

\gestalt\Csrf::require();

// C37: the address the request is attributed to, not the raw peer — behind a
// proxy this gate's 10-per-minute budget was shared by every visitor on the
// site, and the log line named the proxy instead of whoever knocked.
$ip = \gestalt\RateLimiter::clientIp();
if (!\gestalt\RateLimiter::attempt('password:login:' . $ip, 10, 60)) {
    http_response_code(429);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode(['success' => false, 'message' => 'Too many attempts — slow down.']);
    exit;
}

$password = (string) ($_POST['password'] ?? '');
$hash = (string) ($config['password_hash'] ?? '');

if ($password !== '' && $hash !== '' && password_verify($password, $hash)) {
    Gate::markAuthenticated($config);
    Gate::log('info', 'gate: visitor unlocked');

    // Uniform success redirect (indistinguishable from the failure case
    // without a valid session): site root, relative to this endpoint.
    header('Location: ../../', true, 303);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode(['success' => true]);
    exit;
}

// Uniform failure: back to the site root with the error flag. Relative,
// as above: two levels up from extensions/password/ is the site root.
$back = '../../?' . Gate::ERROR_FLAG . '=1';

Gate::log('warning', 'gate: failed unlock attempt', ['ip' => $ip]);

http_response_code(303);
header('Location: ' . $back, true, 303);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
echo json_encode(['success' => false, 'message' => 'Wrong password.']);
