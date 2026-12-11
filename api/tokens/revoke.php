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
use gestalt\RateLimiter;
use gestalt\Request;

require_once __DIR__ . '/../bootstrap.php';


Auth::requirePermission('user.manage');

$request = Request::create();
if ($request->method() !== 'POST') {
    jsonApiResponse(['success' => false, 'message' => 'Method not allowed.'], 405);
}

Csrf::require();

if (!RateLimiter::attempt('token-revoke', 30, 60)) {
    jsonApiResponse(['success' => false, 'message' => 'Too many requests.'], 429);
}

$tokenId = $request->post('token_id', '');
if (!is_string($tokenId) || trim($tokenId) === '') {
    jsonApiResponse(['success' => false, 'message' => 'token_id is required.'], 400);
}
$tokenId = trim($tokenId);

// Ownership check: only the token owner may revoke it
$username = (string) Auth::username();
$ownIds = array_column(ApiTokenManager::getUserTokens($username), 'id');
if (!in_array($tokenId, $ownIds, true)) {
    jsonApiResponse(['success' => false, 'message' => 'Token not found.'], 404);
}

$revoked = ApiTokenManager::revoke($tokenId);

if (!$revoked) {
    jsonApiResponse(['success' => false, 'message' => 'Token not found.'], 404);
}

jsonApiResponse([
    'success' => true,
    'message' => 'API token revoked.',
]);
