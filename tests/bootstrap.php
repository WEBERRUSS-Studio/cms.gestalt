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
if (!defined('TESTS_DIR')) {
    define('TESTS_DIR', __DIR__);
}

// ── Content runs in a scratch copy ───────────────────────────────────────
// The suite writes content: revisions for saved entries, trash for deleted
// ones, api_tokens.json for token tests. Measured before this guard: one plain
// `phpunit` run left four revision files in the real content/ (fixture slugs
// blocked-target and new-slug, plus two e9-globals collections). In a repo that
// versions its content (weberruss.studio/www/content) that residue is a diff;
// here it pollutes the demo tree and hides behind the ignored /content/.
//
// CONTENT_DIR therefore points at a fresh copy of content/ under tests/tmp/,
// rebuilt at every run: tests read the real content as it was when the run
// started, and every write lands in the copy. Derived directories follow
// automatically because they are defined from CONTENT_DIR below.
// Set TESTS_KEEP_TMP=1 to keep the scratch tree for inspection.
(function (): void {
    $real = BASE_PATH . '/content';
    $scratch = TESTS_DIR . '/tmp/content';

    $remove = static function (string $dir): void {
        if (!is_dir($dir)) {
            return;
        }
        $items = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($items as $item) {
            $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }
        @rmdir($dir);
    };

    $copy = null;
    $copy = static function (string $from, string $to) use (&$copy): void {
        if (!is_dir($from)) {
            return;
        }
        if (!is_dir($to) && !@mkdir($to, 0777, true) && !is_dir($to)) {
            fwrite(STDERR, "FEHLER: Test-Scratch {$to} konnte nicht angelegt werden — Tests laufen gegen den echten Content-Baum.\n");
            return;
        }
        $entries = scandir($from);
        if ($entries === false) {
            return;
        }
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $source = $from . '/' . $entry;
            $target = $to . '/' . $entry;
            if (is_dir($source)) {
                $copy($source, $target);
            } else {
                @copy($source, $target);
            }
        }
    };

    $remove($scratch);
    $copy($real, $scratch);

    define('CONTENT_DIR', $scratch);

    // C14: the runtime cache gets the same isolation as content/ and site/config.php. A cache
    // key names a collection and a file, never their root ('entry:cases:ryoku.md:en'), so a suite
    // that shared the live BASE_PATH/.cache wrote fixture entries - and fixture entry-lists
    // carrying absolute tests/tmp/... directories - into the store the live site reads. Measured
    // consequence there: frontpage cards rendered without copy and with an empty cover file name.
    // The suite cache lives under tests/tmp/ and is removed with the run.
    $cacheScratch = TESTS_DIR . '/tmp/.cache';
    define('CACHE_DIR', $cacheScratch);
    $remove($cacheScratch);

    // QUALITY-105 (issue #557, ONB-FS-7): tests/tmp/ is suite scratch — the
    // run starts clean. Measured on the campaign checkout: 173 entries, 160
    // of them fixture residue (bp-*.json, cli-structure-*, release-artifact-
    // *) that no teardown ever removed; re-measured while pinning, ONE green
    // StructureCommandTest run added 28 more — growth is not crash-only.
    // Per-test tearDown was not chosen: a killed run never reaches one, and
    // the loose-scratch writers keep arriving — the rule lands once here.
    // Unconditional, TESTS_KEEP_TMP aside: the flag keeps THIS run's content
    // scratch for inspection, not the previous runs' garbage. The three
    // homes below are the infrastructure this bootstrap itself manages —
    // content/.cache were just rebuilt, tmp/site holds the site-config
    // isolation (SITE_CONFIG_FILE, managed/trust flags) rebuilt per run.
    $tmpRoot = TESTS_DIR . '/tmp';
    foreach (scandir($tmpRoot) ?: [] as $entry) {
        if ($entry === '.' || $entry === '..'
            || in_array($entry, ['content', '.cache', 'site'], true)) {
            continue;
        }
        $path = $tmpRoot . '/' . $entry;
        is_dir($path) ? $remove($path) : @unlink($path);
    }

    // Forked children inherit this shutdown handler (CacheTest forks eight of
    // them). A child must not tear down the tree its parent is still reading —
    // and eight siblings deleting the same directories raced each other into an
    // uncaught RecursiveDirectoryIterator failure, which exited the child 255.
    $ownerPid = getmypid();

    register_shutdown_function(function () use ($scratch, $cacheScratch, $remove, $ownerPid): void {
        if (getmypid() !== $ownerPid) {
            return;
        }
        if (getenv('TESTS_KEEP_TMP')) {
            fwrite(STDERR, "Hinweis: Test-Content-Scratch bleibt erhalten unter {$scratch} (TESTS_KEEP_TMP).\n");
            return;
        }
        try {
            $remove($scratch);
            $remove($cacheScratch);
        } catch (\Throwable $error) {
            fwrite(STDERR, "Hinweis: Test-Content-Scratch {$scratch} konnte nicht vollstaendig entfernt werden: {$error->getMessage()}\n");
        }
    });
})();
if (!defined('SITE_DIR')) {
    define('SITE_DIR', BASE_PATH . '/site');
}
if (!defined('SITE_MANAGED_FILE')) {
    // Decision 0060: the managed-mode flag gets the same scratch isolation as
   // the site config (the isolation pattern) — the suite never reads or
    // writes the real installation state. Every run starts with the flag
    // absent: a leftover from an interrupted run would silently turn the mode
    // on for the next one.
    define('SITE_MANAGED_FILE', TESTS_DIR . '/tmp/site/managed.php');
    if (is_file(SITE_MANAGED_FILE)) {
        @unlink(SITE_MANAGED_FILE);
    }
}
if (!defined('SITE_UPDATE_TRUST_FILE')) {
    // Decision 0064: the operator trust anchor gets the same scratch isolation
    // as the managed flag — the suite never reads or writes the real anchor.
    define('SITE_UPDATE_TRUST_FILE', TESTS_DIR . '/tmp/site/update-trust.php');
    if (is_file(SITE_UPDATE_TRUST_FILE)) {
        @unlink(SITE_UPDATE_TRUST_FILE);
    }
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

// ── The site config runs in a scratch copy ─────────────────────────────
// site/config.php holds the login credentials of this installation. Auth read it
// at a path fixed to core/security/, so testing Auth meant overwriting that file
// and restoring it afterwards — and an interrupted Auth run destroyed a live
// admin account (weberruss.studio, 2026-10-03). Restoring heals
// the result, not the cause: a SIGKILL skips the process end, and the next run
// then treats the leftover test file as the "original" and destroys the last copy.
//
// SITE_CONFIG_FILE therefore points at tests/tmp/site/config.php, a copy of the
// real file rebuilt at every run: tests read the config as it was when the run
// started, every write lands in the copy, and the real file is never a target.
// Set TESTS_KEEP_TMP=1 to keep the scratch copy for inspection.
(function (): void {
    $real = SITE_DIR . '/config.php';
    $scratch = TESTS_DIR . '/tmp/site/config.php';
    $marker = \gestalt\tests\Support\SiteConfigFixture::MARKER_PREFIX;

    if (is_file($real) && str_contains((string) file_get_contents($real), $marker)) {
        fwrite(STDERR, "FEHLER: {$real} ist ein Test-Artefakt — die echte Site-Config wurde schon einmal überschrieben.\n");
        fwrite(STDERR, "        Wiederherstellen aus einer Sicherung (bin/backup.sh sichert site/config.php), dann erneut testen.\n");
    }

    if (!@mkdir(dirname($scratch), 0777, true) && !is_dir(dirname($scratch))) {
        define('SITE_CONFIG_FILE', $real);
        fwrite(STDERR, "FEHLER: Test-Scratch " . dirname($scratch) . " konnte nicht angelegt werden — Tests laufen gegen die echte site/config.php.\n");
        return;
    }

    if (is_file($real)) {
        @copy($real, $scratch);
    }

    // DES-06: the test run gets the fresh-install config SHAPE. The starter
    // design package (extensions/default-design, shipped default_activated)
    // resolves presentation only while its slug sits on the trust list, and
    // the render/export child processes read this scratch file per process
    // — exactly as a production install reads the site/config.php copied
    // from config.example.php. The list comes from the shipped example,
    // never a core or test constant; a config that already carries the key
    // keeps its own value, so "an installation that trusts nothing" stays
    // testable. Inline, not a Support class: the composer autoload map on
    // this host resolves Support classes to another checkout's copy.
    // A checkout without a real site/config.php (CI, any fresh clone) gets
    // the scratch file itself — a test installation made from the example
    // always HAS a config, and render doors that read the trust list per
    // process need one to read. Everything else stays a core default.
    $example = is_file(SITE_DIR . '/config.example.php') ? (array) require SITE_DIR . '/config.example.php' : [];
    $verified = $example['extensions']['verified'] ?? [];
    $scratchConfig = is_file($scratch) ? (array) require $scratch : null;
    if ($verified !== [] && ($scratchConfig === null || ($scratchConfig['extensions']['verified'] ?? null) === null)) {
        $scratchConfig = $scratchConfig ?? [];
        $scratchConfig['extensions']['verified'] = $verified;
        @file_put_contents($scratch, "<?php\n\nreturn " . var_export($scratchConfig, true) . ";\n");
    }

    define('SITE_CONFIG_FILE', $scratch);

    // Same rule as the content scratch: a shutdown handler belongs to the process
    // that registered it, never to a forked child.
    $ownerPid = getmypid();

    register_shutdown_function(function () use ($scratch, $ownerPid): void {
        if (getmypid() !== $ownerPid) {
            return;
        }
        if (getenv('TESTS_KEEP_TMP')) {
            fwrite(STDERR, "Hinweis: Test-Site-Config-Scratch bleibt erhalten unter {$scratch} (TESTS_KEEP_TMP).\n");
            return;
        }
        @unlink($scratch);
        @rmdir(dirname($scratch));
    });
})();

// Load gestalt autoloader (handles lowercase filenames with PSR-4 namespaces)
require_once BASE_PATH . '/core/autoloader.php';

// Load core helpers to make config() and other utility functions available in tests
require_once BASE_PATH . '/core/helpers.php';

// The CMS version is a load-time constant in production (index.php, api/bootstrap.php),
// and Extension::isCompatible() carries a fallback branch for the case where it is not
// defined. Defining it here puts the whole suite on the production path. Measured
// 2026-11-26: without this, the compatibility gate ran only inside the one test that
// required core/version.php for itself — so a fixture whose gestalt_min_version
// exceeded the core passed or failed depending on which class PHPUnit visited first.
require_once BASE_PATH . '/core/version.php';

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

// ── Letzte Sicherung der echten site/config.php ──────────────────────
// Die Suite schreibt die echte Config nicht mehr: SITE_CONFIG_FILE zeigt auf den
// Kratzbaum oben. Dieser Guard ist die Restversicherung fuer den Fall, dass ein
// Test die Konstante umgeht (handgebauter Pfad) — er heilt das Ergebnis und ist
// kein Ersatz fuer die Isolation, weil ein SIGKILL das Prozessende ueberspringt.
// Gefunden am 2026-10-03: ein abgebrochener Auth-Lauf hatte in weberruss.studio
// die echte Config mit dem Admin-Hash ersetzt.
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

    // Ein Test-Artefakt ist kein Original: es wiederherzustellen wuerde den
    // Schaden nur zementieren (genau so ist der zweite Lauf ueber den ersten
    // druebergelaufen). Der Start-Check oben hat bereits gemeldet.
    if (str_contains($original, \gestalt\tests\Support\SiteConfigFixture::MARKER_PREFIX)) {
        return;
    }

    $ownerPid = getmypid();

    register_shutdown_function(function () use ($configFile, $original, $ownerPid): void {
        if (getmypid() !== $ownerPid) {
            return; // Shutdown-Handler gehoeren dem Prozess, der sie registriert hat
        }
        $current = is_file($configFile) ? file_get_contents($configFile) : false;
        if ($current === $original) {
            return; // unveraendert — nichts zu tun
        }
        // Direktes Ueberschreiben statt unlink+write: Tests koennen die Datei
        // web-user-owned hinterlassen haben; Verzeichnis-Schreibrecht genuegt.
        if (@file_put_contents($configFile, $original) === false) {
            @unlink($configFile);
            if (file_put_contents($configFile, $original) === false) {
                fwrite(STDERR, "FEHLER: site/config.php konnte nach dem Testlauf nicht wiederhergestellt werden!\n");
                return;
            }
        }
       fwrite(STDERR, "FEHLER: ein Test hat die echte site/config.php geschrieben, obwohl SITE_CONFIG_FILE auf den Kratzbaum zeigt — dieser Pfad ist ein Bug. Datei wurde zurueckgesetzt.\n");
    });
})();
