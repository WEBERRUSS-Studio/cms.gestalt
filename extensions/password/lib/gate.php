<?php

declare(strict_types=1);

namespace PasswordGate;

/**
 * password — gate engine.
 *
 * One shared password gates all public pages. The gate is pure PHP that
 * runs before the router dispatches (see index.php): if it is armed and the
 * visitor has not passed it, the request ends in a 401 challenge. Nothing
 * here touches HTTP except the two rendering helpers and enforce(); every
 * decision is a small pure method so the PHPUnit suite can drive it without
 * a request.
 *
 * Deliberate scope: frontend pages only. /panel and /api are separate entry
 * points that never load the extension bootstrap — the owner keeps their own
 * logins there, which is also the lockout safety net (the gate can always
 * be switched off again).
 */
final class Gate
{
    /** Session key holding the passed gate. */
    public const SESSION_KEY = 'password_gate';

    /** Query flag the login endpoint appends after a failed attempt. */
    public const ERROR_FLAG = 'pw_error';

    /** Minimum / maximum unlock time, in minutes. */
    public const MIN_SESSION_MINUTES = 15;
    public const MAX_SESSION_MINUTES = 43200; // 30 days

    /** Maximum password length accepted by the settings form. */
    public const MAX_PASSWORD_LENGTH = 200;

    /**
     * Config key naming the extension endpoints that stand OUTSIDE the gate
     * ('server-stats/api.php' - relative to the extensions/ directory). Coverage
     * is a line of tracked config, not a property of an endpoint file's code
     * (weberruss.studio decision 0038 point 3). The panel form never writes it:
     * it is deploy-time state, so the review path sees every change.
     */
    public const PUBLIC_PATHS_KEY = 'public_paths';

    /**
     * Machine-local persisted state. The committed config.json holds the
     * defaults only; the values an installation actually sets (the password
     * hash in particular) live here, in a gitignored file, so they never
     * enter the repository and never drift between installs.
     */
    public const RUNTIME_CONFIG_FILE = 'runtime/config.json';

    private static ?string $extensionDir = null;
    private static ?array $configOverride = null;
    private static ?array $configMemo = null;

    /**
     * Wire the engine to this installation. Idempotent.
     *
     * @param string $extensionDir Absolute path of the extension directory
     * @return void
     */
    public static function boot(string $extensionDir): void
    {
        if (self::$extensionDir === null) {
            self::$extensionDir = rtrim($extensionDir, '/');
        }
    }

    /**
     * Clear every memo. Tests only.
     *
     * @return void
     */
    public static function reset(): void
    {
        self::$extensionDir = null;
        self::$configOverride = null;
        self::$configMemo = null;
    }

    /**
     * Replace the merged config wholesale. Tests only.
     *
     * @param array<string, mixed>|null $config
     * @return void
     */
    public static function useConfigForTests(?array $config): void
    {
        self::$configOverride = $config;
    }

    // ── Config ─────────────────────────────────────────────────────────────

    /**
     * Merged config: extension defaults < extensions/password/config.json
     * (committed defaults) < extensions/password/runtime/config.json
     * (machine-local persisted state) < site config section extensions.password.
     *
     * @return array<string, mixed>
     */
    public static function config(): array
    {
        if (self::$configOverride !== null) {
            return self::$configOverride;
        }
        if (self::$configMemo !== null) {
            return self::$configMemo;
        }

        $merged = function_exists('\password_gate_defaults') ? \password_gate_defaults() : [];
        $merged = \array_replace_recursive($merged, self::fileConfig());
        $merged = \array_replace_recursive($merged, self::runtimeConfig());

        if (function_exists('config')) {
            $site = \config('extensions.password', []);
            if (is_array($site)) {
                $merged = \array_replace_recursive($merged, $site);
            }
        }

        return self::$configMemo = $merged;
    }

    /**
     * Read the committed config from extensions/password/config.json. Kept
     * readable for backwards compatibility: an install that still carries
     * state in this file keeps working until its next save moves the state
     * into the runtime file.
     *
     * @return array<string, mixed>
     */
    public static function fileConfig(): array
    {
        if (self::$extensionDir === null) {
            return [];
        }

        $file = self::$extensionDir . '/config.json';
        if (!is_file($file)) {
            return [];
        }

        $json = @file_get_contents($file);
        if ($json === false) {
            return [];
        }

        $decoded = json_decode($json, true);
        if (!is_array($decoded)) {
            return [];
        }

        return $decoded;
    }

    /**
     * Read the machine-local persisted state from
     * extensions/password/runtime/config.json (gitignored).
     *
     * @return array<string, mixed>
     */
    public static function runtimeConfig(): array
    {
        if (self::$extensionDir === null) {
            return [];
        }

        $file = self::$extensionDir . '/' . self::RUNTIME_CONFIG_FILE;
        if (!is_file($file)) {
            return [];
        }

        $json = @file_get_contents($file);
        if ($json === false) {
            return [];
        }

        $decoded = json_decode($json, true);
        if (!is_array($decoded)) {
            return [];
        }

        return $decoded;
    }

    /**
     * Persist the settings as machine-local state: create the runtime
     * directory if needed, write to a temp file in it, fsync, rename over
     * runtime/config.json. The committed config.json is never touched, so a
     * saved password never shows up as a repository change.
     *
     * @param array<string, mixed> $settings
     * @return array{ok: bool, message?: string}
     */
    public static function saveConfig(array $settings): array
    {
        if (self::$extensionDir === null) {
            return ['ok' => false, 'message' => 'Extension is not booted.'];
        }

        $file = self::$extensionDir . '/' . self::RUNTIME_CONFIG_FILE;
        $dir = dirname($file);
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            return ['ok' => false, 'message' => 'Could not create ' . basename($dir) . '.'];
        }

        $tmp = $file . '.tmp';

        $json = json_encode(
            $settings,
            \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE
        );
        if ($json === false) {
            return ['ok' => false, 'message' => 'Config is not JSON-serializable.'];
        }

        $handle = @fopen($tmp, 'c+');
        if ($handle === false) {
            return ['ok' => false, 'message' => 'Could not write ' . basename($file) . '.'];
        }

        $written = @fwrite($handle, $json);
        if ($written === false || $written !== strlen($json)) {
            @fclose($handle);
            @unlink($tmp);
            return ['ok' => false, 'message' => 'Could not write ' . basename($file) . '.'];
        }

        fflush($handle);
        @fsync($handle);
        fclose($handle);

        if (!@rename($tmp, $file)) {
            @unlink($tmp);
            return ['ok' => false, 'message' => 'Could not finalize ' . basename($file) . '.'];
        }

        self::$configMemo = null;
        return ['ok' => true];
    }

    /**
     * Apply a settings form submission: sanitize via the extension's
     * password_gate_apply_form(), persist, report which keys changed.
     *
     * @param array<string, mixed> $raw
     * @return array{ok: bool, config: array<string, mixed>, changed: string[], errors: string[]}
     */
    public static function updateConfig(array $raw): array
    {
        [$clean, $errors] = \password_gate_apply_form($raw, self::config());

        if ($errors !== []) {
            return [
                'ok' => false,
                'config' => self::config(),
                'changed' => [],
                'errors' => $errors,
            ];
        }

        $before = self::config();
        $saved = self::saveConfig($clean);
        if (!$saved['ok']) {
            return [
                'ok' => false,
                'config' => self::config(),
                'changed' => [],
                'errors' => [$saved['message'] ?? 'Could not save config.'],
            ];
        }

        $changed = [];
        foreach (array_keys($clean) as $key) {
            if (!array_key_exists($key, $before) || $before[$key] !== $clean[$key]) {
                $changed[] = (string) $key;
            }
        }

        return [
            'ok' => true,
            'config' => self::config(),
            'changed' => $changed,
            'errors' => [],
        ];
    }

    // ── Gate decision ──────────────────────────────────────────────────────

    /**
     * Armed = switched on AND a password is actually set. Without a hash the
     * gate stays off — it can never lock the owner out by accident.
     *
     * @param array<string, mixed> $config
     * @return bool
     */
    public static function isArmed(array $config): bool
    {
        return !empty($config['enabled'])
            && (string) ($config['password_hash'] ?? '') !== '';
    }

    /**
     * The one pure decision of this extension.
     *
     * @param array<string, mixed> $config
     * @param array<string, mixed> $session The $_SESSION superglobal (or [] if
     *                                      no session is active)
     * @return string 'open' (gate off — pass through), 'authed' (pass through)
     *                or 'challenge' (stop the request)
     */
    public static function evaluate(array $config, array $session): string
    {
        if (!self::isArmed($config)) {
            return 'open';
        }

        $bag = $session[self::SESSION_KEY] ?? null;

        if (
            is_array($bag)
            && isset($bag['hash'], $bag['exp'])
            && is_string($bag['hash'])
            && is_int($bag['exp'])
            && $bag['hash'] !== ''
            && hash_equals((string) $config['password_hash'], $bag['hash'])
            && time() < $bag['exp']
        ) {
            return 'authed';
        }

        return 'challenge';
    }

    /**
     * Has the visitor of THIS request passed the gate?
     *
     * @param array<string, mixed> $config
     * @return bool
     */
    public static function sessionAuthed(array $config): bool
    {
        $session = session_status() === \PHP_SESSION_ACTIVE ? ($_SESSION ?? []) : [];
        return self::evaluate($config, $session) === 'authed';
    }

    /**
     * The endpoint this request executes, extension-relative ('rss/feed.php'), or
     * '' when the request is not a file under extensions/.
     *
     * Read from SCRIPT_FILENAME - the file the server actually executed - and
     * resolved, so a URL cannot name its way into or out of the extensions tree
     * (a '../..' is resolved before the prefix test), and a page request
     * (index.php and friends) never produces an endpoint: the exemption list
     * can never open a page, only a extension endpoint.
     *
     * @return string '' when this request is not a extension endpoint
     */
    public static function entryPath(): string
    {
        $executed = realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? ''));
        $extensions = realpath(dirname(__DIR__, 2));

        if ($executed === false || $extensions === false) {
            return '';
        }

        $prefix = $extensions . '/';

        return str_starts_with($executed, $prefix)
            ? substr($executed, strlen($prefix))
            : '';
    }

    /**
     * The validated exemption list (see PUBLIC_PATHS_KEY). A malformed
     * entry is refused, never repaired: only a plain relative `.php` path under
     * one extension directory can be exempted, so no entry can name the site root,
     * a parent directory, or an absolute path. Refused entries are reported by
     * status() - a broken exemption is visible, never silently wide open.
     *
     * @param array<string, mixed> $config
     * @return string[]
     */
    public static function publicPaths(array $config): array
    {
        return self::partitionEndpoints($config)[0];
    }

    /**
     * The entries the list carries but the gate refuses to honour.
     *
     * @param array<string, mixed> $config
     * @return string[]
     */
    public static function refusedPaths(array $config): array
    {
        return self::partitionEndpoints($config)[1];
    }

    /**
     * Is this endpoint named in the exemption list?
     *
     * @param array<string, mixed> $config
     * @param string $endpoint Extension-relative path, '' for a non-endpoint request
     */
    public static function isPublicPath(array $config, string $endpoint): bool
    {
        return $endpoint !== '' && in_array($endpoint, self::publicPaths($config), true);
    }

    /**
     * @param array<string, mixed> $config
     * @return array{0: string[], 1: string[]} [accepted endpoints, refused entries]
     */
    private static function partitionEndpoints(array $config): array
    {
        $raw = $config[self::PUBLIC_PATHS_KEY] ?? [];
        if (!is_array($raw)) {
            return [[], ['the value is not a list']];
        }

        $ok = [];
        $refused = [];

        foreach ($raw as $entry) {
            $path = is_string($entry) ? trim($entry) : '';
            if ($path !== '' && self::isEndpointPath($path)) {
                $ok[] = $path;
                continue;
            }
            $refused[] = is_string($entry) ? $entry : get_debug_type($entry);
        }

        return [array_values(array_unique($ok)), $refused];
    }

    /**
     * A extension directory, then at least one path segment, ending in .php. A bare
     * 'index.php' names a page, not an endpoint, so it is refused instead of
     * carried as a dead entry. The character class allows dots, so dot segments
     * are refused by name.
     */
    private static function isEndpointPath(string $path): bool
    {
        if (preg_match('#^[a-zA-Z0-9._-]+(/[a-zA-Z0-9._-]+)+\.php$#', $path) !== 1) {
            return false;
        }

        foreach (explode('/', $path) as $segment) {
            if ($segment === '.' || $segment === '..') {
                return false;
            }
        }

        return true;
    }

    /**
     * The per-request entry point, called from the extension bootstrap (index.php)
     * BEFORE the router dispatches. If the visitor must be challenged, this
     * sends the 401 challenge page and stops the request.
     *
     * @return void
     */
    public static function enforce(): void
    {
        /* A lifecycle load is not a page request.
         *
         * ExtensionManager::activate()/deactivate() require this extension's bootstrap
         * so the lifecycle hook functions exist. Enforcing during that load
         * answers 401 and exits inside the very panel request that is arming the
         * gate: the activation state is never written, and once a password exists
         * the gate could never be switched on again (measured 2026-10-03).
         * The core marks that moment; the gate stays inert in it. */
        if (class_exists(\gestalt\ExtensionManager::class) && \gestalt\ExtensionManager::inLifecycleBootstrap()) {
            return;
        }

        $config = self::config();

        /* Which endpoints stand outside the gate is this list, not the code of
         * the endpoint file (weberruss.studio decision 0038 point 3): a named
         * endpoint answers without a session, and the exemption is a reviewed
         * line of config. Everything else - every page, and every endpoint the
         * list does not name - goes through the decision below. */
        if (self::isPublicPath($config, self::entryPath())) {
            return;
        }

        $session = session_status() === \PHP_SESSION_ACTIVE ? ($_SESSION ?? []) : [];

        if (self::evaluate($config, $session) !== 'challenge') {
            return;
        }

        http_response_code(401);
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store');
        header('X-Frame-Options: DENY');
        echo self::challengeHtml(
            $config,
            isset($_GET[self::ERROR_FLAG]),
            \gestalt\Csrf::token()
        );
        exit;
    }

    /**
     * Stamp the passed gate into the session: new session id (anti-fixation)
     * and the current hash, so changing the password in the panel logs every
     * visitor out immediately.
     *
     * @param array<string, mixed> $config
     * @return void
     */
    public static function markAuthenticated(array $config): void
    {
        if (session_status() !== \PHP_SESSION_ACTIVE) {
            session_start();
        }

        if (session_id() !== '') {
            session_regenerate_id(true);
        }

        $_SESSION[self::SESSION_KEY] = [
            'hash' => (string) ($config['password_hash'] ?? ''),
            'exp' => \time() + (int) ($config['session_minutes'] ?? 720) * 60,
        ];
    }

    /**
     * Drop the gate from the session (logout.php).
     *
     * @return void
     */
    public static function invalidate(): void
    {
        if (session_status() === \PHP_SESSION_ACTIVE && isset($_SESSION[self::SESSION_KEY])) {
            unset($_SESSION[self::SESSION_KEY]);
        }
    }

    /**
     * Panel/API summary for the settings page.
     *
     * @return array<string, mixed>
     */
    public static function status(): array
    {
        $config = self::config();
        $passwordSet = (string) ($config['password_hash'] ?? '') !== '';

        return [
            'enabled' => (bool) ($config['enabled'] ?? false),
            'passwordSet' => $passwordSet,
            'armed' => self::isArmed($config),
            'sessionMinutes' => (int) ($config['session_minutes'] ?? 720),
            'loginUrl' => self::basePath() . '/extensions/password/login.php',
            'publicPaths' => self::publicPaths($config),
            'refusedPaths' => self::refusedPaths($config),
        ];
    }

    // ── URLs ───────────────────────────────────────────────────────────────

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
     * (panel/css/admin.css is the source of truth: E1 type ladder with a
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
        $e = static fn(string $s): string => htmlspecialchars($s, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8');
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

    /**
     * House-style log line. The core autoloader always provides gestalt\Log
     * in the contexts this extension runs in.
     *
     * @param string $level
     * @param string $message
     * @param array<string, mixed>|null $context
     * @return void
     */
    public static function log(string $level, string $message, ?array $context = null): void
    {
        if (!class_exists('\gestalt\Log')) {
            return;
        }

        $message = '[Password] ' . $message;
        $context = $context ?? [];

        switch ($level) {
            case 'debug':
                \gestalt\Log::debug($message, $context);
                break;
            case 'warning':
                \gestalt\Log::warning($message, $context);
                break;
            case 'error':
                \gestalt\Log::error($message, $context);
                break;
            case 'critical':
                \gestalt\Log::critical($message, $context);
                break;
            default:
                \gestalt\Log::info($message, $context);
        }
    }
}
