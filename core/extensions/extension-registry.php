<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - the extension registry
 *
 * GODFILE-11 split: the registry bookkeeping — the discovered set and its
 * queries (getAll/get/getActivated/getInactive/getUnverified/
 * hasUnverifiedExtensions). Reason: these change when the registry's shape
 * changes (how extensions are indexed and queried), not when the lifecycle
 * or the discovery rules change. The QUALITY-08 seam table named this mass;
 * the event wiring it named first (seam c) landed as split 5
 * (ExtensionHookWiring) — this is the re-measured cut.
 *
 * The trait is the seam that moves code with zero substitution: its
 * $this->extensions reads resolve against the composing ExtensionManager,
 * and the public surface never moves. Bodies verbatim.
 */
trait ExtensionRegistry
{
    /**
     * Get all discovered extensions.
     *
     * @return array<string, Extension>
     */
    public function getAll(): array
    {
        if (empty($this->extensions)) {
            $this->discover();
        }
        return $this->extensions;
    }

    /**
     * Get a single extension by slug.
     *
     * @param string $slug Extension slug.
     * @return Extension|null
     */
    public function get(string $slug): ?Extension
    {
        $extensions = $this->getAll();
        return $extensions[$slug] ?? null;
    }

    /**
     * Get only activated extensions.
     *
     * @return array<string, Extension>
     */
    public function getActivated(): array
    {
        return array_filter($this->getAll(), fn($p) => $p->isActivated());
    }

    /**
     * Get only inactive extensions.
     *
     * @return array<string, Extension>
     */
    public function getInactive(): array
    {
        return array_filter($this->getAll(), fn($p) => !$p->isActivated());
    }

    /**
     * Get all unverified extensions (potential security risk).
     *
     * @return array<string, Extension>
     */
    public function getUnverified(): array
    {
        return array_filter($this->getAll(), fn($p) => !$p->isVerified());
    }

    /**
     * Check if there are any unverified extensions installed.
     *
     * @return bool True if there are unverified extensions.
     */
    public function hasUnverifiedExtensions(): bool
    {
        return !empty($this->getUnverified());
    }
}
