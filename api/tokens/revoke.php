<?php

declare(strict_types=1);

/**
 * gestalt - API Tokens Revoke
 *
 * Revokes (deletes) one API token. Owners revoke their own; an admin may
 * revoke any (SEC-06 — the incident-response door); everyone else answers
 * 404. Every revoke leaves an audit line (actor, owner, token id).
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

// Ownership (SEC-06): the owner always may revoke; an admin may revoke ANY
// token — the incident-response door F10 measured missing (the list showed
// every credential, the act refused all of them). Anyone else answers the
// same 404 as a missing token: no existence leak either way.
$username = (string) Auth::username();
$owners = [];
foreach (ApiTokenManager::listTokens() as $record) {
    $owners[(string) ($record['id'] ?? '')] = (string) ($record['user_id'] ?? '');
}
if (!isset($owners[$tokenId])
    || ($owners[$tokenId] !== $username && !Auth::hasRole('admin'))) {
    jsonApiResponse(['success' => false, 'message' => 'Token not found.'], 404);
}

$revoked = ApiTokenManager::revoke($tokenId);

if (!$revoked) {
    jsonApiResponse(['success' => false, 'message' => 'Token not found.'], 404);
}

// Audit line per revoke (the row's demand): actor, owner, token id — the
// audit posture, actor/outcome and never the secret (the id is not one).
// The foreign revoke — one admin cutting another user's credential — is
// exactly the act that must leave a trace.
error_log(sprintf(
    '[AUDIT] api_token.revoked actor=%s owner=%s token=%s',
    $username,
    $owners[$tokenId] !== '' ? $owners[$tokenId] : '?',
    $tokenId
));

jsonApiResponse([
    'success' => true,
    'message' => 'API token revoked.',
]);
