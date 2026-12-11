<?php

declare(strict_types=1);

namespace Webhooks;

/**
 * webhooks — the listener factory shared by the manifest hook files.
 *
 * One factory, ten tiny hook files: the ExtensionManager registers what a
 * manifest `hooks` map declares per event and detaches exactly those on
 * deactivation (C46), so every entry point of this package is a declared
 * hook — deactivation is inert by construction, with no self-registered
 * bootstrap listeners to leak.
 */
function webhooks_listener(string $event): \Closure
{
    return static function (mixed $payload = null) use ($event): void {
        Dispatcher::fire($event, $payload);
    };
}
