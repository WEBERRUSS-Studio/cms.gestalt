<?php

declare(strict_types=1);

/**
 * gestalt - API Tokens Index
 *
 * Lists the authenticated user's API tokens (never includes hashes).
 * Admin-only: token management requires the user.manage permission.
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

$username = (string) Auth::username();

jsonApiResponse([
    'success' => true,
    'tokens' => ApiTokenManager::getUserTokens($username),
]);
