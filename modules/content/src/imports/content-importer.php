<?php

declare(strict_types=1);

namespace gestalt;

/**
 * The content-import seam (v1.3 TASK-16).
 *
 * Naming recorded: the product's existing "migration" is the update
 * system (core/update/migrator.php) — it migrates THIS installation
 * between versions. Foreign content ARRIVING is an import, so the seam
 * speaks importer/import and the door is `cli/gestalt import`.
 *
 * An importer reads one foreign source into ONE collection through the
 * shipped creation path (`Collection::create()` — blueprint sanitization,
 * filename scheme, cache invalidation). Writing entry files by hand is the
 * mechanism v1.2 TASK-05 buried; importers may not do it either.
 */
interface ContentImporter
{
    /** Registry key: the source name an operator types (wordpress, txt). */
    public function getName(): string;

    public function getDescription(): string;

    /**
     * Human-readable problems with the given config; empty means ready.
     * The door validates BEFORE importing — a refusal writes nothing.
     *
     * @param array<string,mixed> $config
     * @return array<int,string>
     */
    public function validateConfig(array $config): array;

    /**
     * Perform the import and report one line per source item.
     *
     * @param array<string,mixed> $config
     * @return array<int,array{slug:string,title:string,status:string}>
     */
    public function import(array $config): array;
}
