<?php

declare(strict_types=1);

use gestalt\Application;
use gestalt\Cache;
use gestalt\Events;
use gestalt\Html;
use gestalt\Locale;
use gestalt\Log;
use gestalt\Plugin;
use gestalt\PluginManager;
use gestalt\Renderer;
use gestalt\Translator;
use gestalt\Updater;

/**
 * gestalt - Helper Functions
 *
 * Global helper functions for gestalt.
 */

if (!function_exists('snippet')) {
    function snippet(string $name, array $data = [], bool $return = true): string|false
    {
        static $renderer;

        if (!$renderer) {
            $renderer = new Renderer();
        }

        $scope = Renderer::getScope();
        foreach ($data as $k => $v) {
            $scope[$k] = $v;
        }

        return $renderer->snippet($name, $scope, $return);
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
        return $base . '/' . ltrim($path, '/');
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

if (!function_exists('log')) {
    /**
     * Write a log entry at the specified severity level.
     *
     * @param string $level One of: debug, info, warning, error, critical.
     * @param string $message The log message.
     * @param array<string, mixed> $context Optional contextual data.
     */
    function log(string $level, string $message, array $context = []): void
    {
        $allowedLevels = ['emergency', 'alert', 'critical', 'error', 'warning', 'notice', 'info', 'debug'];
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

if (!function_exists('plugin')) {
    /**
     * Get a plugin instance by slug or the plugin manager.
     *
     * @param string|null $slug Plugin slug. If null, returns the plugin manager.
     * @return Plugin|PluginManager|null
     */
    function plugin(?string $slug = null): Plugin|PluginManager|null
    {
        $manager = PluginManager::instance();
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

if (!function_exists('plugin_manager')) {
    /**
     * Get the plugin manager singleton.
     *
     * @return PluginManager
     */
    function plugin_manager(): PluginManager
    {
        return PluginManager::instance();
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

if (!function_exists('_n')) {
    /**
     * Translate with plural support (singular/plural + count).
     *
     * @param string $singular Translation key for singular form.
     * @param string $plural Translation key for plural form.
     * @param int $count The count determining plurality.
     * @param array $params Optional placeholder substitution parameters.
     * @return string The translated string.
     */
    function _n(string $singular, string $plural, int $count, array $params = []): string
    {
        return Translator::plural($singular, $plural, $count, $params);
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

        // Fallback when intl is not available
        setlocale(LC_TIME, $locale);
        $fmt = $format === 'long' ? '%B %e, %Y' : '%b %e, %Y';
        $result = strftime($fmt, $timestamp);
        return $result !== false ? $result : $date;
    }
}

if (!function_exists('atomicFilePutContents')) {
    /**
     * Atomically write data to a file using a temp file and rename.
     *
     * Writes to a temporary file in the same directory, then atomically
     * renames it to the target filename to prevent partial writes.
     * Supports LOCK_EX via flock() on the temp file before writing.
     *
     * @param string $filename The target file path.
     * @param string $data The data to write.
     * @param int $flags Optional flags (LOCK_EX supported).
     * @return int|false Number of bytes written, or false on failure.
     */
    function atomicFilePutContents(string $filename, string $data, int $flags = 0): int|false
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

        // Apply LOCK_EX if requested
        if ($flags & LOCK_EX) {
            flock($handle, LOCK_EX);
        }

        $bytes = @fwrite($handle, $data);
        if ($bytes === false) {
            fclose($handle);
            @unlink($tmpFile);
            return false;
        }

        fflush($handle);

        if ($flags & LOCK_EX) {
            flock($handle, LOCK_UN);
        }

        fclose($handle);

        // Atomic rename to target
        if (!@rename($tmpFile, $filename)) {
            @unlink($tmpFile);
            return false;
        }

        // tempnam() creates files with 0600 — set group-readable permissions
        // so that both the web process and the CLI user can read the file.
        @chmod($filename, 0664);

        return $bytes;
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
