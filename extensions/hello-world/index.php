<?php

/**
 * Hello World Extension — Bootstrap
 *
 * Example extension demonstrating the gestalt extension system: lifecycle hooks
 * and event listeners. It observes rendered pages through the `page.html` filter
 * and logs them at debug level — and, as the important half of the demo,
 * unregisters that listener again on deactivation.
 *
 * Hook functions use namespaced naming: {slug}_{hook}
 * This prevents collisions when multiple extensions define hooks with the same
 * name.
 */

// Prevent direct access
if (!defined('BASE_PATH')) {
    exit;
}

/**
 * The listeners this extension registered during its lifetime, by reference so
 * activate() can add and deactivate() can remove exactly these.
 *
 * @return array<int, array{0: string, 1: callable}>
 */
function &hello_world_listeners(): array
{
    static $listeners = [];

    return $listeners;
}

/**
 * Activation hook — called when extension is activated.
 * Use this to set up default settings, create database tables, etc.
 *
 * Note: Function name is namespaced as {slug}_activate to avoid collisions.
 */
function hello_world_activate(): void
{
    logger('info', '[Hello World] Extension activated');

    // Example: observe rendered pages through the `page.html` filter — and
    // keep the callable, because every listener registered here needs a
    // removal path (see hello_world_deactivate). The event name is the
    // HookNames constant, not a bare string: CoreBoundaryTest's hook
    // discipline (PILLAR-05) rejects hook strings that are neither a
    // HookNames constant nor registered in the owner's manifest. 1.1.0 and
    // earlier listened for `page.rendered` — a string no dispatch point ever
    // carried, so the demo never fired outside its own test.
    $onHtml = static function (string $html, mixed $data = null): ?string {
        // Observe only: null means "no change" to the filter chain.
        // The severity comes from this extension's declared settings —
        // the shipped example USES the settings feature it demonstrates,
        // exactly as it uses the hooks and the filter chain it shows.
        $level = \gestalt\ExtensionManager::instance()->getSettingsForExtension('hello-world')['log_level'] ?? 'debug';
        if (!in_array($level, ['debug', 'info', 'warning'], true)) {
            $level = 'debug'; // a hand-edited state file never picks a level the logger refuses
        }
        logger($level, '[Hello World] Page rendered: ' . strlen($html) . ' bytes of HTML');

        return null;
    };
    \gestalt\Events::filter(\gestalt\HookNames::PAGE_HTML, $onHtml, 1);

    $listeners = &hello_world_listeners();
    $listeners[] = [\gestalt\HookNames::PAGE_HTML, $onHtml];
}

/**
 * Deactivation hook — called when extension is deactivated.
 * Use this to clean up temporary data, remove hooks, etc.
 *
 * The lifecycle contract: whatever activate() registered, deactivate()
 * unregisters — in a long-lived process a "deactivated" extension must not
 * keep firing.
 */
function hello_world_deactivate(): void
{
    $listeners = &hello_world_listeners();
    foreach ($listeners as [$event, $listener]) {
        \gestalt\Events::removeListener($event, $listener);
    }
    $listeners = [];

    logger('info', '[Hello World] Extension deactivated');
}

/**
 * Uninstall hook — called when extension is permanently deleted.
 * Use this to remove all extension data, settings, etc.
 */
function hello_world_uninstall(): void
{
    logger('info', '[Hello World] Extension uninstalled');
}
