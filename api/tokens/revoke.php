<?php

declare(strict_types=1);

/**
 * gestalt - API Tokens Revoke
 *
 * Revokes (deletes) one of the authenticated user's API tokens.
 *
 * Body (form or JSON):
 *   token_id  string  the token ID (tok_...)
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

if (!RateLimiter::attempt('token-revoke', 30, 60)) {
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

// Ownership check: only the token owner may revoke it
$username = (string) Auth::username();
$ownIds = array_column(ApiTokenManager::getUserTokens($username), 'id');
if (!in_array($tokenId, $ownIds, true)) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'Token not found.']);
    exit;
}

$revoked = ApiTokenManager::revoke($tokenId);

if (!$revoked) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'Token not found.']);
    exit;
}

echo json_encode([
    'success' => true,
    'message' => 'API token revoked.',
]);
