<?php

declare(strict_types=1);

/**
 * protected-media — management endpoint.
 *
 * URL: extensions/protected-media/api.php (a real file — no rewrite involved).
 *
 *   GET  ?action=state           config + audience listing (labels and state, never hashes)
 *   POST action=save-config      {protected_dirs[], auth_mode?, link_ttl?, audience_ttl_max?}
 *   POST action=create-audience  {label, ttl?} — answers the token ONCE
 *   POST action=revoke-audience  {id}
 *
 * Gate status (ship checklist rule 2): authenticated session + admin permission +
 * CSRF on every write + a rate limit. NOT listed in any public_paths —
 * managing media protection is never a public need.
 *
 * Emission is the one path (Decision 0052): jsonApiSuccess()/jsonApiError().
 * State resolves against the installation via lib/bootstrap's
 * protected_media_boot(); the endpoint test harness redirects the runtime
 * dir (the library's test seam) so no write lands in the repository
 * (decisions 0014/0016).
 */

require_once dirname(__DIR__, 2) . '/api/bootstrap.php';
require_once __DIR__ . '/lib/bootstrap.php';

use gestalt\Auth;
use gestalt\Csrf;
use gestalt\RateLimiter;
use ProtectedMedia\TokenService;

// State resolves against the installation through lib/bootstrap's
// protected_media_boot() — in production BASE_PATH and __DIR__ are the same
// root. The endpoint test harness redirects the runtime dir (the library's
// test seam) so no write ever lands in the repository (decisions 0014/0016).

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));

/**
 * save-config: the one validator (TokenService::updateConfig) gates every
 * field — the endpoint only shapes the POST into the patch. protected_dirs
 * arrives as an array (the card's list) or a newline/comma-separated string.
 *
 * @return void
 */
function protected_media_api_save_config(): void
{
    $raw = [];

    if (isset($_POST['protected_dirs'])) {
        $dirs = $_POST['protected_dirs'];
        $raw['protected_dirs'] = is_array($dirs)
            ? $dirs
            : preg_split('/[\r\n,]+/', (string) $dirs, -1, \PREG_SPLIT_NO_EMPTY);
    }

    foreach (['auth_mode', 'link_ttl', 'audience_ttl_max'] as $key) {
        if (isset($_POST[$key]) && $_POST[$key] !== '') {
            $raw[$key] = $_POST[$key];
        }
    }

    $result = TokenService::updateConfig($raw);
    if (empty($result['ok'])) {
        $errors = (array) ($result['errors'] ?? []);
        jsonApiError($errors === [] ? 'Invalid settings.' : implode(' ', $errors), 422, $errors);
    }

    jsonApiSuccess(['config' => TokenService::config()]);
}

if ($method === 'GET') {
    Auth::requirePermission('admin');

    if ((string) ($_GET['action'] ?? 'state') !== 'state') {
        jsonApiError('Unknown action.', 400);
    }

    jsonApiSuccess([
        'config' => TokenService::config(),
        'audiences' => TokenService::listAudiences(),
    ]);
}

if ($method !== 'POST') {
    jsonApiError('Method not allowed.', 405);
}

Auth::requirePermission('admin');
Csrf::require();

if (!RateLimiter::attempt('protected-media:write', 20, 60)) {
    jsonApiError('Rate limited, slow down.', 429);
}

$action = (string) ($_POST['action'] ?? '');

if ($action === 'save-config') {
    protected_media_api_save_config();
}

if ($action === 'create-audience') {
    $ttl = isset($_POST['ttl']) && $_POST['ttl'] !== '' ? (int) $_POST['ttl'] : null;
    $result = TokenService::createAudience((string) ($_POST['label'] ?? ''), $ttl);
    if (empty($result['ok'])) {
        jsonApiError((string) ($result['error'] ?? 'The audience was not created.'), 422);
    }

    // The token is answered ONCE — the store keeps its hash only and never
    // round-trips it (the same custody as the webhook signing secret).
    jsonApiSuccess($result);
}

if ($action === 'revoke-audience') {
    $result = TokenService::revokeAudience((string) ($_POST['id'] ?? ''));
    if (empty($result['ok'])) {
        jsonApiError((string) ($result['error'] ?? 'The audience was not revoked.'), 404);
    }

    jsonApiSuccess();
}

jsonApiError('Unknown action.', 400);