<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - the shape Core needs from one entry (PILLAR-08 contract)
 *
 * Core names exactly two methods on an entry: the router's published/preview
 * gate reads isPublished(), and template scope receives the entry whose slug
 * the router also logs. Everything else an entry can do belongs to the site's
 * own templates, not to Core.
 *
 * This shape is what makes the gate honest: the closure in
 * core/router.php::renderEntry() takes `?ProviderEntry`, so a provider that
 * hands back something without isPublished() fails at the seam instead of
 * four frames deeper.
 */
interface ProviderEntry
{
    /** True when the entry is published (the router's draft gate). */
    public function isPublished(): bool;

    /** Entry slug — the URL segment it routes under. */
    public function slug(): string;
}
