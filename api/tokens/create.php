<?php

declare(strict_types=1);

/**
 * gestalt - API Tokens Create
 *
 * Creates a new API token for the authenticated user.
 * The plaintext token is returned exactly once — store it safely.
 *
 * Body (form or JSON):
 *   name             string  1-128 chars (display name)
 *   permissions      array   permission names, or ['*'] for all
 *   expires_in_days  int?    0/omitted = never expires
 */

use gestalt\ApiTokenManager;
use gestalt\Auth;
use gestalt\Csrf;
use gestalt\JsonResponse;
use gestalt\RateLimiter;
use gestalt\Request;

require_once __DIR__ . '/../bootstrap.php';

header('Content-Type: application/json');

Auth::requirePermission('user.manage');

$request = Request::create();
if ($request->method() !== 'POST') {
    JsonResponse::methodNotAllowed();
    exit;
}

Csrf::require();

// Rate limit: 10 creations per 60 seconds
if (!RateLimiter::attempt('token-create', 10, 60)) {
    http_response_code(429);
    echo json_encode(['success' => false, 'message' => 'Too many requests.']);
    exit;
}

$name = $request->post('name', '');
if (!is_string($name)) {
    $name = '';
}
// QUALITY-35: this line used to be `trim(Sanitizer::string($name, 128))`, which
// truncated **before** the manager saw the value — so a 129-character name was
// silently shortened and created (measured over HTTP: 201, not the 400 the rule
// quotes), and `strip_tags()` shortened names containing markup for the same
// reason. A surprising success is worse than a refusal: the operator sees a token
// named something they did not type. The manager owns the rule now — length and
// characters — and answers 400 with its own message, which names the limit.
$name = trim($name);

if ($name === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Token name is required (1-128 characters).']);
    exit;
}

// The permission list arrives as an array (JSON body) or as a JSON string
// (the panel's FormData transport, panel/js/api.js E32). Parsing it here is
// what makes the token modal work at all - see ApiTokenManager::parsePermissions().
$permissions = ApiTokenManager::parsePermissions($request->post('permissions', ['*']));
if ($permissions === []) {
    $permissions = ['*'];
}

$expiresInDays = $request->post('expires_in_days', null);
if ($expiresInDays === '' || $expiresInDays === null) {
    $expiresInDays = null;
} else {
    $expiresInDays = (int) $expiresInDays;
}

try {
    $result = ApiTokenManager::create($name, $permissions, $expiresInDays, (string) Auth::username());
} catch (\InvalidArgumentException $e) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    exit;
}

http_response_code(201);
echo json_encode([
    'success' => true,
    'message' => 'API token created. Store the plaintext token now — it will not be shown again.',
    'token' => $result['token']->toArray(),
    'plaintext' => $result['plaintext'],
]);
