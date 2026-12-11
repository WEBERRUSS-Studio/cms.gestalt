<?php

declare(strict_types=1);

namespace gestalt;

/**
 * The importer registry (v1.3 TASK-16).
 *
 * Same seam shape as the FieldRegistry: registration is additive, and a
 * package that ships a `ContentImporter` (a Contentful reader, a CSV
 * mapper) registers it in its bootstrap — the CLI door then answers it by
 * name without a core change. The two built-ins register through
 * registerBuiltins(), which is idempotent because a CLI run, a test and an
 * extension bootstrap may all reach for it.
 */
class ImportRegistry
{
    /** @var array<string,ContentImporter> */
    private static array $importers = [];

    public static function register(ContentImporter $importer): void
    {
        self::$importers[$importer->getName()] = $importer;
    }

    public static function get(string $name): ?ContentImporter
    {
        return self::$importers[$name] ?? null;
    }

    /**
     * @return array<int,string> registered source names, sorted
     */
    public static function names(): array
    {
        $names = array_keys(self::$importers);
        sort($names);
        return $names;
    }

    public static function registerBuiltins(): void
    {
        self::register(new WxrImporter());
        self::register(new TxtImporter());
    }
}
