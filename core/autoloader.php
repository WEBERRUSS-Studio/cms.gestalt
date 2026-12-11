<?php

declare(strict_types=1);

/**
 * gestalt - autoloader
 *
 * The autoload contract (QUALITY-42). Classes in the `gestalt\` namespace
 * resolve against `core/`: the namespace path maps to a directory path, and the
 * filename is matched exactly (the PSR-4-nominal front door) and lowercased (the
 * house convention — every core file is lowercase). For a class whose file lives
 * in a `core/` subdirectory or a module `src/` tree, the basename is matched by
 * lowercase and kebab-case — kebab-case being the one canonical second shape,
 * the file convention (content-reader.php, extension-manager.php). The
 * StudlyCaps and snake_case guesses were dropped by the 2026-12-11
 * characterization: of 106 first-party classes, zero were served by either.
 *
 * composer.json's PSR-4 block (`gestalt\` => `core/`) is NOMINAL: the tree's
 * kebab-case filenames are not PSR-4 names, so Composer's autoloader cannot
 * resolve them — this loader is the real contract, and it says so here rather
 * than advertising a map the tree does not follow.
 *
 * A load counts only if the loaded file declares the requested symbol: a shape
 * match that does not declare the class is a warned miss, never a delayed
 * fatal. The module map refuses a basename shipped by two modules at build
 * time — loud, and independent of ModuleRegistry having run. The core
 * subdirectory set is derived from the filesystem, so a hand-kept list cannot
 * name a directory that no longer exists (the list this replaced named three).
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
     * Guard against duplicate registration.
     */
    private static bool $registered = false;

    /**
     * The core/ subdirectory set, derived from the filesystem on first use.
     * @var list<string>|null
     */
    private static ?array $coreSubdirs = null;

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
     * Register the autoloader
     */
    public static function register(): void
    {
        if (self::$registered) {
            return;
        }
        spl_autoload_register(static function (string $class): void {
            self::load($class);
        });
        self::$registered = true;
    }

    /**
     * Load a class. Returns true only when a file that DECLARES the class was
     * loaded; a shape match that does not declare it is a warned miss, and the
     * search continues. The two loops are the contract's two shapes: the
     * namespace path (prefix loop), then the basename (subdirectory + module).
     */
    public static function load(string $class): bool
    {
        // Namespace path: gestalt\ => core/, exact (PSR-4-nominal) then lower.
        foreach (self::$prefixes as $prefix => $baseDir) {
            $len = strlen($prefix);

            if (strncmp($prefix, $class, $len) !== 0) {
                continue;
            }

            $relativePath = str_replace('\\', '/', substr($class, $len));
            foreach ([
                $baseDir . $relativePath . '.php',
                $baseDir . strtolower($relativePath) . '.php',
            ] as $file) {
                if (self::fileExists($file) && self::requireIfDeclares($class, $file)) {
                    return true;
                }
            }
        }

        // Basename search: lowercase then kebab-case (the file convention).
        $simple = ($pos = strrpos($class, '\\')) !== false ? substr($class, $pos + 1) : $class;
        $kebab = strtolower((string) preg_replace('/(?<!^)[A-Z]/', '-$0', $simple));
        $candidates = [strtolower($simple), $kebab];

        foreach (self::coreSubdirs() as $subdir) {
            foreach ($candidates as $candidate) {
                $file = __DIR__ . '/' . $subdir . '/' . $candidate . '.php';
                if (self::fileExists($file) && self::requireIfDeclares($class, $file)) {
                    return true;
                }
            }
        }

        // Module source directories (decision 0031 § 2/§ 3 — the content bundle
        // lives under modules/<slug>/src/). The map refuses a duplicate basename
        // at build time, so the lookup below never sees a collision.
        $map = self::moduleClassMap();
        foreach ($candidates as $candidate) {
            if (isset($map[$candidate]) && self::requireIfDeclares($class, $map[$candidate])) {
                return true;
            }
        }

        return false;
    }

    /**
     * The core/ subdirectories, derived from the filesystem and cached. The
     * hand-kept list this replaced named three directories that no longer exist
     * under core/ (pages, content, fields — they predate the PILLAR-04 move);
     * deriving means a dead name cannot accumulate, and the search space is
     * exactly the tree that is there.
     *
     * @return list<string>
     */
    private static function coreSubdirs(): array
    {
        if (self::$coreSubdirs !== null) {
            return self::$coreSubdirs;
        }

        $dirs = [];
        foreach (scandir(__DIR__) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            if (is_dir(__DIR__ . '/' . $entry)) {
                $dirs[] = $entry;
            }
        }
        sort($dirs);

        return self::$coreSubdirs = $dirs;
    }

    /**
     * Require a candidate file and report whether it declares the class. A load
     * counts only if the symbol exists afterwards (autouse off) — the wrong-file
     * load becomes a warned miss, not a delayed fatal. The loader's unit seam
     * (QUALITY-42 subtask 3), public for the contract test.
     */
    public static function requireIfDeclares(string $class, string $file): bool
    {
        require_once $file;

        if (class_exists($class, false) || interface_exists($class, false)
            || enum_exists($class, false) || trait_exists($class, false)) {
            return true;
        }

        self::warn(
            'autoloader: ' . $file . ' does not declare ' . $class . ' — load refused',
            ['class' => $class, 'file' => $file]
        );

        return false;
    }

    /** @var array<string, string>|null basename (without .php) => absolute file path */
    private static ?array $moduleClassMap = null;

    /**
     * The module class map, built once per process. A basename shipped by two
     * modules is refused at build time (absent from the map, warned loudly) —
     * the refusal does not depend on ModuleRegistry having run, so the map is
     * the backstop the discovery-time refusal promises.
     *
     * @return array<string, string>
     */
    private static function moduleClassMap(): array
    {
        if (self::$moduleClassMap !== null) {
            return self::$moduleClassMap;
        }

        $built = self::buildModuleClassMap(__DIR__ . '/../modules');
        foreach ($built['refused'] as $basename => $paths) {
            self::warn(
                'autoloader: module basename "' . $basename . '" is shipped by more '
                    . 'than one module — refused: ' . implode(', ', $paths),
                ['basename' => $basename, 'paths' => $paths]
            );
        }

        return self::$moduleClassMap = $built['map'];
    }

    /**
     * Build the module class map from a modules root. Every PHP file under a
     * manifest-discovered module's src/ tree is keyed by basename; a basename
     * shipped twice is refused — absent from the map, recorded in `refused`.
     * The loader's unit seam (QUALITY-42 subtask 4), public for the contract
     * test, which builds a scratch tree (never a fixture under tracked
     * modules/ — decisions 0014/0016).
     *
     * @return array{map: array<string, string>, refused: array<string, list<string>>}
     */
    public static function buildModuleClassMap(string $modulesDir): array
    {
        $map = [];
        $refused = [];

        foreach (glob($modulesDir . '/*', GLOB_ONLYDIR) ?: [] as $moduleDir) {
            if (!is_file($moduleDir . '/module.json')) {
                continue;
            }
            $srcDir = $moduleDir . '/src';
            if (is_dir($srcDir)) {
                self::collectModuleSrc($srcDir, $map, $refused);
            }
        }

        return ['map' => $map, 'refused' => $refused];
    }

    /**
     * @param array<string, string>      $map
     * @param array<string, list<string>> $refused
     */
    private static function collectModuleSrc(string $dir, array &$map, array &$refused): void
    {
        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $dir . '/' . $entry;
            if (is_dir($path)) {
                self::collectModuleSrc($path, $map, $refused);
            } elseif (str_ends_with($entry, '.php')) {
                $basename = substr($entry, 0, -4);
                if (isset($refused[$basename])) {
                    $refused[$basename][] = $path;
                } elseif (isset($map[$basename])) {
                    $refused[$basename] = [$map[$basename], $path];
                    unset($map[$basename]);
                } else {
                    $map[$basename] = $path;
                }
            }
        }
    }

    /**
     * Warn without recursing into loading the logger it warns with: if
     * gestalt\Log is not loaded yet (an early miss), fall back to error_log so
     * the miss is still recorded. class_exists(..., false) never triggers the
     * autoloader, so this cannot re-enter load().
     */
    private static function warn(string $message, array $context = []): void
    {
        if (class_exists(Log::class, false)) {
            Log::warning($message, $context);
        } else {
            error_log('gestalt ' . $message);
        }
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
