<?php

declare(strict_types=1);

use gestalt\Application;
use gestalt\Cache;
use gestalt\Events;
use gestalt\Html;
use gestalt\Locale;
use gestalt\Log;
use gestalt\Extension;
use gestalt\ExtensionManager;
use gestalt\Renderer;
use gestalt\Translator;
use gestalt\Updater;

/**
 * gestalt - Helper Functions
 *
 * Global helper functions for gestalt.
 */

if (!function_exists('component')) {
    function component(string $name, array $data = [], bool $return = true): string|false
    {
        static $renderer;

        if (!$renderer) {
            $renderer = new Renderer();
        }

        $scope = Renderer::getScope();
        foreach ($data as $k => $v) {
            $scope[$k] = $v;
        }

        return $renderer->component($name, $scope, $return);
    }
}

/**
 * Generate a root-relative URL with the correct base path prefix.
 * url('/style.css') → '/00_essay/style.css'  (when running in a subdirectory)
 * url('/style.css') → '/style.css'            (when running at root)
 */
if (!function_exists('url')) {
    function url(string $path = ''): string
    {
        $base = defined('BASE_URL') ? BASE_URL : '';
        $path = '/' . ltrim($path, '/');
        // Bereits voll qualifizierte Pfade (z. B. vom Panel gespeicherte
        // Upload-URLs) nicht doppelt präfixen: /base/x → /base/x, nicht /base/base/x
        if ($base !== '' && ($path === $base || str_starts_with($path, $base . '/'))) {
            return $path;
        }
        return $base . $path;
    }
}

if (!function_exists('hasBlocks')) {
    /**
     * Whether a blocks field actually contains blocks.
     *
     * The panel stores an empty block editor as the string "[]", which is
     * truthy — templates must not let it suppress the markdown content.
     */
    function hasBlocks(mixed $blocks): bool
    {
        if (is_array($blocks)) {
            return $blocks !== [];
        }
        if (!is_string($blocks) || trim($blocks) === '') {
            return false;
        }
        $decoded = json_decode($blocks, true);
        return is_array($decoded) && $decoded !== [];
    }
}

if (!function_exists('portableUploadPaths')) {
    /**
     * Make stored upload references portable: strip the installation-specific
     * BASE_URL prefix from /uploads/ paths so content survives moving the
     * site to another base path. Works recursively on arrays and inside
     * JSON strings (blocks), since the prefix is a plain substring.
     */
    function portableUploadPaths(mixed $value): mixed
    {
        $base = defined('BASE_URL') ? BASE_URL : '';
        if ($base === '') {
            return $value;
        }
        if (is_array($value)) {
            return array_map('portableUploadPaths', $value);
        }
        if (is_string($value)) {
            return str_replace($base . '/uploads/', '/uploads/', $value);
        }
        return $value;
    }
}

if (!function_exists('app')) {
    /**
     * Get the application container instance.
     *
     * @return Application
     */
    function app(): Application
    {
        return Application::instance();
    }
}

if (!function_exists('config')) {
    /**
     * Retrieve a configuration value using dot notation.
     *
     * @param string $key Config key (e.g. "site.title").
     * @param mixed $default Default value if key is missing.
     * @return mixed
     */
    function config(string $key = '', mixed $default = null): mixed
    {
        return app()->config($key, $default);
    }
}

// NOTE: this helper used to be called log() — impossible: PHP ships a
// builtin log(float) math function, so function_exists('log') is always
// true and the helper below was never defined (extensions that called
// log('info', …) hit the math function with a TypeError).
if (!function_exists('logger')) {
    /**
     * Write a log entry at the specified severity level.
     *
     * @param string $level One of: debug, info, warning, error, critical.
     * @param string $message The log message.
     * @param array<string, mixed> $context Optional contextual data.
     */
    function logger(string $level, string $message, array $context = []): void
    {
        // Exactly the levels Log implements (ARCH-01 finding 1): the old
        // list promised eight, Log answers five — logger('notice') was a
        // runtime fatal. LoggerLevelContractTest pins the set in both
        // directions, so neither half drifts alone again.
        $allowedLevels = ['debug', 'info', 'warning', 'error', 'critical'];
        $level = strtolower($level);
        if (!in_array($level, $allowedLevels, true)) {
            $level = 'error'; // Default to error for unknown levels
        }
        Log::$level($message, $context);
    }
}

if (!function_exists('event')) {
    /**
     * Dispatch an event.
     *
     * @param string $name Event name.
     * @param mixed $data Optional data to pass to listeners.
     * @return mixed
     */
    function event(string $name, mixed $data = null): mixed
    {
        return Events::dispatch($name, $data);
    }
}

if (!function_exists('e')) {
    /**
     * Escape a string for HTML output.
     *
     * @param string|null $value
     * @return string
     */
    function e(?string $value): string
    {
        return Html::e($value);
    }
}

if (!function_exists('asset')) {
    /**
     * Generate a URL for a static asset.
     *
     * @param string $path Relative asset path.
     * @return string
     */
    function asset(string $path = ''): string
    {
        return url($path);
    }
}

/**
 * Global helper: get the cache singleton instance.
 *
 * @return Cache
 */
if (!function_exists('cache')) {
    function cache(): Cache
    {
        return Cache::instance();
    }
}

/**
 * Check if caching is enabled in site configuration.
 *
 * @return bool True if caching is enabled.
 */
if (!function_exists('cache_enabled')) {
    function cache_enabled(): bool
    {
        static $enabled = null;
        if ($enabled === null) {
            $enabled = config('cache.enabled', true);
        }
        return $enabled;
    }
}

if (!function_exists('extension')) {
    /**
     * Get a extension instance by slug or the extension manager.
     *
     * @param string|null $slug Extension slug. If null, returns the extension manager.
     * @return Extension|ExtensionManager|null
     */
    function extension(?string $slug = null): Extension|ExtensionManager|null
    {
        $manager = ExtensionManager::instance();
        if ($slug === null) {
            return $manager;
        }
        return $manager->get($slug);
    }
}

if (!function_exists('cms_version')) {
    /**
     * Get the current CMS version string.
     *
     * @param string|null $key 'version', 'code', or 'date'. Null returns version string.
     * @return string|int|null
     */
    function cms_version(?string $key = null): string|int|null
    {
        return match($key) {
            'code' => defined('GESTALT_VERSION_CODE') ? GESTALT_VERSION_CODE : null,
            'date' => defined('CMS_RELEASE_DATE') ? CMS_RELEASE_DATE : null,
            default => defined('GESTALT_VERSION') ? GESTALT_VERSION : null,
        };
    }
}

if (!function_exists('extension_manager')) {
    /**
     * Get the extension manager singleton.
     *
     * @return ExtensionManager
     */
    function extension_manager(): ExtensionManager
    {
        return ExtensionManager::instance();
    }
}

if (!function_exists('__')) {
    /**
     * Translate a string using the Translator.
     *
     * @param string $key The translation key.
     * @param array $params Optional placeholder substitution parameters.
     * @param string|null $locale Optional locale override.
     * @return string The translated string.
     */
    function __(string $key, array $params = [], ?string $locale = null): string
    {
        return Translator::translate($key, $params, $locale);
    }
}

if (!function_exists('_e')) {
    /**
     * Echo a translated string.
     *
     * @param string $key The translation key.
     * @param array $params Optional placeholder substitution parameters.
     * @param string|null $locale Optional locale override.
     */
    function _e(string $key, array $params = [], ?string $locale = null): void
    {
        echo Translator::translate($key, $params, $locale);
    }
}

if (!function_exists('formatDate')) {
    /**
     * Format a date string in a locale-aware manner.
     *
     * Uses IntlDateFormatter when the intl extension is available,
     * falls back to strftime with locale setting.
     *
     * @param string $date The date string to format.
     * @param string $format Format style: 'long' (default) or 'medium'.
     * @return string The formatted date string.
     */
    function formatDate(string $date, string $format = 'long'): string
    {
        $timestamp = strtotime($date);
        if ($timestamp === false) {
            return $date;
        }

        $locale = Locale::current();

        if (extension_loaded('intl')) {
            $formatter = new \IntlDateFormatter(
                $locale,
                $format === 'long' ? \IntlDateFormatter::LONG : \IntlDateFormatter::MEDIUM,
                \IntlDateFormatter::NONE
            );
            $result = $formatter->format($timestamp);
            return $result !== false ? $result : $date;
        }

        // Fallback when intl is not available (e.g. Alpine without ICU):
        // self-contained month names — setlocale/strftime localize nothing
        // on musl and strftime is deprecated since PHP 8.1.
        $months = [
            'de' => ['Januar', 'Februar', 'März', 'April', 'Mai', 'Juni',
                     'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'],
            'en' => ['January', 'February', 'March', 'April', 'May', 'June',
                     'July', 'August', 'September', 'October', 'November', 'December'],
        ];
        $lang = substr($locale, 0, 2);
        $day = (int) date('j', $timestamp);
        $monthIndex = (int) date('n', $timestamp) - 1;
        $year = date('Y', $timestamp);

        if ($lang === 'de') {
            if ($format === 'medium') {
                return date('d.m.Y', $timestamp);
            }
            return $day . '. ' . $months['de'][$monthIndex] . ' ' . $year;
        }

        $monthName = $months[$lang][$monthIndex] ?? $months['en'][$monthIndex];
        if ($format === 'medium') {
            return substr($monthName, 0, 3) . ' ' . $day . ', ' . $year;
        }
        return $monthName . ' ' . $day . ', ' . $year;
    }
}

if (!function_exists('atomicFilePutContents')) {
    /**
     * Atomically write data to a file using a temp file and rename.
     *
     * Writes to a temporary file in the same directory, then atomically
     * renames it to the target filename to prevent partial writes.
     * There is deliberately no lock flag: a lock taken on the temporary file
     * this function is about to rename excludes nobody - no other process ever
     * opens that path, and rename() is not blocked by a lock on the destination.
     * A caller that must serialise a read-modify-write wraps it in
     * withContentWriteLock(); the rename here guarantees only that no partial
     * file is ever visible.
     *
     * @param string $filename The target file path.
     * @param string $data The data to write.
     * @return int|false Number of bytes written, or false on failure.
     */
    function atomicFilePutContents(string $filename, string $data): int|false
    {
        $dir = dirname($filename);
        if (!is_dir($dir)) {
            if (!mkdir($dir, 0755, true)) {
                return false;
            }
        }

        // Create temp file in the same directory for atomic rename.
        // @ Suppresses PHP 8.1+ warning about tempnam() outside system tmp.
        $tmpFile = @tempnam($dir, '.atomic_');
        if ($tmpFile === false) {
            return false;
        }

        $handle = @fopen($tmpFile, 'w');
        if ($handle === false) {
            @unlink($tmpFile);
            return false;
        }

        $bytes = @fwrite($handle, $data);
        if ($bytes === false) {
            fclose($handle);
            @unlink($tmpFile);
            return false;
        }

        fflush($handle);
        fclose($handle);

        // Atomic rename to target
        if (!@rename($tmpFile, $filename)) {
            // Fallback: try copying if rename fails (cross-filesystem)
            if (!@copy($tmpFile, $filename)) {
                        @unlink($tmpFile);
                        return false;
            }
            @unlink($tmpFile);
        }

        // tempnam() creates files with 0600 — set group-readable permissions
        // so that both the web process and the CLI user can read the file.
        @chmod($filename, 0664);

        return $bytes;
    }
}

if (!function_exists('parseBlockFields')) {
    /**
     * Read one content file's '=== field' blocks into a field array.
     *
     * The grammar Entry::parseContentFile() and Content::parseContentFile()
     * read. A writer that has to merge onto what is on disk needs those fields
     * without touching an object's already-loaded state, so the read lives here
     * once.
     *
     * @param string $raw The file contents.
     * @return array<string,string> Field name => trimmed value, names lowercased as on disk.
     */
    function parseBlockFields(string $raw): array
    {
        $fields = [];
        if (preg_match_all('/^===\s+(\w+)\s*\n(.*?)(?=\n*===\s+\w+|\z)/ms', $raw, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $name = strtolower($match[1]);
                if ($name !== '') {
                    $fields[$name] = trim($match[2]);
                }
            }
        }

        return $fields;
    }
}

if (!function_exists('encodeBlockFieldValue')) {
    /**
     * One field value as the block format stores it.
     *
     * Nested data (an array holding arrays or objects) becomes JSON, which is
     * what `Entry::toArray()` decodes back on read; a flat list of scalars stays
     * the comma-separated list the panel and the plain form fields produce. The
     * rule used to live in `Entry::encodeFieldValue()` while `Content` imploded
     * every array — see QUALITY-25 and `BlockFieldWriterTest`.
     *
     * @param mixed $value The field value.
     * @return string The value as it is written between the `===` markers.
     */
    function encodeBlockFieldValue(mixed $value): string
    {
        if (!is_array($value)) {
            return (string) $value;
        }

        foreach ($value as $item) {
            if (is_array($item) || is_object($item)) {
                return json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            }
        }

        return implode(', ', array_map(static fn($v) => is_scalar($v) ? (string) $v : '', $value));
    }
}

if (!function_exists('renderBlockFields')) {
    /**
     * Write a field array in the '=== field' block format that parseBlockFields()
     * reads back.
     *
     * The writer half of the grammar `parseBlockFields()` already unified. It had
     * two copies — `Entry::renderFields()` and `Content::renderFields()` — which
     * disagreed about arrays, and only the JSON half round-trips (QUALITY-25).
     * Both classes call this now; neither may keep an inline rule.
     *
     * @param array<string,mixed> $fields Field name => value.
     * @return string The block format, without the final newline.
     */
    function renderBlockFields(array $fields): string
    {
        $output = '';
        foreach ($fields as $key => $value) {
            $output .= '=== ' . $key . "\n" . encodeBlockFieldValue($value) . "\n\n";
        }

        return $output;
    }
}

if (!function_exists('withContentWriteLock')) {
    /**
     * Run $mutator while holding the one write lock of a content file.
     *
     * Same reasoning as withSiteConfigLock(): the lock is a sidecar, never the
     * content file itself, because the writers replace that file by rename() -
     * an flock() held on it moves out of the picture exactly when the lock
     * matters. The sidecar keeps the '*.md.lock' name a project's .gitignore
     * already carries.
     *
     * The whole read-modify-write belongs in here. A lock around only the write
     * serialises torn files, not concurrent edits - that narrower lock is what
     * let a second save revert the first writer's field (C55).
     *
     * @param string $targetFile The content file being written.
     * @param callable $mutator Runs under the lock; its return value is returned.
     * @return mixed Whatever the mutator returns (false = write failed).
     */
    function withContentWriteLock(string $targetFile, callable $mutator): mixed
    {
        $handle = @fopen($targetFile . '.lock', 'c');
        if ($handle === false) {
            // Unwriteable sidecar: proceed without serialisation rather than
            // refuse the save - named in the log, not silent.
            error_log('[gestalt] content write lock unavailable: ' . $targetFile . '.lock');
            return $mutator();
        }

        flock($handle, LOCK_EX);
        try {
            return $mutator();
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }
}

if (!function_exists('site_config_file')) {
    /**
     * The one address of the local site configuration.
     *
     * SITE_CONFIG_FILE is defined by every entry point that defines SITE_DIR,
     * and the test suite defines it as a scratch copy: a test must never write
     * the file that carries the real login credentials (Decision 0016). Every
     * reader and writer of the config goes through here — a hand-built
     * SITE_DIR/BASE_PATH . '/config.php' silently bypasses that scratch copy.
     *
     * Auth::configFile() repeats the same resolution so core/security never
     * depends on this file being loaded.
     */
    function site_config_file(): string
    {
        if (defined('SITE_CONFIG_FILE')) {
            return SITE_CONFIG_FILE;
        }
        if (defined('SITE_DIR')) {
            return SITE_DIR . '/config.php';
        }
        return __DIR__ . '/../site/config.php';
    }
}

if (!function_exists('withSiteConfigLock')) {
    /**
     * Run a read-modify-write of site/config.php under an exclusive lock.
     *
     * atomicFilePutContents() makes a single write safe, but the endpoints edit
     * the file as a document: include it, change one user, write the whole thing
     * back. Two overlapping requests therefore start from the same config, and
     * the later rename silently discards the other change — an account created
     * through the panel disappeared without any error being raised anywhere.
     *
     * The mutator receives the config by reference and returns whatever the
     * caller wants back; returning false means "nothing changed" and leaves the
     * file untouched.
     *
     * @param callable(array&):mixed $mutator    edits the config in place
     * @param string|null            $configFile override for tests; defaults to site_config_file()
     * @return mixed the mutator's return value, or false when nothing was written
     */
    function withSiteConfigLock(callable $mutator, ?string $configFile = null): mixed
    {
        if ($configFile === null) {
            $configFile = site_config_file();
        }

        if (!is_file($configFile)) {
            return false;
        }

        // A lock file next to the config, not the config itself: the writers
        // replace the latter by rename, which would move an flock() held on it
        // out of the picture exactly when the lock matters.
        $lockHandle = @fopen($configFile . '.lock', 'c');
        if ($lockHandle !== false) {
            flock($lockHandle, LOCK_EX);
        }

        try {
            // Another process may have renamed the file while this one waited,
            // so the cached stat has to go before the read.
            clearstatcache(true, $configFile);
            $config = include $configFile;
            if (!is_array($config)) {
                $config = [];
            }

            $result = $mutator($config);
            if ($result === false) {
                return false;
            }

            $php = "<?php\n\nreturn " . var_export($config, true) . ";\n";
            if (atomicFilePutContents($configFile, $php) === false) {
                return false;
            }

            return $result;
        } finally {
            if ($lockHandle !== false) {
                flock($lockHandle, LOCK_UN);
                fclose($lockHandle);
            }
        }
    }
}

if (!function_exists('updater')) {
    /**
     * Get the updater singleton.
     *
     * @return Updater
     */
    function updater(): Updater
    {
        return Updater::instance();
    }
}

// ========================
// JSON API Response Helpers
// ========================

if (!function_exists('jsonApiResponse')) {
    /**
     * Send a JSON API response with proper headers.
     *
     * @param mixed $data The data to encode as JSON.
     * @param int $statusCode HTTP status code.
     * @return never
     */
    function jsonApiResponse(mixed $data, int $statusCode = 200): never
    {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, proxy-revalidate');
        header('Pragma: no-cache');
        header('Expires: 0');

        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        exit;
    }
}

if (!function_exists('jsonApiSuccess')) {
    /**
     * Send a successful JSON API response.
     *
     * @param mixed $data Optional response data.
     * @param int $statusCode HTTP status code (default: 200).
     * @return never
     */
    function jsonApiSuccess(mixed $data = null, int $statusCode = 200): never
    {
        jsonApiResponse([
            'success' => true,
            'data' => $data,
        ], $statusCode);
    }
}

if (!function_exists('jsonApiError')) {
    /**
     * Send an error JSON API response.
     *
     * @param string $message Error message.
     * @param int $statusCode HTTP status code (default: 400).
     * @param array $errors Additional error details.
     * @return never
     */
    function jsonApiError(string $message, int $statusCode = 400, array $errors = [], array $fieldErrors = []): never
    {
        $payload = [
            'success' => false,
            'message' => $message,
            'errors' => $errors,
        ];
        // E34: a field-keyed map, present only when one exists - payloads stay
        // byte-identical for every caller that does not pass it.
        if ($fieldErrors !== []) {
            $payload['fieldErrors'] = $fieldErrors;
        }
        jsonApiResponse($payload, $statusCode);
    }
}

// ========================
// Input Validation Helpers
// ========================

if (!function_exists('normalizeFieldErrors')) {
    /**
     * Normalize a field-keyed error map to { field: [message, …] }.
     *
     * E34: one shape for every endpoint. Some producers store one message per field,
     * others a list; a client should never have to guess which one arrived.
     *
     * @param array<string, string|list<string>> $keyed
     * @return array<string, list<string>>
     */
    function normalizeFieldErrors(array $keyed): array
    {
        $out = [];
        foreach ($keyed as $field => $messages) {
            $out[$field] = is_array($messages)
                ? array_values(array_map('strval', $messages))
                : [(string) $messages];
        }
        return $out;
    }
}

if (!function_exists('validateEntryId')) {
    /**
     * Validate an entry ID slug.
     *
     * Entry IDs can be:
     * - Simple slugs: "about", "contact-us"
     * - Dated slugs: "2024-01-15.my-entry", "2024-01-15_my-entry"
     * - Slugs with locale suffix: "my-entry.en", "2024-01-15.my-entry.de"
     *
     * Blocks path traversal and invalid formats.
     *
     * @param string $entryId The entry ID to validate.
     * @return string|null Validated entry ID, or null if invalid.
     */
    function validateEntryId(string $entryId): ?string
    {
        // Empty ID
        if (empty($entryId)) {
            return null;
        }

        // Path traversal check
        if (str_contains($entryId, '..') || str_contains($entryId, '/') || str_contains($entryId, '\\')) {
            return null;
        }

        // Allow dated entries: YYYY-MM-DD.something or YYYY-MM-DD_something
        // Or simple slugs: lowercase alphanumeric with hyphens
        // Or slugs with locale suffix: something.en, something.de
        if (!preg_match('/^\d{4}-\d{2}-\d{2}[-._][a-z0-9][a-z0-9._-]*$/', $entryId) &&
            !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $entryId) &&
            !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*\.[a-z]{2,4}$/', $entryId)) {
            return null;
        }

        // Length check
        if (strlen($entryId) > 200) {
            return null;
        }

        return $entryId;
    }
}

if (!function_exists('validateFilename')) {
    /**
     * Validate a filename.
     *
     * Filenames must be alphanumeric with dots, hyphens, and underscores.
     * Blocks path traversal and invalid formats.
     *
     * @param string $filename The filename to validate.
     * @return string|null Validated filename, or null if invalid.
     */
    function validateFilename(string $filename): ?string
    {
        if (empty($filename)) {
            return null;
        }

        // Path traversal check
        if (str_contains($filename, '..') || str_contains($filename, '/') || str_contains($filename, '\\')) {
            return null;
        }

        // Only allow alphanumeric, dots, hyphens, underscores
        if (!preg_match('/^[a-zA-Z0-9._-]+$/', $filename)) {
            return null;
        }

        return $filename;
    }
}
