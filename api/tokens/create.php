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
 *   permissions      array   REQUIRED — permission names, or ['*'] as an
 *                            explicit grant; missing and explicitly empty
 *                            both refuse (API-04, Decision 0092 §4)
 *   expires_in_days  int?    0/omitted = never expires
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

// Rate limit: 10 creations per 60 seconds
if (!RateLimiter::attempt('token-create', 10, 60)) {
    jsonApiResponse(['success' => false, 'message' => 'Too many requests.'], 429);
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
    jsonApiResponse(['success' => false, 'message' => 'Token name is required (1-128 characters).'], 400);
}

// MCP-06: the panel's modal has always sent a user — the endpoint reads it
// now. The chosen user must exist (a token for a nonexistent account is dead
// weight, and the admin typos before the store); no user_id keeps the
// endpoint's own history: the token binds to the requester. The endpoint is
// gated by user.manage — binding to another user is the admin's deliberate
// act, and the role intersection (MCP-02) decides what the credential can
// ever do.
$userId = trim((string) $request->post('user_id', ''));
if ($userId === '') {
    $userId = (string) Auth::username();
} else {
    $config = (include site_config_file());
    $usernames = array_column($config['users'] ?? [], 'username');
    if (!in_array($userId, $usernames, true)) {
        jsonApiResponse(['success' => false, 'message' => 'Unknown user: ' . $userId . '.'], 400);
    }
}

// The permission list is REQUIRED (API-04, Decision 0092 §4): missing and
// explicitly empty both refuse — ['*'] is an explicit grant, never a silent
// default. The least-privilege posture (token ∩ role) is the project's own,
// and 0.1.0 is not published, so the silent god-token default carries no
// compatibility debt. The refusal names the choice — it teaches the grant.
// The list arrives as an array (JSON body) or as a JSON string (the panel's
// FormData transport, panel/js/api.js E32): ApiTokenManager::parsePermissions()
// reads both shapes, and every empty shape reads as [].
$permissions = ApiTokenManager::parsePermissions($request->post('permissions', null));
if ($permissions === []) {
    jsonApiError(
        'Token permissions are required: name the permissions, or pass ["*"] explicitly.',
        400
    );
}

$expiresInDays = $request->post('expires_in_days', null);
if ($expiresInDays === '' || $expiresInDays === null) {
    $expiresInDays = null;
} else {
    $expiresInDays = (int) $expiresInDays;
}

// MCP-06: the panel's date input sends an exact instant (expires_at); the
// legacy API shape (expires_in_days) stays. The instant wins when both
// arrive — it is the deliberate choice.
$expiresAtRaw = $request->post('expires_at', null);
$expiresAt = ($expiresAtRaw === '' || $expiresAtRaw === null) ? null : (int) $expiresAtRaw;

try {
    $result = ApiTokenManager::create($name, $permissions, $expiresInDays, $userId, $expiresAt);
} catch (\InvalidArgumentException $e) {
    jsonApiResponse(['success' => false, 'message' => $e->getMessage()], 400);
}

jsonApiResponse([
    'success' => true,
    'message' => 'API token created. Store the plaintext token now — it will not be shown again.',
    'token' => $result['token']->toArray(),
    'plaintext' => $result['plaintext'],
], 201);
