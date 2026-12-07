<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - the shape Core needs from a list of entries (PILLAR-08 contract)
 *
 * The router walks this chain on every collection route:
 * `getEntries($locale)->published()->sortByDate('desc')` for the listing, and
 * `->findBySlug($slug)` for a single entry. Chaining is only safe while every
 * link declares the shape of the next one; with `object` in the contract no
 * link did, so a provider whose published() answered something else failed at
 * the next arrow, inside a template scope, after output buffering started.
 */
interface ProviderEntryList
{
    /** Entries that are published, same shape. */
    public function published(): ProviderEntryList;

    /** Entries ordered by date, same shape. */
    public function sortByDate(string $direction = 'desc'): ProviderEntryList;

    /** The entry with this slug, or null when there is none. */
    public function findBySlug(string $slug): ?ProviderEntry;
}
