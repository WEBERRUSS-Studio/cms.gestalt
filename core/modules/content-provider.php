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
 * The signatures stay domain-token-free by naming Core's OWN shapes: see
 * ProviderPage, ProviderCollection, ProviderEntryList, ProviderEntry and
 * ProviderGlobalsEntry — each one is the list of methods Core actually calls,
 * read off core/router.php and core/template/renderer.php. The implementing
 * module narrows them to its concrete classes, and PHP checks that the answer
 * satisfies the declared shape. That is what makes decision 0031 § 2
 * ("Core knows the shape, never the name") enforceable instead of aspirational.
 *
 * What this contract previously claimed, and why the wording changed
 * (review 2026-12-07): the signatures used to return `object` and this
 * docblock promised "PHP enforces covariance, so a wrong implementation is a
 * load-time error". With `object`, the only load-time check is "returns some
 * object" — the methods Core calls were declared nowhere, and nothing in the
 * repository checked them either (no static analyser is configured: composer
 * json carries PHPUnit only, CI runs php -l, PHPUnit, Jest, Playwright). A
 * provider returning a non-conforming object was therefore not a TypeError at
 * the seam but `Call to undefined method ::exists()` at core/router.php:199,
 * and index.php catches \Exception only — the \Error escaped as a half-sent
 * body. The shapes above close that.
 *
 * Residual duck-typing, on purpose: `site()` returns `object` because Core
 * never calls a method on it — it only puts it in template scope as `site`,
 * and what the shipped templates need from it (`option()`) is a
 * template-author contract, not a Core one. `ProviderPage::content()` returns
 * `mixed` for the same kind of reason (see that interface).
 *
 * Core names only its own contract, never Page/Site/Collection/Entry
 * (CoreBoundaryTest::coreFiles() scans index.php too, which is why the
 * resolution lives in the registry and not in a composition root — owner
 * decision 2026-12-06).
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
    public function collectionByName(string $name): ?ProviderCollection;

    /**
     * True when $directory holds page content (index.md or index.<locale>.md).
     */
    public function hasContentFile(string $directory): bool;

    /**
     * A page for ($directory, $slug) in $locale, in the shape Core renders.
     */
    public function page(string $directory, string $slug, ?string $locale): ProviderPage;

    /**
     * The page directories of the content store, absolute and in stable
     * order — the listing Core used to scan itself (ARCH-02): the directory
     * layout IS content-domain knowledge, and the listing's cache key
     * belongs to the module that owns the store, not to the router. Core
     * must not name the key (CoreBoundaryTest rule 2c); the provider answers
     * the request, its cache and TTL are the module's own.
     *
     * @return list<string>
     */
    public function pageDirectories(): array;

    /**
     * The discovery path's URL set (DES-09): every URL the sitemap may list
     * — the pages (the homepage first, as the router serves it) and the
     * published entries of every non-globals collection. A draft, a trashed
     * entry or a globals singleton never rides: the protected-content
     * posture is the provider's to keep, Core only serialises.
     *
     * `lastmod` is the module's own content knowledge — the file's mtime,
     * null when the answer cannot be measured.
     *
     * @return list<array{path: string, lastmod: int|null}> root-relative paths, '' for the homepage
     */
    public function sitemapUrls(): array;

    /**
     * One collection's feed items (DES-09), newest first, published only —
     * the same protected-content posture the sitemap keeps. The excerpt is
     * the entry's own excerpt field, verbatim; escaping is the serializer's
     * job, not the provider's.
     *
     * @return list<array{slug: string, title: string, date: string, excerpt: string}>
     */
    public function feedItems(string $collectionSlug, ?string $locale): array;
}