<?php

declare(strict_types=1);

/**
 * webhooks — panel UI (the extensions card settings page).
 *
 * Two modes as every shipped extension page (password is the exemplar):
 *  - standalone: full HTML page for direct URL access;
 *  - fragment (?fragment=1): markup + <script> only, embedded into the
 *    extension card; the panel re-injects the scripts with its own nonce.
 *
 * Everything writes through api.php — the permission, CSRF and rate gates
 * live in exactly one place. Gate status: this page and the endpoint are
 * auth-gated and never public.
 */

require_once dirname(__DIR__, 2) . '/api/bootstrap.php';
require_once __DIR__ . '/lib/bootstrap.php';

use gestalt\Auth;
use gestalt\Csrf;
use gestalt\Headers;
use gestalt\Html;
use Webhooks\Store;

Auth::requirePermission('file.edit');

header('Content-Type: text/html; charset=utf-8', true);

$fragment = isset($_GET['fragment']);
$nonce = (string) Headers::getNonce();
$csrf = (string) Csrf::token();
$csrfJs = '../../panel/js/csrf.js?v=' . (filemtime(dirname(__DIR__, 2) . '/panel/js/csrf.js') ?: 0);
$e = static fn(string $s): string => Html::e($s);

$webhooks = Store::all();
$events = Store::events();

$eventOptions = '';
foreach ($events as $event) {
    $eventOptions .= '<option value="' . $e($event) . '">' . $e($event) . '</option>';
}

$rows = '';
foreach ($webhooks as $hook) {
    $last = (int) ($hook['last_triggered_at'] ?? 0);
    $rows .= '<tr data-wh="' . $e((string) $hook['id']) . '">'
        . '<td><code>' . $e((string) $hook['event']) . '</code></td>'
        . '<td>' . $e((string) $hook['url']) . '</td>'
        . '<td>' . ($last > 0 ? $e(date('Y-m-d H:i', $last)) : '—') . '</td>'
        . '<td><button type="button" class="btn btn-sm btn-danger" data-wh-delete>' . $e('Delete') . '</button></td>'
        . '</tr>';
}
$table = $webhooks === []
    ? '<p class="pf-help">No subscriptions yet — add one below. A webhook POSTs signed JSON to your URL when the event fires.</p>'
    : '<table class="pf-table"><thead><tr><th>Event</th><th>URL</th><th>Last fired</th><th></th></tr></thead><tbody>' . $rows . '</tbody></table>';

?>
<?php if (!$fragment): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="csrf-token" content="<?= $e($csrf) ?>">
    <script nonce="<?= $e($nonce) ?>" src="<?= $e($csrfJs) ?>"></script>
    <title>Webhooks — gestalt</title>
    <?php $panelCss = require dirname(__DIR__, 2) . '/panel/css-links.php'; ?>
    <?php foreach ($panelCss as $sheet): ?>
    <link rel="stylesheet" href="../../panel/css/<?= $e($sheet) ?>?v=<?= (int) filemtime(dirname(__DIR__, 2) . '/panel/css/' . $sheet) ?>">
    <?php endforeach; ?>
</head>
<body class="pf-standalone">
<h1 class="pf-title">Webhooks</h1>
<?php endif; ?>
<p class="pf-sub">Outbound webhooks: subscribe a URL to a content event. Each delivery is a JSON POST signed with HMAC-SHA256 — the receiving service verifies <code>X-Webhook-Signature</code> against the body.</p>
<div id="webhooks-banner" class="alert" style="display:none"></div>
<?= $table ?>
<section class="pf-section">
    <h3>Add subscription</h3>
    <p class="pf-help">Private, loopback and link-local targets are refused unless <code>allow_private_hosts</code> is set in the package config (development only). The generated secret is shown once below the form after creating — store it now, it never round-trips afterwards.</p>
    <form id="webhooks-form">
        <div class="pf-grid">
            <label class="pf-field">Event
                <select name="event"><?= $eventOptions ?></select>
            </label>
            <label class="pf-field">URL
                <input type="url" name="url" required maxlength="500" placeholder="https://example.com/gestalt-hook">
            </label>
        </div>
        <div class="pf-actions">
            <button type="submit" class="btn btn-sm btn-primary">Create webhook</button>
        </div>
    </form>
    <div id="webhooks-secret" hidden></div>
</section>
<script nonce="<?= $e($nonce) ?>">window.__EMBED_BASE__ = (window.BASE_URL || "") + "/extensions/webhooks/";</script>
<script nonce="<?= $e($nonce) ?>">
(function () {
    const base = window.__EMBED_BASE__ || '';
    const api = base + 'api.php';
    const banner = document.getElementById('webhooks-banner');

    function show(kind, text) {
        banner.className = 'alert alert-' + (kind === 'ok' ? 'success' : 'error');
        banner.style.display = 'block';
        banner.textContent = text;
    }

    async function post(fields) {
        const formData = new FormData();
        Object.entries(fields).forEach(function (entry) { formData.append(entry[0], entry[1]); });
        const res = await window.panelCsrf.post(api, formData);
        const body = await res.json().catch(function () { return {}; });
        return { ok: res.ok && body.success !== false, body: body };
    }

    document.getElementById('webhooks-form').addEventListener('submit', async function (e) {
        e.preventDefault();
        const fields = { action: 'create', url: e.target.url.value, event: e.target.event.value };
        const result = await post(fields);
        if (result.ok) {
            show('ok', 'Webhook created — reload the page to see it.');
            const secretBox = document.getElementById('webhooks-secret');
            if (result.body.webhook && result.body.webhook.secret) {
                secretBox.hidden = false;
                secretBox.innerHTML = '<p class="pf-help">Signing secret for <code>' + result.body.webhook.id + '</code> (shown once):</p><code>' + result.body.webhook.secret + '</code>';
            }
        } else {
            show('error', result.body.message || ('Request failed (' + res_status(result) + ').'));
        }
    });

    function res_status(result) { return result.body.status || 'error'; }

    document.addEventListener('click', async function (e) {
        const button = e.target.closest ? e.target.closest('[data-wh-delete]') : null;
        if (!button) return;
        const row = button.closest('tr');
        const result = await post({ action: 'delete', id: row.dataset.wh });
        if (result.ok) {
            row.remove();
            show('ok', 'Webhook removed.');
        } else {
            show('error', result.body.message || 'Could not remove the webhook.');
        }
    });
})();
</script>
<?php if (!$fragment): ?>
</body>
</html>
<?php endif; ?>
