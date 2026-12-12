<?php

declare(strict_types=1);

namespace PasswordGate;

/**
 * password — gate view engine (GODFILE-20).
 *
 * The rendering domain of the gate engine: the client-relative URL
 * helpers and the standalone 401 challenge page. Split out of Gate
 * (948 lines) verbatim — no rewrite: every self:: reference stays
 * same-class.
 */
final class GateView
{
    /**
     * The site's base path (e.g. /weberruss.studio/www) — empty for a site
     * served from its domain root.
     *
     * Derived from this extension's own script path: every entry point of the
     * extension (login, logout, api) sits under /extensions/password/, while the
     * standard bootstrap only defines BASE_URL for the frontend (index.php)
     * and /api/ paths — on extension entry points the constant is missing or
     * empty, so relying on it alone would drop the base path. The constant
     * stays as the fallback for contexts without a script path.
     *
     * Display-only: the gate redirects themselves are relative (see
     * login.php / logout.php) and do not use this method.
     *
     * @return string
     */
    public static function basePath(): string
    {
        $self = (string) ($_SERVER['PHP_SELF'] ?? '');
        if ($self !== '') {
            $self = preg_replace('/[^a-zA-Z0-9_\/\.\-]/', '', $self);
            $pos = strpos($self, '/extensions/password/');
            if ($pos !== false) {
                return $pos === 0 ? '' : rtrim(substr($self, 0, $pos), '/\\');
            }
        }

        return defined('BASE_URL') ? (string) BASE_URL : '';
    }

    /**
     * The login form action as a client-side RELATIVE path (proxy-proof).
     *
     * The server cannot reliably know the site root as the browser sees it:
     * the production proxy rewrites https://weberruss.studio/ onto
     * http://host:8080/weberruss.studio/www/, so an absolute server-derived
     * action double-prefixes under the proxy and 404s (the 2026-09-29
     * production failure). The browser resolves a relative action against
     * the document URL, which already carries the client-side base — no
     * server-side base path can point at the wrong root.
     *
     * Computation (backend view only): PHP_SELF gives the site root in
     * backend URL terms (dirname of the front-end entry), REQUEST_URI the
     * document path. Both share the same subpath prefix, and stripping a
     * common prefix never changes the relative path between two URLs — so
     * the relative result is correct for the client at every deployment
     * depth. Front-end entries live at the site root (index.php, about.php,
     * a single front controller) — the standard layout of this CMS.
     *
     * The prefix itself lives in clientPrefix(), shared with the challenge
     * page's client-relative font references.
     *
     * @return string e.g. "extensions/password/login.php" (root document) or
     *                "../extensions/password/login.php" (document one level down)
     */
    public static function loginAction(): string
    {
        return self::clientPrefix() . 'extensions/password/login.php';
    }

    /**
     * The client-relative prefix ("../" per document level below the site
     * root) that resolves against the document URL — the proxy-proof core of
     * loginAction(), shared by every client-relative URL the challenge page
     * emits (login form action, panel font references).
     *
     * @return string e.g. "" (root document) or "../" (document one level down)
     */
    private static function clientPrefix(): string
    {
        $clean = static fn(string $s): string => (string) preg_replace('/[^a-zA-Z0-9_\/\.\-]/', '', $s);
        $self = $clean((string) ($_SERVER['PHP_SELF'] ?? ''));
        $root = $self === '' ? '' : rtrim(dirname($self), '/');

        // '?' and '#' are not in the allowed charset, so the path is bare.
        $docPath = $clean((string) ($_SERVER['REQUEST_URI'] ?? ''));

        $segments = static fn(string $p): int => count(array_filter(
            explode('/', $p),
            static fn(string $s): bool => $s !== '' && $s !== '.' && $s !== '..'
        ));

        $depth = $segments($docPath) - $segments($root);
        $dirDepth = str_ends_with($docPath, '/') ? $depth : $depth - 1;

        return str_repeat('../', max(0, $dirDepth));
    }

    // ── Rendering ──────────────────────────────────────────────────────────

    /**
     * The standalone 401 challenge page in the panel's design language
     * (the panel stylesheet set is the source of truth: E1 type ladder with a
     * 13px base and nothing below 11px, strict black/white light palette,
     * the panel's dark grays, 1px borders, 8px radius, offset-shadow button).
     *
     * Standalone as before: no external requests. The typefaces are the
     * panel's own same-origin webfonts (static scope — reachable for this
     * page by design), referenced client-relative like the form action, with
     * a system monospace fallback if they are missing. The theme follows the
     * visitor's system preference; the panel's manual toggle is an
     * admin-surface concern and stays out of the public gate.
     *
     * @param array<string, mixed> $config
     * @param bool $error Whether this rendering follows a failed attempt
     * @param string $csrf CSRF token for the login form
     * @return string
     */
    public static function challengeHtml(array $config, bool $error, string $csrf = ''): string
    {
        $e = static fn(string $s): string => \gestalt\Html::e($s);
        $action = $e(self::loginAction());
        $prefix = $e(self::clientPrefix());
        $minutes = (int) ($config['session_minutes'] ?? 720);
        if ($minutes >= 1440) {
            $days = (int) round($minutes / 1440);
            $unlock = $days . ' ' . ($days === 1 ? 'day' : 'days');
        } elseif ($minutes >= 60) {
            $hours = (int) round($minutes / 60);
            $unlock = $hours . ' ' . ($hours === 1 ? 'hour' : 'hours');
        } else {
            $unlock = $minutes . ' minutes';
        }

        $errorBlock = $error
            ? '<div class="alert alert-error" role="alert">Wrong password — try again.</div>'
            : '';

        return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>This site is protected</title>
<style>
  /* Same-origin references to the panel's self-hosted typefaces (static
     scope — kept reachable for this page by design). Client-relative like
     the form action below: the browser resolves them against the document
     URL, so they stay proxy-proof at every deployment depth. */
  @font-face {
    font-family: "Martian Mono";
    font-style: normal;
    font-weight: 300;
    font-stretch: 100%;
    font-display: swap;
    src: url("{$prefix}panel/fonts/MartianMono-Light-latin-ext.woff2") format("woff2");
    unicode-range: U+0100-02BA, U+02BD-02C5, U+02C7-02CC, U+02CE-02D7, U+02DD-02FF, U+0304, U+0308, U+0329, U+1D00-1DBF, U+1E00-1E9F, U+1EF2-1EFF, U+2020, U+20A0-20AB, U+20AD-20C0, U+2113, U+2C60-2C7F, U+A720-A7FF;
  }
  @font-face {
    font-family: "Martian Mono";
    font-style: normal;
    font-weight: 300;
    font-stretch: 100%;
    font-display: swap;
    src: url("{$prefix}panel/fonts/MartianMono-Light-latin.woff2") format("woff2");
    unicode-range: U+0000-00FF, U+0131, U+0152-0153, U+02BB-02BC, U+02C6, U+02DA, U+02DC, U+0304, U+0308, U+0329, U+2000-206F, U+20AC, U+2122, U+2191, U+2193, U+2212, U+2215, U+FEFF, U+FFFD;
  }
  @font-face {
    font-family: "Geist";
    font-style: normal;
    font-weight: 500;
    font-display: swap;
    src: url("{$prefix}panel/fonts/Geist-Medium.woff2") format("woff2");
  }
  /* Panel design language — the values are the panel's own tokens
     (panel/css/admin.css), light and dark. */
  :root {
    color-scheme: light dark;
    --font-size-xs: 11px;
    --font-size-base: 13px;
    --font-size-md: 14px;
    --font-size-heading-m: 22px;
    --font-size-ios-input: 16px;
    --font-weight: 300;
    --font-family: "Martian Mono", ui-monospace, "SFMono-Regular", "Menlo", monospace;
    --font-heading: "Geist", "Martian Mono", ui-monospace, monospace;
    --space-8px: 8px;
    --space-12px: 12px;
    --space-16px: 16px;
    --space-24px: 24px;
    --space-32px: 32px;
    --space-40px: 40px;
    --color-primary: #000000;
    --color-primary-dark: #333333;
    --color-text: #000000;
    --color-text-light: #000000;
    --color-bg: #ffffff;
    --color-white: #ffffff;
    --color-border: #000000;
    --color-border-dark: #000000;
    --color-error: #c0392b;
    --color-error-bg: #fdf2f2;
  }
  @media (prefers-color-scheme: dark) {
    :root {
      --color-primary: #ffffff;
      --color-primary-dark: #cccccc;
      --color-text: #e0e0e0;
      --color-text-light: #e0e0e0;
      --color-bg: #1a1a1a;
      --color-white: #2a2a2a;
      --color-border: #555555;
      --color-border-dark: #777777;
      --color-error: #f87171;
      --color-error-bg: #3b1a1a;
    }
  }
  *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
  body {
    font-family: var(--font-family);
    /* The panel's body weight is its token (300). Declaring it here too, so the
       page does not inherit the UA default 400 and silently render the Light
       file for a weight it never hosts. */
    font-weight: var(--font-weight);
    background: var(--color-bg); color: var(--color-text);
    line-height: 1; letter-spacing: -0.02em;
    min-height: 100vh; display: flex; align-items: center; justify-content: center;
    padding: var(--space-24px);
  }
  /* Form controls don't inherit the document font by default — without
     this, the input and button fall back to the system font and break the
     panel's mono look. Weight too: the UA gives them their own normal (400). */
  button, input, select, textarea { font-family: inherit; font-weight: inherit; }
  p { line-height: 1.6; }
  /* The panel's login-box recipe */
  .gate {
    background: var(--color-white);
    padding: var(--space-40px);
    border: 1px solid var(--color-border-dark);
    border-radius: var(--space-8px);
    width: 100%; max-width: 400px;
  }
  /* 11px structure label — the ladder's smallest size (no uppercase: the
     panel dropped text-transform). */
  .kicker {
    font-size: var(--font-size-xs);
    color: var(--color-text-light);
    text-align: center; margin-bottom: var(--space-8px);
  }
  /* The panel's big headings: Geist Medium 500, tight tracking */
  h1 {
    font-family: var(--font-heading); font-weight: 500; letter-spacing: -0.01em;
    font-size: var(--font-size-heading-m);
    text-align: center; margin-bottom: var(--space-8px);
  }
  .subtitle {
    text-align: center; color: var(--color-text-light);
    margin-bottom: var(--space-32px);
  }
  /* The panel's .alert / .alert-error */
  .alert {
    padding: var(--space-12px) var(--space-16px);
    margin-bottom: var(--space-16px);
    border: 1px solid;
  }
  .alert-error {
    background: var(--color-error-bg);
    color: var(--color-error);
    border-color: var(--color-error);
  }
  /* The panel's .form-group */
  .form-group { margin-bottom: var(--space-12px); }
  .form-group input {
    width: 100%;
    padding: var(--space-12px) var(--space-16px);
    border: 1px solid var(--color-border);
    border-radius: var(--space-8px);
    font-size: var(--font-size-md);
    font-family: var(--font-family);
    background: var(--color-bg); color: var(--color-text);
    transition: border-color 0.2s ease;
  }
  .form-group input:focus { border-color: var(--color-primary); }
  .form-group input:focus-visible {
    outline: 1px solid var(--color-primary); outline-offset: 1px;
  }
  /* The panel's .btn.btn-primary.btn-block (hover = lift + offset shadow) */
  .btn {
    display: inline-flex; align-items: center; justify-content: center;
    padding: var(--space-8px) var(--space-12px);
    border: 1px solid var(--color-primary);
    border-radius: var(--space-8px);
    background: var(--color-primary); color: var(--color-white);
    font-size: var(--font-size-base); font-weight: var(--font-weight);
    cursor: pointer; font-family: var(--font-family); text-wrap: nowrap;
    transition: transform 0.2s ease, box-shadow 0.2s ease, background 0.2s ease,
               color 0.2s ease, border-color 0.2s ease;
  }
  .btn:hover {
    transform: translateY(-4px);
    box-shadow: -4px 4px 0px 0px rgb(0, 0, 0);
    background: var(--color-bg);
    border-color: var(--color-primary-dark);
    color: var(--color-primary);
  }
  /* Visible keyboard focus (a11y) — the panel's own focus outline recipe */
  .btn:focus-visible {
    outline: 2px solid var(--color-primary); outline-offset: 2px;
  }
  .btn-block { width: 100%; }
  .note {
    margin-top: var(--space-24px);
    font-size: var(--font-size-xs);
    color: var(--color-text-light); line-height: 1.6;
  }
  /* The panel's touch block (<= 768px): iOS-safe input size + 44px targets */
  @media (max-width: 768px) {
    button, input {
      font-size: var(--font-size-ios-input) !important;
      min-height: 44px;
    }
  }
  @media (prefers-reduced-motion: reduce) {
    *, *::before, *::after {
      animation-duration: 0.01ms !important;
      transition-duration: 0.01ms !important;
    }
  }
</style>
</head>
<body>
  <main class="gate">
    <div class="kicker">401 — password required</div>
    <h1>This site is protected</h1>
    <p class="subtitle">Enter the site password to continue.</p>
    {$errorBlock}
    <form method="post" action="{$action}">
      <div class="form-group">
        <input type="password" id="gate-password" name="password"
               aria-label="Password" autocomplete="current-password" autofocus>
      </div>
      <input type="hidden" name="_csrf_token" value="{$e($csrf)}">
      <button type="submit" class="btn btn-primary btn-block">Unlock</button>
    </form>
    <p class="note">You stay unlocked for {$unlock} on this device.</p>
  </main>
</body>
</html>
HTML;
    }
}
