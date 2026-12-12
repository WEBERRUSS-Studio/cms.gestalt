<?php

declare(strict_types=1);

namespace PasswordGate;

/**
 * password — gate decision engine (GODFILE-20).
 *
 * The decision domain of the gate engine: the pure decision (evaluate),
 * the session stamp, the endpoint exemption list, the per-request
 * enforce() and the settings summary. Split out of Gate (948 lines)
 * verbatim — the declared rewrites are the complete change set: the
 * constants resolve through the Gate facade, the config accessor through
 * GateState, the rendering helpers through GateView.
 */
final class GateGuard
{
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

        $bag = $session[Gate::SESSION_KEY] ?? null;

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
        $raw = $config[Gate::PUBLIC_PATHS_KEY] ?? [];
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

        $config = GateState::config();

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
        echo GateView::challengeHtml(
            $config,
            isset($_GET[Gate::ERROR_FLAG]),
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

        $_SESSION[Gate::SESSION_KEY] = [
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
        if (session_status() === \PHP_SESSION_ACTIVE && isset($_SESSION[Gate::SESSION_KEY])) {
            unset($_SESSION[Gate::SESSION_KEY]);
        }
    }

    /**
     * Panel/API summary for the settings page.
     *
     * @return array<string, mixed>
     */
    public static function status(): array
    {
        $config = GateState::config();
        $passwordSet = (string) ($config['password_hash'] ?? '') !== '';

        return [
            'enabled' => (bool) ($config['enabled'] ?? false),
            'passwordSet' => $passwordSet,
            'armed' => self::isArmed($config),
            'sessionMinutes' => (int) ($config['session_minutes'] ?? 720),
            'loginUrl' => GateView::basePath() . '/extensions/password/login.php',
            'publicPaths' => self::publicPaths($config),
            'refusedPaths' => self::refusedPaths($config),
        ];
    }
}
