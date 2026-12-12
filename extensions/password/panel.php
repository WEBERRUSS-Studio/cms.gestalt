<?php

declare(strict_types=1);

/**
 * password — Panel settings page.
 *
 * A real .php file (hosting constraint: every URL maps to a file on disk).
 * The standard API bootstrap provides the session, authentication, security
 * headers (CSP nonce) and class aliases. The form posts to
 * extensions/password/api.php, so all the permission, CSRF and rate-limit
 * gates live in exactly one place.
 *
 * Requires the file.edit permission — the same gate the API uses. Because
 * the panel (and this endpoint) never load the frontend bootstrap, this
 * page stays reachable even while the gate is armed: it is the lockout
 * safety net.
 *
 * Two modes:
 *  - standalone (default): full HTML page for direct URL access.
 *  - fragment (?fragment=1): only markup and <script>. The admin panel
 *    embeds the fragment inside the extension card and re-injects the script
 *    with its own CSP nonce (see window.__EMBED_BASE__).
 *
 * Shared styling: .pf-* rules in the panel stylesheet set (extension-settings.css),
 * so the settings look like the panel itself in light and dark theme.
 */

require_once dirname(__DIR__, 2) . '/api/bootstrap.php';
require_once __DIR__ . '/lib/bootstrap.php';

use gestalt\Auth;
use gestalt\Csrf;
use gestalt\Headers;
use PasswordGate\Gate;

Auth::requirePermission('file.edit');

// The bootstrap defaults to JSON; this page is HTML.
header('Content-Type: text/html; charset=utf-8', true);

$fragment = isset($_GET['fragment']);
$nonce = (string) Headers::getNonce();
$csrf = (string) Csrf::token();
// C40: the shared token client, cache-stamped the way the panel stamps its own
// scripts (panel/index.php). In fragment mode the panel already loaded it.
$csrfJs = '../../panel/js/csrf.js?v=' . (filemtime(dirname(__DIR__, 2) . '/panel/js/csrf.js') ?: 0);

$status = Gate::status();
$values = \password_gate_form_values(Gate::config());
$schema = \password_gate_settings_schema();

$e = static fn(string $s): string => \gestalt\Html::e($s);

/**
 * Render one schema field as form HTML. Toggles ship a hidden "0" so an
 * unchecked box is an explicit off, not a missing key (a missing key would
 * mean "no change" to the config merge). The "password" type ships an empty
 * value plus the current-password state — the hash never round-trips.
 *
 * @param string $key    Config key.
 * @param array<string, mixed> $field Field definition from the schema.
 * @param array<string, mixed> $values Current form values.
 * @return string HTML
 */
function password_panel_field(string $key, array $field, array $values): string
{
    $e = static fn(string $s): string => \gestalt\Html::e($s);
    $label = (string) ($field['label'] ?? $key);
    $help = (string) ($field['help'] ?? '');
    $name = $e('settings[' . $key . ']');
    $type = (string) ($field['type'] ?? 'text');

    if ($type === 'toggle') {
        $checked = !empty($values[$key]);

        return "<label class=\"pf-field pf-toggle\">\n"
            . '<input type="hidden" name="' . $name . '" value="0">'
            . '<input type="checkbox" name="' . $name . '" value="1"' . ($checked ? ' checked' : '') . '>'
            . '<span class="pf-toggle-label">' . $e($label) . '</span>'
            . ($help !== '' ? '<span class="pf-help">' . $e($help) . '</span>' : '')
            . "\n</label>";
    }

    if ($type === 'password') {
        $kept = !empty($values['password_set']);
        $keptHint = $kept ? 'A password is set — leave empty to keep it.' : 'No password set yet — the gate stays off.';

        return '<label class="pf-field">' . $e($label)
            . '<input type="password" name="' . $name . '" value="" autocomplete="new-password" maxlength="200" placeholder="' . $e($kept ? '••••••••' : 'Set a site password') . '">'
            . ($help !== '' ? '<span class="pf-help">' . $e($help) . '</span>' : '')
            . '<span class="pf-help">' . $e($keptHint) . '</span>'
            . "</label>";
    }

    // text (default)
    $current = (string) ($values[$key] ?? '');

    return '<label class="pf-field">' . $e($label)
        . '<input type="text" name="' . $name . '" value="' . $e($current) . '" maxlength="500">'
        . ($help !== '' ? '<span class="pf-help">' . $e($help) . '</span>' : '')
        . "</label>";
}

$sectionsHtml = '';
foreach ((array) ($schema['sections'] ?? []) as $section) {
    $fieldDefs = (array) ($section['fields'] ?? []);
    $fields = '';
    foreach ($fieldDefs as $field) {
        $fields .= password_panel_field((string) $field['key'], $field, $values) . "\n";
    }
    // Compact sections (two or more simple fields, no multi-picker) share a
    // 2-column grid: short page, pairs sit side by side.
    $hasPicker = (bool) array_filter($fieldDefs, static fn($f) => (string) ($f['type'] ?? 'text') === 'picker');
    if (count($fieldDefs) >= 2 && !$hasPicker) {
        $fields = '<div class="pf-grid">' . $fields . '</div>' . "\n";
    }
    $sectionsHtml .= '<section class="pf-section">'
        . '<h3>' . $e((string) ($section['label'] ?? '')) . '</h3>'
        . (($section['help'] ?? '') !== '' ? '<p class="pf-help">' . $e((string) ($section['help'] ?? '')) . '</p>' : '')
        . $fields
        . "</section>\n";
}

$advancedHtml = '';
foreach ((array) ($schema['advanced'] ?? []) as $field) {
    $advancedHtml .= password_panel_field((string) $field['key'], $field, $values) . "\n";
}

/* Read-only: which endpoints answer outside the gate. Deploy-time config, so the
 * panel names the file that owns the list instead of offering a field for it. */
$publicText = ((array) ($status['publicPaths'] ?? []) === [])
    ? 'none - every endpoint follows the gate'
    : implode(', ', array_map('strval', (array) ($status['publicPaths'] ?? [])));
$refusedText = ((array) ($status['refusedPaths'] ?? []) === [])
    ? ''
    : implode(', ', array_map('strval', (array) ($status['refusedPaths'] ?? [])));

$unlockText = ((int) ($status['sessionMinutes'] ?? 720)) >= 60
    ? (int) round(((int) ($status['sessionMinutes'] ?? 720)) / 60) . ' hours'
    : (int) ($status['sessionMinutes'] ?? 720) . ' minutes';

// The panel's stylesheet list — one source of truth (GODFILE-19 wave 1).
// This page keeps its link shape verbatim: no cache-bust param.
$panelCss = require dirname(__DIR__, 2) . '/panel/css-links.php';
$panelCssLinks = '';
foreach ($panelCss as $sheet) {
    $panelCssLinks .= '    <link rel="stylesheet" href="../../panel/css/' . $e($sheet) . '">' . "\n";
}

if (!$fragment) {
    echo <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Password Gate — {$e('cms.gestalt Panel')}</title>
    <!-- C40: the token store of this page. panel/js/csrf.js reads and rewrites only
         this tag, so the token is never held twice. Embedded in the panel the panel
         renders its own tag and this one is not needed. -->
    <meta name="csrf-token" content="{$e($csrf)}">
    <script nonce="{$nonce}" src="{$csrfJs}"></script>
    <!-- follow the panel's theme choice (this page is standalone, no theme.js) -->
    <script nonce="{$nonce}">(function(){var t=localStorage.getItem('gestalt-theme');if(t==='light'||t==='dark')document.documentElement.setAttribute('data-theme',t);})();</script>
{$panelCssLinks}</head>
<body class="pf-standalone">
HTML;
}
?>
<div class="pf-wrap pf-wrap-wide">
    <?php if (!$fragment): ?>
        <!-- Identity + description live in the extension card (header + extension.json);
             only the standalone page needs its own title and sub. -->
        <h2 class="pf-title">Password Gate</h2>
        <p class="pf-sub">One shared password in front of every public page. Panel and API are not gated — they keep their own logins, so you can always reach this page to switch the gate off again.</p>
    <?php endif; ?>

    <?php if (!($status['armed'] ?? false)): ?>
        <div class="alert alert-warning" role="note">
            <?php if (($status['passwordSet'] ?? false)): ?>
                The gate is switched off — the public pages are open. Turn it on below and save.
            <?php else: ?>
                No password set — the gate stays off. Set a password below and save to arm it.
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <dl class="pf-status">
        <div><dt>Gate</dt><dd><?= ($status['armed'] ?? false) ? 'armed — visitors must unlock' : 'off — public pages open' ?></dd></div>
        <div><dt>Site password</dt><dd><?= ($status['passwordSet'] ?? false) ? 'set' : 'not set' ?></dd></div>
        <div><dt>Unlock time</dt><dd><?= $e($unlockText) ?></dd></div>
        <div><dt>Login endpoint</dt><dd><?= $e((string) ($status['loginUrl'] ?? '')) ?: '—' ?></dd></div>
        <div><dt>Endpoints outside the gate</dt><dd><?= $e($publicText) ?></dd></div>
        <?php if ($refusedText !== ''): ?>
            <div><dt>Refused list entries</dt><dd><?= $e($refusedText) ?></dd></div>
        <?php endif; ?>
    </dl>

    <form id="password-form" autocomplete="off">
        <?= $sectionsHtml ?>
        <details class="pf-section">
            <summary><strong>Advanced</strong></summary>
            <?= $advancedHtml ?>
        </details>

        <div class="pf-actions">
            <button type="submit" class="btn btn-primary">Save settings</button>
        </div>
    </form>

    <!-- Feedback sits below the actions: fields -> actions -> result. -->
    <div class="alert" id="password-banner" role="status" style="display: none"></div>
</div>

<?php if ($fragment): ?>
<script nonce="<?= $e($nonce) ?>">window.__EMBED_BASE__ = (window.BASE_URL || "") + "/extensions/password/";</script>
<?php endif; ?>
<script nonce="<?= $e($nonce) ?>">
(function () {
    // Embedded in the panel: __EMBED_BASE__ is set by the fragment bootstrap.
    // Standalone: the api.php sits next to this page.
    const base = window.__EMBED_BASE__ || '';
    const embedded = Boolean(window.__EMBED_BASE__);
    const banner = document.getElementById('password-banner');
    const api = base + 'api.php';

    function show(kind, text) {
        banner.className = 'alert alert-' + (kind === 'ok' ? 'success' : kind === 'busy' ? 'info' : 'error');
        banner.style.display = 'block';
        banner.textContent = text;
    }

    async function post(action, formData) {
        show('busy', 'Working…');
        try {
            formData.append('action', action);
            // C40: the token lifecycle is core's (panel/js/csrf.js + the X-CSRF-Token
            // hand-out in Csrf::require()), so this page writes more than once per
            // render without owning a token, a header read, or a 419 replay itself.
            const res = await window.panelCsrf.post(api, formData);
            const body = await res.json().catch(function () { return {}; });
            if (res.ok && body.ok !== false) {
                const changed = body.changed ? Object.keys(body.changed).length : 0;
                show('ok', changed === 0 ? 'Nothing to save — settings unchanged.' : 'Saved ' + changed + ' setting' + (changed === 1 ? '' : 's') + '.');
                if (embedded) {
                    document.dispatchEvent(new CustomEvent('panel:settings-saved', { detail: { extension: 'password' } }));
                } else {
                    setTimeout(function () { location.reload(); }, 700);
                }
            } else {
                const problems = Array.isArray(body.errors) && body.errors.length
                    ? body.errors.join(' · ')
                    : (body.error || ('Request failed (' + res.status + ').'));
                show('error', problems);
            }
        } catch (err) {
            show('error', 'Network error: ' + err.message);
        }
    }

    document.getElementById('password-form').addEventListener('submit', function (e) {
        e.preventDefault();
        post('save', new FormData(e.target));
    });
})();
</script>
<?php if (!$fragment): ?>
</body>
</html>
<?php endif; ?>
