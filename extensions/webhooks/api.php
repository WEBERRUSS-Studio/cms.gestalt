<?php

declare(strict_types=1);

/**
 * webhooks — management endpoint.
 *
 * URL: extensions/webhooks/api.php (a real file — no rewrite involved).
 *
 *   GET  ?action=list     the subscriptions, secrets stripped
 *   POST action=create    {url, event, timeout?, max_retries?}
 *                         — answers the generated secret ONCE
 *   POST action=delete    {id}
 *
 * Gate status (ship checklist rule 2): authenticated session + `admin`
 * permission + CSRF on every write + a rate limit. NOT listed in any
 * public_paths — the Password Gate refuses it during a lockdown, which is
 * correct: managing outbound integrations is never a public need.
 * Destination wiring is operator work (SEC-11): the
 * gate was `file.edit` — wider than the admin plumbing the row names.
 */

require_once dirname(__DIR__, 2) . '/api/bootstrap.php';
require_once __DIR__ . '/lib/bootstrap.php';

use gestalt\Auth;
use gestalt\Csrf;
use gestalt\RateLimiter;
use Webhooks\Store;

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));

/**
 * @param array<string,mixed> $payload
 */
function webhooks_api_send(array $payload, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload);
    exit;
}

if ($method === 'GET') {
    Auth::requirePermission('admin');

    if ((string) ($_GET['action'] ?? 'list') !== 'list') {
        webhooks_api_send(['success' => false, 'message' => 'Unknown action.'], 400);
    }

    webhooks_api_send(['success' => true, 'webhooks' => Store::all()]);
}

if ($method !== 'POST') {
    webhooks_api_send(['success' => false, 'message' => 'Method not allowed.'], 405);
}

Auth::requirePermission('admin');
Csrf::require();

if (!RateLimiter::attempt('webhooks:write', 20, 60)) {
    // PRD-06 (issue #578): the limiter refusal leaves through the house
    // door — the ONE envelope, not the helper's bare success/message.
    jsonApiError('Rate limited, slow down.', 429);
}

$action = (string) ($_POST['action'] ?? '');

if ($action === 'create') {
    $result = Store::create(
        (string) ($_POST['url'] ?? ''),
        (string) ($_POST['event'] ?? ''),
        [
            'timeout' => $_POST['timeout'] ?? null,
            'max_retries' => $_POST['max_retries'] ?? null,
        ]
    );

    webhooks_api_send($result, $result['success'] ? 200 : 400);
}

if ($action === 'delete') {
    $removed = Store::remove((string) ($_POST['id'] ?? ''));
    webhooks_api_send(['success' => $removed], $removed ? 200 : 404);
}

webhooks_api_send(['success' => false, 'message' => 'Unknown action.'], 400);
