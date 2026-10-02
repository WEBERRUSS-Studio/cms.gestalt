<?php

declare(strict_types=1);

/**
 * PHPUnit Bootstrap für gestalt-Tests.
 *
 * Definiert Konstanten und lädt den Autoloader, bevor Tests ausgefuhrt werden.
 */

// Composer Autoloader (für PHPUnit)
if (file_exists(__DIR__ . '/../vendor/autoload.php')) {
    require_once __DIR__ . '/../vendor/autoload.php';
}

// Define base path for tests
if (!defined('BASE_PATH')) {
    define('BASE_PATH', dirname(__DIR__));
}
if (!defined('CONTENT_DIR')) {
    define('CONTENT_DIR', BASE_PATH . '/content');
}
if (!defined('SITE_DIR')) {
    define('SITE_DIR', BASE_PATH . '/site');
}
if (!defined('PANEL_DIR')) {
    define('PANEL_DIR', BASE_PATH . '/panel');
}
if (!defined('UPLOADS_DIR')) {
    define('UPLOADS_DIR', BASE_PATH . '/uploads');
}
if (!defined('MEDIA_DIR')) {
    define('MEDIA_DIR', BASE_PATH . '/media');
}
if (!defined('CONTENT_COLLECTIONS_DIR')) {
    define('CONTENT_COLLECTIONS_DIR', CONTENT_DIR . '/collections');
}
if (!defined('CONTENT_TRASH_DIR')) {
    define('CONTENT_TRASH_DIR', CONTENT_DIR . '/trash');
}
if (!defined('CONTENT_REVISIONS_DIR')) {
    define('CONTENT_REVISIONS_DIR', CONTENT_DIR . '/revisions');
}
if (!defined('SITE_TEMPLATES_DIR')) {
    define('SITE_TEMPLATES_DIR', SITE_DIR . '/templates');
}
if (!defined('SITE_COMPONENTS_DIR')) {
    define('SITE_COMPONENTS_DIR', SITE_DIR . '/components');
}

// Load gestalt autoloader (handles lowercase filenames with PSR-4 namespaces)
require_once BASE_PATH . '/core/autoloader.php';

// Load core helpers to make config() and other utility functions available in tests
require_once BASE_PATH . '/core/helpers.php';

// Reduce Argon2id cost for faster test execution (defaults: 65536KB, 4 iterations, 1 thread)
// This only affects tests that use Auth::hash() or password_hash(PASSWORD_ARGON2ID)
if (!defined('PASSWORD_ARGON2ID_MEMORY_COST')) {
    define('PASSWORD_ARGON2ID_MEMORY_COST', 2048);  // 2MB instead of 64MB
}
if (!defined('PASSWORD_ARGON2ID_TIME_COST')) {
    define('PASSWORD_ARGON2ID_TIME_COST', 1);  // 1 iteration instead of 4
}
if (!defined('PASSWORD_ARGON2ID_THREADS')) {
    define('PASSWORD_ARGON2ID_THREADS', 1);
}

// Test classes are loaded via composer autoload-dev (PSR-4: gestalt\tests\ -> tests/)
// with StudlyCaps filenames matching class names for PHPUnit 10 compatibility.

// ── Globale Sicherung von site/config.php ────────────────────────────────
// Einzelne Tests (Auth, Users, Site-Settings) schreiben die echte Config und
// haben ihre Restores in der Vergangenheit mehrfach verloren (Admin-Hash
// überschrieben, Suite-Abbrüche). Die Suite sichert die Datei deshalb hier
// zentral und stellt sie am Prozessende byte-identisch wieder her — egal,
// was einzelne Tests tun oder ob sie crashen.
(function (): void {
    $configFile = SITE_DIR . '/config.php';
    if (!is_file($configFile)) {
        return;
    }

    $original = file_get_contents($configFile);
    if ($original === false) {
        fwrite(STDERR, "WARNUNG: site/config.php konnte nicht gesichert werden — Tests laufen ohne Config-Schutz.\n");
        return;
    }

    register_shutdown_function(function () use ($configFile, $original): void {
        $current = is_file($configFile) ? file_get_contents($configFile) : false;
        if ($current === $original) {
            return; // unverändert — nichts zu tun
        }
        // Direktes Überschreiben statt unlink+write: Tests können die Datei
        // web-user-owned hinterlassen haben; Verzeichnis-Schreibrecht genügt.
        if (@file_put_contents($configFile, $original) === false) {
            @unlink($configFile);
            if (file_put_contents($configFile, $original) === false) {
                fwrite(STDERR, "FEHLER: site/config.php konnte nach dem Testlauf nicht wiederhergestellt werden!\n");
                return;
            }
        }
        fwrite(STDERR, "Hinweis: site/config.php wurde von Tests verändert und automatisch wiederhergestellt.\n");
    });
})();
