<?php

declare(strict_types=1);

namespace PasswordGate;

/**
 * password — gate engine facade (GODFILE-20).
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
 *
 * The engine lives in three domain classes (GODFILE-20 split, one class per
 * file): GateState — boot wiring, the config accessor + persisted state; GateGuard — the decision,
 * the exemption list and enforce(); GateView — URLs + the challenge page.
 * This facade keeps the public API: every method delegates, every constant
 * stays here, so all call sites (and the mirrored tests) are unchanged.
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

    /**
     * Wire the engine to this installation. Idempotent.
     *
     * @return void
     */
    public static function boot(string $extensionDir): void
    {
        GateState::boot($extensionDir);
    }

    /**
     * Clear every memo. Tests only.
     *
     * @return void
     */
    public static function reset(): void
    {
        GateState::reset();
    }

    /**
     * Replace the merged config wholesale. Tests only.
     *
     * @return void
     */
    public static function useConfigForTests(?array $config): void
    {
        GateState::useConfigForTests($config);
    }

    /**
     * The merged config (defaults < committed < runtime < site).
     *
     * @return array
     */
    public static function config(): array
    {
        return GateState::config();
    }

    /**
     * The committed config.json (backwards compatibility).
     *
     * @return array
     */
    public static function fileConfig(): array
    {
        return GateState::fileConfig();
    }

    /**
     * The machine-local persisted state.
     *
     * @return array
     */
    public static function runtimeConfig(): array
    {
        return GateState::runtimeConfig();
    }

    /**
     * Persist the settings as machine-local state.
     *
     * @return array
     */
    public static function saveConfig(array $settings): array
    {
        return GateState::saveConfig($settings);
    }

    /**
     * Apply a settings form submission.
     *
     * @return array
     */
    public static function updateConfig(array $raw): array
    {
        return GateState::updateConfig($raw);
    }

    /**
     * Armed = switched on AND a password is actually set.
     *
     * @return bool
     */
    public static function isArmed(array $config): bool
    {
        return GateGuard::isArmed($config);
    }

    /**
     * The one pure decision of this extension.
     *
     * @return string
     */
    public static function evaluate(array $config, array $session): string
    {
        return GateGuard::evaluate($config, $session);
    }

    /**
     * Has the visitor of THIS request passed the gate?
     *
     * @return bool
     */
    public static function sessionAuthed(array $config): bool
    {
        return GateGuard::sessionAuthed($config);
    }

    /**
     * The endpoint this request executes, extension-relative.
     *
     * @return string
     */
    public static function entryPath(): string
    {
        return GateGuard::entryPath();
    }

    /**
     * The validated exemption list.
     *
     * @return array
     */
    public static function publicPaths(array $config): array
    {
        return GateGuard::publicPaths($config);
    }

    /**
     * The entries the gate refuses to honour.
     *
     * @return array
     */
    public static function refusedPaths(array $config): array
    {
        return GateGuard::refusedPaths($config);
    }

    /**
     * Is this endpoint named in the exemption list?
     *
     * @return bool
     */
    public static function isPublicPath(array $config, string $endpoint): bool
    {
        return GateGuard::isPublicPath($config, $endpoint);
    }

    /**
     * The per-request entry point: 401 challenge or pass through.
     *
     * @return void
     */
    public static function enforce(): void
    {
        GateGuard::enforce();
    }

    /**
     * Stamp the passed gate into the session.
     *
     * @return void
     */
    public static function markAuthenticated(array $config): void
    {
        GateGuard::markAuthenticated($config);
    }

    /**
     * Drop the gate from the session (logout.php).
     *
     * @return void
     */
    public static function invalidate(): void
    {
        GateGuard::invalidate();
    }

    /**
     * Panel/API summary for the settings page.
     *
     * @return array
     */
    public static function status(): array
    {
        return GateGuard::status();
    }

    /**
     * The site's base path.
     *
     * @return string
     */
    public static function basePath(): string
    {
        return GateView::basePath();
    }

    /**
     * The login form action, client-side RELATIVE (proxy-proof).
     *
     * @return string
     */
    public static function loginAction(): string
    {
        return GateView::loginAction();
    }

    /**
     * The standalone 401 challenge page.
     *
     * @return string
     */
    public static function challengeHtml(array $config, bool $error, string $csrf = ''): string
    {
        return GateView::challengeHtml($config, $error, $csrf);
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
