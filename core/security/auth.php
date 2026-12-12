<?php

declare(strict_types=1);

namespace gestalt;

// Some PHP builds (e.g. Alpine/libc-musl) omit PHP_SESSION_DESTROYED.
if (!defined('PHP_SESSION_DESTROYED')) {
    define('PHP_SESSION_DESTROYED', 2);
}

// Runtime defaults for the tunable limits used below. Any bootstrap that
// defines these constants first keeps its values (guarded, no override).
if (!defined('SESSION_SAMESITE')) {
    define('SESSION_SAMESITE', 'Lax');
}
if (!defined('SESSION_IDLE_TIMEOUT')) {
    define('SESSION_IDLE_TIMEOUT', 1800); // 30 minutes
}
if (!defined('SESSION_ABSOLUTE_TIMEOUT')) {
    define('SESSION_ABSOLUTE_TIMEOUT', 86400); // 24 hours
}
if (!defined('PASSWORD_MAX_AGE')) {
    define('PASSWORD_MAX_AGE', 90); // 90 days
}
if (!defined('PASSWORD_MIN_LENGTH')) {
    define('PASSWORD_MIN_LENGTH', 8);
}

/**
 * gestalt - Authentication
 *
 * Session-based authentication system.
 */

class Auth
{
    // The four concerns live in traits (GODFILE-12): the session lifecycle,
    // the login-miss credentials cost, the permissions/checks gates and the
    // password lifecycle. Zero substitution — the trait's self:: calls
    // (configFile(), the static caches) resolve against this class, and the
    // public surface never moves. What stays is the facade: the config address
    // (Decision 0016) and the two per-request caches.
    use AuthSession;
    use AuthCredentials;
    use AuthPermissions;
    use AuthPasswords;

    protected static ?array $user = null;

    /**
     * Per-request cache for API token resolution: ['token' => ?ApiToken].
     * null = not resolved yet for this request.
     */
    protected static ?array $apiTokenCache = null;

    /**
     * The one address of the local site configuration.
     *
     * Production resolves it from SITE_CONFIG_FILE, which every entry point
     * defines next to SITE_DIR. The constant exists because the test suite runs
     * against a scratch copy (tests/bootstrap.php): Auth used to read the config
     * at a path fixed to core/security/, so the only way to test it was to
     * overwrite the file that carries the real login credentials — and an
     * interrupted Auth run destroyed a live admin account (Decision 0016).
     *
     * Same resolution as site_config_file() in core/helpers.php, kept here so
     * Auth never depends on the helpers being loaded.
     */
    public static function configFile(): string
    {
        if (defined('SITE_CONFIG_FILE')) {
            return SITE_CONFIG_FILE;
        }
        if (defined('SITE_DIR')) {
            return SITE_DIR . '/config.php';
        }
        return __DIR__ . '/../../site/config.php';
    }
    


}
