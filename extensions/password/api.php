<?php

declare(strict_types=1);

/**
 * password — control endpoint.
 *
 * URL: extensions/password/api.php (a real file on disk — the hosting setup
 * maps every URL to a script, so no rewrite rule is involved).
 *
 *   GET  ?action=status     honest armed/disarmed view for the panel
 *   GET  ?action=settings   the settings form (schema + current values)
 *
 *   POST action=save        store settings
 *
 * Reads need file.view / file.edit, writes file.edit — plus the CSRF token
 * and a rate limit. The gate itself is NOT here; it runs from index.php
 * before routing. This script is only the settings valve, which is why the
 * panel (and this endpoint) stay reachable even while the gate is armed.
 */

require_once dirname(__DIR__, 2) . '/api/bootstrap.php';
require_once __DIR__ . '/lib/bootstrap.php';

use gestalt\Auth;
use gestalt\Csrf;
use gestalt\RateLimiter;
use PasswordGate\Gate;

/**
 * Route the request.
 *
 * @return void
 */
function password_gate_api_run(): void
{
    $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));

    if ($method === 'GET') {
        password_gate_api_read((string) ($_GET['action'] ?? 'status'));

        return;
    }

    if ($method !== 'POST' && $method !== 'PATCH') {
        password_gate_api_send(['ok' => false, 'error' => 'method_not_allowed'], 405);

        return;
    }

    password_gate_api_write((string) ($_POST['action'] ?? $_GET['action'] ?? ''));
}

/**
 * Read-only views: nothing here changes a byte.
 *
 * @param string $action One of status|settings.
 * @return void
 */
function password_gate_api_read(string $action): void
{
    Auth::requirePermission($action === 'settings' ? 'file.edit' : 'file.view');

    if ($action === 'settings') {
        password_gate_api_send([
            'ok' => true,
            'schema' => \password_gate_settings_schema(),
            'values' => \password_gate_form_values(Gate::config()),
            'status' => Gate::status(),
        ]);

        return;
    }

    password_gate_api_send(['ok' => true, 'status' => Gate::status()]);
}

/**
 * Actions that write. Permission, CSRF and rate limit before any work.
 *
 * @param string $action save.
 * @return void
 */
function password_gate_api_write(string $action): void
{
    Auth::requirePermission('file.edit');

    Csrf::require();

    if (!RateLimiter::attempt('password:' . $action, 30, 60)) {
        password_gate_api_send(['ok' => false, 'error' => 'rate_limited'], 429);

        return;
    }

    if ($action === 'save') {
        $patch = isset($_POST['settings']) && is_array($_POST['settings']) ? $_POST['settings'] : [];
        $result = Gate::updateConfig($patch);

        // never echo the hash back to the client, same as the settings read
        $config = $result['config'];
        $config['password_hash'] = $config['password_hash'] !== '' ? '***SET***' : '';

        password_gate_api_send([
            'ok' => (bool) $result['ok'],
            'config' => $config,
            'changed' => $result['changed'],
            'errors' => $result['errors'],
        ]);

        return;
    }

    password_gate_api_send(['ok' => false, 'error' => 'unknown_action'], 400);
}

/**
 * Emit JSON with the headers this endpoint owes the caller.
 *
 * @param array<string, mixed> $payload Response body.
 * @param int                  $status  HTTP status code.
 * @return void
 */
function password_gate_api_send(array $payload, int $status = 200): void
{
    if (!headers_sent()) {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
    }

    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
}

password_gate_api_run();
