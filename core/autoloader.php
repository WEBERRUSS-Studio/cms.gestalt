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
     * Cache for file existence checks to avoid repeated filesystem calls.
     * @var array<string, bool>
     */
    private static array $fileCache = [];

    /**
     * Pre-computed class-to-file map for O(1) lookups.
     * @var array<string, string>|null
     */
    private static ?array $classMap = null;

    /**
     * Guard against duplicate registration.
     */
    private static bool $registered = false;

    /**
     * Check if a file exists, using a static cache to avoid repeated filesystem calls.
     */
    private static function fileExists(string $path): bool
    {
        if (isset(self::$fileCache[$path])) {
            return self::$fileCache[$path];
        }
        $result = file_exists($path);
        self::$fileCache[$path] = $result;
        return $result;
    }

    /**
     * Initialize the classmap for O(1) class lookups.
     */
    private static function initClassMap(): void
    {
        if (self::$classMap !== null) {
            return;
        }
        $mapPath = __DIR__ . '/../../.auto/classmap.php';
        if (file_exists($mapPath)) {
            self::$classMap = require $mapPath;
        } else {
            self::$classMap = [];
        }
    }

    /**
     * Register the autoloader
     */
    public static function register(): void
    {
        if (self::$registered) {
            return;
        }
        // Initialize classmap for fast lookups
        self::initClassMap();
        spl_autoload_register([self::class, 'load']);
        self::$registered = true;
    }

    /**
     * Load a class based on its namespace
     */
    public static function load(string $class): bool
    {
        // Fast-path: check classmap for O(1) lookup
        if (self::$classMap !== null && isset(self::$classMap[$class])) {
            require_once self::$classMap[$class];
            return true;
        }
        // Also check lowercase variant
        if (self::$classMap !== null) {
            $lowerClass = strtolower(str_replace('\\', '/', $class));
            if (isset(self::$classMap[$lowerClass])) {
                require_once self::$classMap[$lowerClass];
                return true;
            }
        }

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

            if (self::fileExists($file)) {
                require_once $file;
                return true;
            }

            // Fallback: try lowercase filename for case-insensitive filesystems
            $fileLower = $baseDir . strtolower($relativePath) . '.php';
            if (self::fileExists($fileLower)) {
                require_once $fileLower;
                return true;
            }
        }

        // Fallback: try to load from core/ without namespace
        $fallbackFile = __DIR__ . '/' . str_replace('\\', '/', $class) . '.php';
        if (self::fileExists($fallbackFile)) {
            $realPath = realpath($fallbackFile);
            if ($realPath && strpos($realPath, realpath(__DIR__)) === 0) {
                require_once $fallbackFile;
                return true;
            }
        }

        // Fallback: try lowercase filename for case-insensitive filesystems
        $fallbackFileLower = __DIR__ . '/' . strtolower(str_replace('\\', '/', $class)) . '.php';
        if (self::fileExists($fallbackFileLower)) {
            $realPath = realpath($fallbackFileLower);
            if ($realPath && strpos($realPath, realpath(__DIR__)) === 0) {
                require_once $fallbackFileLower;
                return true;
            }
        }

        // Fallback 2: Search in core subdirectories (ordered by frequency of use)
        // Strip namespace prefix so we search with just the base class name
        $simpleClass = ($pos = strrpos($class, '\\')) !== false ? substr($class, $pos + 1) : $class;
        // StudlyCaps → kebab-case (e.g. ExtensionManager → extension-manager) and snake_case
        $kebabClass = strtolower(preg_replace('/(?<!^)[A-Z]/', '-$0', $simpleClass));
        $snakeClass = str_replace('-', '_', $kebabClass);

        // Ordered by frequency: utils(11), entries(11), security(6), extensions(5) are most common
        $coreSubdirs = ['utils', 'entries', 'security', 'extensions', 'modules', 'pages', 'content', 'fields', 'files', 'template', 'events', 'cache', 'log', 'update', 'helpers', 'i18n', 'response'];
        foreach ($coreSubdirs as $subdir) {
            foreach ([$simpleClass, strtolower($simpleClass), $kebabClass, $snakeClass] as $candidate) {
                $subdirFile = __DIR__ . '/' . $subdir . '/' . $candidate . '.php';
                if (self::fileExists($subdirFile)) {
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
