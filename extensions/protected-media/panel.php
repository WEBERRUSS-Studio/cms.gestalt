<?php

declare(strict_types=1);

/**
 * protected-media — panel UI (the extensions card settings page).
 *
 * Two modes as every shipped extension page (password is the exemplar):
 *  - standalone: full HTML page for direct URL access;
 *  - fragment (?fragment=1): markup + <script> only, embedded into the
 *    extension card; the panel re-injects the scripts with its own nonce.
 *
 * Everything writes through api.php — the permission, CSRF and rate gates
 * live in exactly one place. Gate status: this page and the endpoint are
 * auth-gated (admin) and never public.
 */

require_once dirname(__DIR__, 2) . '/api/bootstrap.php';
require_once __DIR__ . '/lib/bootstrap.php';

use gestalt\Auth;
use gestalt\Csrf;
use gestalt\Headers;
use gestalt\Html;
use ProtectedMedia\TokenService;

Auth::requirePermission('admin');

header('Content-Type: text/html; charset=utf-8', true);

$fragment = isset($_GET['fragment']);
$nonce = (string) Headers::getNonce();
$csrf = (string) Csrf::token();
$csrfJs = '../../panel/js/csrf.js?v=' . (filemtime(dirname(__DIR__, 2) . '/panel/js/csrf.js') ?: 0);
$e = static fn(string $s): string => Html::e($s);

$config = TokenService::config();
$audiences = TokenService::listAudiences();

$mode = (string) ($config['auth_mode'] ?? 'signed');
$modeOptions = '';
foreach (['signed' => 'Signed URLs (the signature is the door)', 'session' => 'Gate session', 'either' => 'Either'] as $value => $label) {
    $selected = $value === $mode ? ' selected' : '';
    $modeOptions .= '<option value="' . $e($value) . '"' . $selected . '>' . $e($label) . '</option>';
}

$dirRows = '';
foreach ((array) ($config['protected_dirs'] ?? []) as $dir) {
    $dirRows .= '<div class="pf-dir-row" data-dir="' . $e((string) $dir) . '">'
        . '<code>' . $e((string) $dir) . '</code> '
        . '<button type="button" class="btn btn-sm btn-danger" data-pm-dir-remove aria-label="Remove">&times;</button>'
        . '</div>';
}
$dirs = $dirRows === ''
    ? '<p class="pf-help" id="pm-dirs-empty">No protected directories yet — add one below. Entries are relative to uploads/ and must live under the protected root (protected/…), e.g. <code>protected/studio</code>.</p>'
    : $dirRows;

$now = time();
$audRows = '';
foreach ($audiences as $aud) {
    $expires = (int) ($aud['expires'] ?? 0);
    $state = !empty($aud['revoked']) ? 'revoked' : ($expires < $now ? 'expired' : 'active');
    $audRows .= '<tr data-aud="' . $e((string) ($aud['id'] ?? '')) . '">'
        . '<td>' . $e((string) ($aud['label'] ?? '')) . '</td>'
        . '<td>' . $e(date('Y-m-d H:i', (int) ($aud['created'] ?? 0))) . '</td>'
        . '<td>' . $e(date('Y-m-d H:i', $expires)) . '</td>'
        . '<td>' . $e($state) . '</td>'
        . '<td>' . ($state === 'revoked' ? '—' : '<button type="button" class="btn btn-sm btn-danger" data-pm-aud-revoke>Revoke</button>') . '</td>'
        . '</tr>';
}
$audTable = $audiences === []
    ? '<p class="pf-help">No audience links yet — create one below. An audience token grants signed-style access without per-file URLs; revoking it kills every link it minted.</p>'
    : '<table class="pf-table"><thead><tr><th>Label</th><th>Created</th><th>Expires</th><th>State</th><th></th></tr></thead><tbody>' . $audRows . '</tbody></table>';

?>
<?php if (!$fragment): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="csrf-token" content="<?= $e($csrf) ?>">
    <script nonce="<?= $e($nonce) ?>" src="<?= $e($csrfJs) ?>"></script>
    <title>Protected Media — gestalt</title>
    <?php $panelCss = require dirname(__DIR__, 2) . '/panel/css-links.php'; ?>
    <?php foreach ($panelCss as $sheet): ?>
    <link rel="stylesheet" href="../../panel/css/<?= $e($sheet) ?>?v=<?= (int) filemtime(dirname(__DIR__, 2) . '/panel/css/' . $sheet) ?>">
    <?php endforeach; ?>
</head>
<body class="pf-standalone">
<h1 class="pf-title">Protected Media</h1>
<?php endif; ?>
<p class="pf-sub">Access rules and audience links for the protected media tree. The endpoint (<code>extensions/protected-media/media.php</code>) is the only door: files inside <code>uploads/protected/</code> are refused by direct URL on every shipped server config.</p>
<div id="pm-banner" class="alert" style="display:none"></div>

<section class="pf-section">
    <h3>Access rules</h3>
    <form id="pm-config-form">
        <div class="pf-grid">
            <label class="pf-field">Auth mode
                <select name="auth_mode"><?= $modeOptions ?></select>
            </label>
            <label class="pf-field">Link TTL (seconds)
                <input type="number" name="link_ttl" min="60" max="604800" value="<?= (int) ($config['link_ttl'] ?? 3600) ?>">
            </label>
            <label class="pf-field">Audience TTL max (seconds)
                <input type="number" name="audience_ttl_max" min="60" max="31536000" value="<?= (int) ($config['audience_ttl_max'] ?? 604800) ?>">
            </label>
        </div>
        <h4>Protected directories</h4>
        <div id="pm-dirs"><?= $dirs ?></div>
        <div class="pf-grid">
            <label class="pf-field">Add directory
                <input type="text" id="pm-dir-input" placeholder="protected/studio" maxlength="200">
            </label>
        </div>
        <div class="pf-actions">
            <button type="button" class="btn btn-sm" id="pm-dir-add">Add</button>
            <button type="submit" class="btn btn-sm btn-primary">Save settings</button>
        </div>
    </form>
    <p class="pf-help">Changing the mode to <code>session</code> or <code>either</code> makes the endpoint consult the gate session; on a gated site the endpoint must then stay in the gate's public paths only while the mode serves signed URLs.</p>
</section>

<section class="pf-section">
    <h3>Audience links</h3>
    <?= $audTable ?>
    <form id="pm-audience-form">
        <div class="pf-grid">
            <label class="pf-field">Label
                <input type="text" name="label" required maxlength="200" placeholder="Press kit — March">
            </label>
            <label class="pf-field">TTL (seconds, optional)
                <input type="number" name="ttl" min="60" max="31536000" placeholder="max">
            </label>
        </div>
        <div class="pf-actions">
            <button type="submit" class="btn btn-sm btn-primary">Create audience</button>
        </div>
    </form>
    <div id="pm-audience-token" hidden></div>
</section>

<script nonce="<?= $e($nonce) ?>">window.__EMBED_BASE__ = (window.BASE_URL || "") + "/extensions/protected-media/";</script>
<script nonce="<?= $e($nonce) ?>">
(function () {
    const base = window.__EMBED_BASE__ || '';
    const api = base + 'api.php';
    const banner = document.getElementById('pm-banner');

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

    function reloadCard() {
        document.dispatchEvent(new CustomEvent('panel:settings-saved', {
            detail: { extension: 'protected-media' },
            bubbles: true,
        }));
    }

    const dirs = document.getElementById('pm-dirs');
    document.getElementById('pm-dir-add').addEventListener('click', function () {
        const input = document.getElementById('pm-dir-input');
        const value = input.value.trim();
        if (!value) return;
        if (dirs.querySelector('[data-dir="' + CSS.escape(value) + '"]')) {
            show('error', 'That directory is already listed.');
            return;
        }
        const row = document.createElement('div');
        row.className = 'pf-dir-row';
        row.dataset.dir = value;
        row.innerHTML = '<code></code> <button type="button" class="btn btn-sm btn-danger" data-pm-dir-remove aria-label="Remove">&times;</button>';
        row.querySelector('code').textContent = value;
        dirs.appendChild(row);
        input.value = '';
    });

    dirs.addEventListener('click', function (e) {
        const button = e.target.closest ? e.target.closest('[data-pm-dir-remove]') : null;
        if (button) button.closest('.pf-dir-row').remove();
    });

    document.getElementById('pm-config-form').addEventListener('submit', async function (e) {
        e.preventDefault();
        const fields = {
            action: 'save-config',
            auth_mode: e.target.auth_mode.value,
            link_ttl: e.target.link_ttl.value,
            audience_ttl_max: e.target.audience_ttl_max.value,
        };
        dirs.querySelectorAll('.pf-dir-row').forEach(function (row) {
            fields['protected_dirs[]'] = (fields['protected_dirs[]'] || []).concat(row.dataset.dir);
        });
        const formData = new FormData();
        Object.entries(fields).forEach(function (entry) {
            if (Array.isArray(entry[1])) entry[1].forEach(function (v) { formData.append(entry[0], v); });
            else formData.append(entry[0], entry[1]);
        });
        const res = await window.panelCsrf.post(api, formData);
        const body = await res.json().catch(function () { return {}; });
        if (res.ok && body.success !== false) {
            show('ok', 'Settings saved.');
            reloadCard();
        } else {
            show('error', body.message || 'Request failed.');
        }
    });

    document.getElementById('pm-audience-form').addEventListener('submit', async function (e) {
        e.preventDefault();
        const label = e.target.label.value;
        const fields = { action: 'create-audience', label: label };
        if (e.target.ttl.value) fields.ttl = e.target.ttl.value;
        const result = await post(fields);
        if (result.ok) {
            const box = document.getElementById('pm-audience-token');
            const token = (result.body.data && result.body.data.token) || '';
            box.hidden = false;
            box.innerHTML = '<p class="pf-help">Audience token for <code id="pm-aud-label"></code> '
                + '(shown once — copy it now):</p>'
                + '<p><code id="pm-aud-token"></code></p>'
                + '<button type="button" class="btn btn-sm" id="pm-aud-done">Done</button>';
            box.querySelector('#pm-aud-label').textContent = label;
            box.querySelector('#pm-aud-token').textContent = token;
            document.getElementById('pm-aud-done').addEventListener('click', function () {
                box.hidden = true;
                reloadCard();
            });
        } else {
            show('error', result.body.message || 'The audience was not created.');
        }
    });

    document.addEventListener('click', async function (e) {
        const button = e.target.closest ? e.target.closest('[data-pm-aud-revoke]') : null;
        if (!button) return;
        const row = button.closest('tr');
        const result = await post({ action: 'revoke-audience', id: row.dataset.aud });
        if (result.ok) {
            show('ok', 'Audience revoked — every link it minted now fails.');
            reloadCard();
        } else {
            show('error', result.body.message || 'The audience was not revoked.');
        }
    });
})();
</script>
<?php if (!$fragment): ?>
</body>
</html>
<?php endif; ?>