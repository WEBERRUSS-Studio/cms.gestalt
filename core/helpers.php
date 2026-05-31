<?php

/**
 * gestalt - Helper Functions
 *
 * global helper functions for gestalt.
 */

if (!function_exists('snippet')) {
    function snippet(string $name, array $data = [], bool $return = true): string|false
    {
        static $renderer;

        if (!$renderer) {
            $renderer = new renderer();
        }

        $scope = renderer::getScope();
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
     * @return application
     */
    function app(): application
    {
        return application::instance();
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
        log::$level($message, $context);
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
        return events::dispatch($name, $data);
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
        return html::e($value);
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
 * @return cache
 */
if (!function_exists('cache')) {
    function cache(): cache
    {
        return cache::instance();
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
