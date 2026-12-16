<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - the shape Core needs from a collection (PILLAR-08 contract)
 *
 * Same reason as ProviderPage: the router routes a collection by asking the
 * provider for it, and then names methods on the answer — exists(), slug(),
 * template(), entryTemplate(), getEntries() — while the `globals()` helper in
 * core/template/renderer.php names isGlobals() and ensureSingleton(). With the
 * contract's `object` return type none of that was declared, so a third-party
 * provider was free to produce an object the router would fatal on mid-render.
 *
 * What is deliberately NOT here: whatever a site template calls on
 * `$collection` (content(), config reads…). Templates are the project's
 * own code and are not Core's contract, so widening the interface for
 * them would bind Core to needs it does not have. (`name()` sat on that
 * list too until DES-15 (issue #538) gave Core the need: the feed door
 * titles by the collection's display name — and the interface's own
 * doctrine is that what Core names on the answer, Core declares.)
 */
interface ProviderCollection
{
    /** True when the collection exists on disk (a half-installed one does not). */
    public function exists(): bool;

    /** Collection slug — the URL segment it routes under. */
    public function slug(): string;

    /**
     * The collection's display name — what the site shows it as (the feed
     * title, the nav). The slug-as-name fallback belongs to the
     * implementation (gestalt\Collection: the `_config.yml` name, the
     * capitalized slug when there is none); the contract only promises a
     * name exists.
     */
    public function name(): string;

    /** Listing template name. */
    public function template(): string;

    /** Entry template name. */
    public function entryTemplate(): string;

    /** True for the site-wide "globals" collection the `globals()` helper reads. */
    public function isGlobals(): bool;

    /** Entries of this collection in $locale, as the shape Core walks. */
    public function getEntries(?string $locale = null): ProviderEntryList;

    /** The single entry a globals collection stores. */
    public function ensureSingleton(): ProviderGlobalsEntry;
}
