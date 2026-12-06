<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - content provider contract
 *
 * PILLAR-08 (Groups B+C): Core mechanics — the router and the renderer —
 * reach content-domain objects through this contract without naming them
 * (decision 0031 §2: Core knows the shape, never the name). A module
 * declares its implementation in module.json ("content-provider");
 * ModuleRegistry resolves it — first valid declaration wins, cached per
 * registry instance.
 *
 * The signatures stay domain-token-free by construction: the interface
 * returns `object`, and the implementing module narrows the return types.
 * PHP enforces covariance, so a wrong implementation is a load-time error,
 * not a runtime surprise — Core names only its own contract, never
 * Page/Site/Collection/Entry (CoreBoundaryTest::coreFiles() scans
 * index.php too, which is why the resolution lives in the registry and not
 * in a composition root — owner decision 2026-12-06).
 *
 * The implementing class MUST have a no-argument constructor: the registry
 * instantiates declarations with `new $class()`.
 */
interface ContentProvider
{
    /**
     * The site configuration for the current request — what the router and
     * the renderer put in template scope as 'site' today.
     */
    public function site(): object;

    /**
     * The collection with this name, or null when no module provides it.
     */
    public function collectionByName(string $name): ?object;

    /**
     * True when $directory holds page content (index.md or index.<locale>.md).
     */
    public function hasContentFile(string $directory): bool;

    /**
     * A page object for ($directory, $slug) in $locale.
     */
    public function page(string $directory, string $slug, ?string $locale): object;
}