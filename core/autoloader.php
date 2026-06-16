<?php

declare(strict_types=1);

/**
 * gestalt - autoloader
 *
 * psr-4 compatible autoloader for the gestalt core classes.
 */

namespace gestalt;

class Autoloader
{
    private static array $prefixes = [
        'gestalt\\' => __DIR__ . '/',
    ];

    /**
     * Guard against duplicate registration.
     */
    private static bool $registered = false;

    /**
     * Register the autoloader
     */
    public static function register(): void
    {
        if (self::$registered) {
            return;
        }
        spl_autoload_register([self::class, 'load']);
        self::$registered = true;
    }

    /**
     * Load a class based on its namespace
     */
    public static function load(string $class): bool
    {
        // Determine the prefix and the rest of the class name
        foreach (self::$prefixes as $prefix => $baseDir) {
            $len = strlen($prefix);

            if (strncmp($prefix, $class, $len) !== 0) {
                continue;
            }

            // Get the relative class name
            $relativeClass = substr($class, $len);

            // Replace namespace separator with directory separator
            // and add .php extension. Convert filename to lowercase for case-insensitive matching
            // since all core files have been renamed to lowercase (e.g., application.php instead of application.php)
            $relativePath = str_replace('\\', '/', $relativeClass);
            $file = $baseDir . $relativePath . '.php';

            if (file_exists($file)) {
                require_once $file;
                return true;
            }

            // Fallback: try lowercase filename for case-insensitive filesystems
            $fileLower = $baseDir . strtolower($relativePath) . '.php';
            if (file_exists($fileLower)) {
                require_once $fileLower;
                return true;
            }
        }

        // Fallback: try to load from core/ without namespace
        $fallbackFile = __DIR__ . '/' . str_replace('\\', '/', $class) . '.php';
        if (file_exists($fallbackFile)) {
            $realPath = realpath($fallbackFile);
            if ($realPath && strpos($realPath, realpath(__DIR__)) === 0) {
                require_once $fallbackFile;
                return true;
            }
        }

        // Fallback: try lowercase filename for case-insensitive filesystems
        $fallbackFileLower = __DIR__ . '/' . strtolower(str_replace('\\', '/', $class)) . '.php';
        if (file_exists($fallbackFileLower)) {
            $realPath = realpath($fallbackFileLower);
            if ($realPath && strpos($realPath, realpath(__DIR__)) === 0) {
                require_once $fallbackFileLower;
                return true;
            }
        }

        // Fallback 2: Search in core subdirectories (Pages, content, Fields, Files, Security, Template, Utils, Entries, cache, log, events)
        // Strip namespace prefix so we search with just the base class name
        $simpleClass = ($pos = strrpos($class, '\\')) !== false ? substr($class, $pos + 1) : $class;
        // StudlyCaps → kebab-case (e.g. PluginManager → plugin-manager) and snake_case
        $kebabClass = strtolower(preg_replace('/(?<!^)[A-Z]/', '-$0', $simpleClass));
        $snakeClass = str_replace('-', '_', $kebabClass);

        $coreSubdirs = ['pages', 'content', 'fields', 'files', 'security', 'template', 'utils', 'entries', 'cache', 'log', 'events', 'plugins', 'update', 'helpers', 'i18n', 'response'];
        foreach ($coreSubdirs as $subdir) {
            foreach ([$simpleClass, strtolower($simpleClass), $kebabClass, $snakeClass] as $candidate) {
                $subdirFile = __DIR__ . '/' . $subdir . '/' . $candidate . '.php';
                if (file_exists($subdirFile)) {
                    require_once $subdirFile;
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Add a new prefix-base directory mapping
     */
    public static function addPrefix(string $prefix, string $baseDir): void
    {
        $prefix = trim($prefix, '\\') . '\\';
        self::$prefixes[$prefix] = rtrim($baseDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    }
}

// Register the autoloader immediately
Autoloader::register();
