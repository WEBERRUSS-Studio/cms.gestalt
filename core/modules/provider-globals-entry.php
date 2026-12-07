<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - the shape Core needs from a globals entry (PILLAR-08 contract)
 *
 * The `globals()` helper in core/template/renderer.php reads the site-wide
 * globals collection and answers either the whole field set or one field. It
 * is wrapped in catch (\Throwable) and falls back to the caller's default, so
 * a wrong shape degrades instead of breaking the page — but the shape still
 * belongs in the contract: it is the reason that fallback is a last resort and
 * not the normal path.
 */
interface ProviderGlobalsEntry
{
    /** Every field of the globals entry, keyed by field name. */
    public function toArray(): array;

    /** One field value, or $default when the field is absent. */
    public function get(string $name, mixed $default = null): mixed;
}
