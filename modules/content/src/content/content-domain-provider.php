<?php

declare(strict_types=1);

namespace gestalt;

/**
 * The content module's implementation of the Core ContentProvider contract
 * (PILLAR-08 Groups B+C). Declared in module.json ("content-provider");
 * ModuleRegistry resolves it, and the router/renderer use it instead of
 * naming Page/Site/Collection/Entry themselves.
 *
 * Every method is a thin delegation to this module's own classes — the
 * behaviour the router and renderer had when Core named them directly is
 * unchanged; only the names left Core. Return types are narrowed to the
 * concrete classes (the interface declares `object`; PHP checks the
 * covariance when this class loads).
 */
class ContentDomainProvider implements ContentProvider
{
    public function site(): Site
    {
        return new Site();
    }

    public function collectionByName(string $name): ?Collection
    {
        return Collection::findByName($name);
    }

    public function hasContentFile(string $directory): bool
    {
        return PageDiscovery::hasContentFile($directory);
    }

    public function page(string $directory, string $slug, ?string $locale): Page
    {
        return new Page($directory, $slug, null, $locale);
    }

    public function pageDirectories(): array
    {
        return PageDiscovery::contentDirectories();
    }
}