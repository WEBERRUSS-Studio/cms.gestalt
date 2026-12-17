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

// GODFILE-09: the file-IO/lock domain and the API-transport domain live in
// their own files now — this host require's them so the four entry points
// (index.php, api/bootstrap.php, panel/index.php, tests/bootstrap.php) keep
// requiring helpers.php alone. Function hosts: no classes, no autoloader role.
require_once __DIR__ . '/helpers-files.php';
require_once __DIR__ . '/helpers-api.php';
require_once __DIR__ . '/helpers-images.php';

/**
 * gestalt - Helper Functions
 *
 * Global helper functions for gestalt. Two domains live in their own files
 * (GODFILE-09): the file-IO/lock helpers (helpers-files.php) and the API
 * transport/validation helpers (helpers-api.php). The global function names
 * and signatures are unchanged — callers never feel the move.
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

/**
 * The absolute shape of url() (DES-08): scheme + host + the root-relative
 * url(). Canonical and hreflang need it — search engines require absolute
 * hrefs there, and url() is root-relative by design.
 *
 * Without a host (CLI, a render child with no request shape) the
 * root-relative shape stands: the tag still rides, filled as far as the
 * process knows. The web SAPI always has HTTP_HOST.
 */
if (!function_exists('absolute_url')) {
    function absolute_url(string $path = ''): string
    {
        $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
        if ($host === '') {
            return url($path);
        }

        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';

        return $scheme . '://' . $host . url($path);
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
     * Get the application instance (configuration, environment, i18n).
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
     * Dispatch an event through the extension wiring facade.
     *
    * The facade is the one registration truth — it loads
     * the manifest hooks for the event before dispatching, so an activated
     * extension hears whatever this helper dispatches. The bare bus stays
     * the bus's own (Events::dispatch); a door that skipped the wiring
     * would re-open exactly the dead channel QUALITY-71 closed. The
     * helper delegates — the return shape is Events::dispatch's shape.
     *
     * @param string $name Event name.
     * @param mixed $data Optional data to pass to listeners.
     * @return mixed Listener results (same shape as Events::dispatch).
     */
    function event(string $name, mixed $data = null): mixed
    {
        return ExtensionManager::instance()->dispatchEvent($name, $data);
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

if (!function_exists('contentFileValidator')) {
    /**
     * The freshness validator of a content cache entry: the hash of the file's
     * current bytes (QUALITY-58).
     *
     * The `page_content:` and `entry:` caches validated by mtime — and
     * `filemtime()` has 1-second resolution: a write inside the same second as
     * the cache set produces the same mtime, the stale entry validates, and the
     * write is invisible. A content hash is sound against that window and
     * against every writer, including the ones that bypass the page door
     * entirely (CLI, imports, a direct `Content::save()`): an entry is valid
     * only while its validator equals the file's current bytes. The check-side
     * read is the whole cost left on a hit — the parse it replaces is the
     * expensive half (measured on the row).
     *
     * This is a freshness mechanism, not a trust boundary: a writer with
     * filesystem access to the cache directory already owns the host.
     *
     * @return string|null The hash of the file's bytes, null when unreadable.
     */
    function contentFileValidator(string $path): ?string
    {
        $raw = @file_get_contents($path);
        return $raw === false ? null : hash('xxh128', $raw);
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

