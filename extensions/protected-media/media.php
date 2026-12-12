<?php

declare(strict_types=1);

/**
 * protected-media — the gated media endpoint (MEDIA-04, Decision 0057).
 *
 * URL: extensions/protected-media/media.php — a real file on disk (the
 * deployment target's rule 1: no rewrite dependency). The only door to the
 * protected tree: it verifies the request through the token service
 * (MEDIA-03), resolves the path inside uploads/protected/, and serves the
 * file with the full header contract — every response, a denial included,
 * carries the no-index set, so a denied URL is unindexable too.
 *
 * Gate status: in the default mode (signed) this endpoint must answer
 * WITHOUT a gate session — the signature is the door. On a gated site it
 * therefore belongs in the password gate's public_paths (Decision 0019
 * rule 2); the README says so, because that listing is deployment state.
 */

if (!defined('BASE_PATH')) {
    define('BASE_PATH', dirname(__DIR__, 2));
}

require_once BASE_PATH . '/core/autoloader.php';
// The wire require set is complete by measurement, not by taste: the audit
// log on every decision (logDecision → gestalt\Log → site_config_file())
// lives in core/helpers.php, and this endpoint answers WITHOUT the api
// bootstrap — a signature is the door, no session (Decision 0057). The live
// battery of 2026-12-12 caught the missing line: every logged decision
// fataled after the headers and the signed body never served.
// BypassBatteryTest replays this require set in a fresh process so the
// shape cannot return silently.
require_once BASE_PATH . '/core/helpers.php';
require_once __DIR__ . '/lib/bootstrap.php';
require_once __DIR__ . '/lib/media-endpoint.php';

use ProtectedMedia\MediaEndpoint;
use ProtectedMedia\TokenService;
use gestalt\Auth;

/**
 * The endpoint flow — status through decide(), wire through headers(),
 * bytes through serve(). No decision lives here.
 *
 * @return void
 */
function protected_media_endpoint_run(): void
{
    $root = BASE_PATH . '/uploads/protected';
    $settingsFile = BASE_PATH . '/extensions/.settings.json';
    $settings = MediaEndpoint::readSettings($settingsFile);

    // Criterion 6 — inert means inert: deactivated ⇒ 404 with the full
    // header set. Storage stays denied (the travelling guard + the shipped
    // configs); files stay unreachable rather than becoming public.
    $record = $settings['protected-media'] ?? null;
    if (!is_array($record) || empty($record['activated'])) {
        http_response_code(404);
        foreach (MediaEndpoint::headers(['status' => 404]) as $name => $value) {
            header($name . ': ' . $value);
        }

        return;
    }

    protected_media_boot();

    // Criterion 5 — the travelling guard arms at first use (and at
    // activation, in index.php): the protected tree carries its own deny
    // layer, the C23 lesson.
    $guard = MediaEndpoint::ensureProtectedGuard($root);
    if (!$guard['ok']) {
        TokenService::log('warning', 'protected-tree guard not written: ' . ($guard['message'] ?? ''));
    }

    // The mode-aware session: session/either doors need the gate's session,
    // signed mode does not start one. The gate coupling is read-only and
    // fails closed — the lib asks, never copies (MEDIA-03).
    $config = TokenService::config();
    $mode = (string) $config['auth_mode'];
    if ($mode === TokenService::MODE_SESSION || $mode === TokenService::MODE_EITHER) {
        Auth::startSession();
        if (!empty($settings['password']['activated'])
            && is_file(__DIR__ . '/../password/lib/bootstrap.php')
        ) {
            require_once __DIR__ . '/../password/lib/bootstrap.php';
        }
    }

    $decision = MediaEndpoint::decide($_GET, $_SERVER, [
        'activated' => true,
        'gateAuthed' => TokenService::gateSessionAuthed(),
        'authMode' => $mode,
        'protectedRoot' => $root,
        'now' => time(),
    ]);

    // The header contract on every response (criterion 3).
    $contentType = null;
    if ($decision['status'] === 200 || $decision['status'] === 206) {
        $contentType = MediaEndpoint::mime((string) $decision['path']);
    }
    http_response_code((int) $decision['status']);
    foreach (MediaEndpoint::headers($decision, $contentType) as $name => $value) {
        header($name . ': ' . $value);
    }

    // The log line carries the path and the decision — never a signature
    // (the tripwire the suite pins; row acceptance 5 of MEDIA-03).
    TokenService::logDecision((string) ($_GET['f'] ?? '-'), (string) $decision['reason']);

    // Bytes only on a success; every refusal answers an empty body.
    if ($decision['status'] === 200) {
        MediaEndpoint::serve((string) $decision['path']);
    } elseif ($decision['status'] === 206) {
        MediaEndpoint::serve((string) $decision['path'], $decision['range']);
    }
}

protected_media_endpoint_run();
