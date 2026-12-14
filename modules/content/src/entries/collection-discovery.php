<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - collection discovery
 *
 * GODFILE-06 split: where collections come from — the content directory
 * scan, the module co-location map (decision 0031 § 2), the site-config
 * declarations. Reason: these change when a collection's SOURCES change;
 * a collection's own identity and read path do not.
 *
 * Pure statics, zero instance state — the whole block moves with no
 * substitution; Collection keeps its four surfaces as delegators. The
 * `$moduleCollections` request cache moves with the code that fills it.
 */
class CollectionDiscovery
{
    /** Collections provided by modules — name => absolute directory
     *  (decision 0031 § 2); see moduleCollections(). */
    private static ?array $moduleCollections = null;

    /**
     * The collections that modules provide — name => absolute directory
     * inside the module (decision 0031 § 2, PILLAR-02). Discovered once per
     * request: modules are installed files, not runtime state, so a running
     * request has nothing to invalidate.
     *
     * @return array<string, string>
     */
    public static function moduleCollections(): array
    {
        if (self::$moduleCollections === null) {
            try {
                // The shared registry (PILLAR-08): production code has one
                // module tree and one answer; tests install a registry over a
                // fixture module tree through ModuleRegistry::setInstance().
                self::$moduleCollections = ModuleRegistry::instance()->collections();
            } catch (\Throwable $e) {
                self::$moduleCollections = [];
            }
        }
        return self::$moduleCollections;
    }

    /**
     * The directory a collection name resolves to: its content directory when
     * that exists, otherwise the module directory that provides it
     * (co-location), otherwise the content path — which is then simply
     * missing, the known behaviour for a name without a directory.
     */
    public static function directoryFor(string $name): string
    {
        $contentDir = CONTENT_COLLECTIONS_DIR . '/' . $name;
        if (is_dir($contentDir)) {
            return $contentDir;
        }

        return self::moduleCollections()[$name] ?? $contentDir;
    }

    public static function all(): array
    {
        $collections = [];
        $collectionsDir = CONTENT_COLLECTIONS_DIR;
        if (is_dir($collectionsDir)) {
            foreach (new \DirectoryIterator($collectionsDir) as $file) {
                if ($file->isDot() || !$file->isDir()) continue;
                try {
                    $collections[] = new Collection($file->getFilename());
                } catch (\Throwable $e) {
                    // Robustness: skip corrupted collections
                }
            }
        }
        foreach (array_keys(self::moduleCollections()) as $moduleCollection) {
            $listed = false;
            foreach ($collections as $c) {
                if ($c->slug() === $moduleCollection) {
                    $listed = true;
                    break;
                }
            }
            if (!$listed) {
                try {
                    $collections[] = new Collection($moduleCollection);
                } catch (\Throwable $e) {
                    // Robustness: skip corrupted collections
                }
            }
        }
        $configFile = site_config_file();
        if (file_exists($configFile)) {
            try {
                $siteConfig = include $configFile;
                foreach ($siteConfig['collections'] ?? [] as $name => $config) {
                    $exists = false;
                    foreach ($collections as $c) {
                        if ($c->slug() === $name) {
                            $exists = true;
                            break;
                        }
                    }
                    if (!$exists) {
                        $collections[] = Collection::fromConfig($name, $config);
                    }
                }
            } catch (\Throwable $e) {
                // Handle error in site config
            }
        }
        return $collections;
    }

    public static function findByName(string $name): ?Collection
    {
        foreach (self::all() as $collection) {
            if ($collection->slug() === $name) return $collection;
        }
        return null;
    }
}
