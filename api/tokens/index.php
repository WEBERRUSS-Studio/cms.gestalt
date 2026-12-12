<?php

declare(strict_types=1);

/**
 * gestalt - API Tokens Index
 *
 * Lists the API tokens — never includes hashes.
 *
 * Admin-only: token management requires the user.manage permission. The
 * list answers the management surface (MCP-06): every credential the
 * administers, each with its bound user — the panel's token table shows
 * the bound user at a glance, so the list is not narrowed to the
 * requester's own tokens.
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

jsonApiResponse([
    'success' => true,
    'tokens' => ApiTokenManager::listTokens(),
]);
