<?php

declare(strict_types=1);

/**
 * gestalt - API Tokens Rotate
 *
 * Replaces the secret of one of the authenticated user's API tokens.
 * The token ID, name, and permissions are preserved. The new plaintext
 * token is returned exactly once — the old token stops working
 * immediately.
 *
 * Body (form or JSON):
 *   token_id         string  the token ID (tok_...)
 *   permissions      array?  optional new permission list
 *   expires_in_days  int?    optional new expiry (0 = keep)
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

if (!RateLimiter::attempt('token-rotate', 10, 60)) {
    http_response_code(429);
    echo json_encode(['success' => false, 'message' => 'Too many requests.']);
    exit;
}

$tokenId = $request->post('token_id', '');
if (!is_string($tokenId) || trim($tokenId) === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'token_id is required.']);
    exit;
}
$tokenId = trim($tokenId);

// Ownership check: only the token owner may rotate it
$username = (string) Auth::username();
$ownIds = array_column(ApiTokenManager::getUserTokens($username), 'id');
if (!in_array($tokenId, $ownIds, true)) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'Token not found.']);
    exit;
}

$permissions = $request->post('permissions', []);
if (is_string($permissions)) {
    $permissions = array_filter(array_map('trim', explode(',', $permissions)));
}
if (!is_array($permissions)) {
    $permissions = [];
}

$expiresInDays = $request->post('expires_in_days', null);
if ($expiresInDays === '' || $expiresInDays === null) {
    $expiresInDays = null;
} else {
    $expiresInDays = (int) $expiresInDays;
}

try {
    $result = ApiTokenManager::rotate($tokenId, $permissions, $expiresInDays);
} catch (\InvalidArgumentException $e) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    exit;
}

if ($result === null) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'Token not found.']);
    exit;
}

echo json_encode([
    'success' => true,
    'message' => 'API token rotated. The old token no longer works. Store the new plaintext token now — it will not be shown again.',
    'token' => $result['token']->toArray(),
    'plaintext' => $result['plaintext'],
]);
