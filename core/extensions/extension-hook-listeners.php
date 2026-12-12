<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - extension hook listener registry
 *
 * GODFILE-08 split: the per-instance listener registry — register, get,
 * getAll, clear (the deactivation lifecycle's other half). Reason: these
 * change when the registry's shape changes; the extension's identity and
 * manifest reading do not.
 *
 * The trait is the seam that moves instance-state code with ZERO substitution:
 * every method reads/writes $this->hookListeners. GODFILE-04 BlueprintAccessors
 * precedent. Bodies verbatim.
 */
trait ExtensionHookListeners
{
    /**
     * Register a hook listener for this extension.
     *
     * @param string $event The event name.
     * @param callable $listener The listener callback.
     * @param string $hookFile The hook file path (for reference).
     * @return void
     */
    public function registerHookListener(string $event, callable $listener, string $hookFile): void
    {
        if (!isset($this->hookListeners[$event])) {
            $this->hookListeners[$event] = [];
        }
        $this->hookListeners[$event][] = $listener;
    }

    /**
     * Get all registered hook listeners for an event.
     *
     * @param string $event The event name.
     * @return array<int, callable>
     */
    public function getHookListeners(string $event): array
    {
        return $this->hookListeners[$event] ?? [];
    }

    /**
     * Get all registered hook listeners.
     *
     * @return array<string, array<int, callable>>
     */
    public function getAllHookListeners(): array
    {
        return $this->hookListeners;
    }

    /**
     * Clear all registered hook listeners (for deactivation).
     */
    public function clearHookListeners(): void
    {
        $this->hookListeners = [];
    }
}
