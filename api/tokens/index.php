<?php

declare(strict_types=1);

/**
 * gestalt - API Tokens Index
 *
 * Lists the API tokens — never includes hashes.
 *
 * Gated on user.manage; the SCOPE follows the role (SEC-06): an admin sees
 * every credential they manage, each with its bound user — the management
 * surface and the incident-response door (MCP-06). A user.manage holder who
 * is not admin sees only their own: the shipped ladder grants user.manage
 * to admin alone (auth-permissions.php), so the narrowing is defense in
 * depth for any ladder that changes — listing someone's tokens without
 * being able to act on them, or acting on a list one was not given, is
 * the inconsistency F10 measured.
 *
 * Token-authenticated requests (X-API-Token header) skip CSRF — see
 * Csrf::validateRequest().
 */

use gestalt\ApiTokenManager;
use gestalt\Auth;
use gestalt\Request;

require_once __DIR__ . '/../bootstrap.php';


Auth::requirePermission('user.manage');

$request = Request::create();
if ($request->method() !== 'GET') {
    jsonApiResponse(['success' => false, 'message' => 'Method not allowed.'], 405);
}

$tokens = Auth::hasRole('admin')
    ? ApiTokenManager::listTokens()
    : ApiTokenManager::listTokens((string) Auth::username());

jsonApiResponse([
    'success' => true,
    'tokens' => $tokens,
]);
