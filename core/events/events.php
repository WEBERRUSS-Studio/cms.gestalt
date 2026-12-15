<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - Event Dispatcher
 *
 * Simple pub/sub event system for hooks.
 * Allows registering listeners and dispatching events with data.
 */
class Events
{
    /**
     * Maximum number of history entries to retain.
     */
    private const MAX_HISTORY = 1000;

    /**
     * Registered event listeners.
     *
     * @var array<string, array<array{listener: callable, priority: int}>>
     */
    protected static array $listeners = [];

    /**
     * Event dispatch history.
     *
     * @var array<array{event: string, data: mixed, results: array}>
     */
    protected static array $history = [];

    /**
     * Register a listener for an event.
     *
     * @param string $event Event name.
     * @param callable $listener Callback to invoke when event is dispatched.
     * @param int $priority Lower numbers run first (default 10).
     */
    public static function on(string $event, callable $listener, int $priority = 10): void
    {
        if (!isset(self::$listeners[$event])) {
            self::$listeners[$event] = [];
        }
        self::$listeners[$event][] = [
            'listener' => $listener,
            'priority' => $priority
        ];

        // Sort by priority
        usort(self::$listeners[$event], fn($a, $b) => $a['priority'] - $b['priority']);
    }

    /**
     * Dispatch an event to all registered listeners.
     *
     * Each listener is wrapped in try/catch so a single failing
     * listener does not abort the entire dispatch chain.
     *
     * @param string $event Event name.
     * @param mixed $data Optional data to pass to listeners — any type the
     *     listeners accept; the signature is mixed and the docblock used to
     *     claim array, which is what the extension dispatches (objects) and
     *     the page.html filter (strings) actually pass (ARCH-01 finding 5).
     * @return array Array of all listener results.
     */
    public static function dispatch(string $event, mixed $data = null): array
    {
        $results = [];
        foreach (self::$listeners[$event] ?? [] as $item) {
            try {
                $result = call_user_func($item['listener'], $data);
                if ($result !== null) {
                    $results[] = $result;
                }
            } catch (\Throwable $e) {
                // Log but do not abort — one bad listener shouldn't break the request
                $detail = 'Event listener failed: ' . $event . ' — ' . $e->getMessage();
                error_log('[gestalt] ' . $detail);
                Log::channel('[LISTENER]', $detail); // OPR-07 companion
            }
        }

        // Add to history
        self::$history[] = ['event' => $event, 'data' => $data, 'results' => $results];

        // Trim history if it exceeds limit
        if (count(self::$history) > self::MAX_HISTORY) {
            self::$history = array_slice(self::$history, -self::MAX_HISTORY);
        }

        return $results;
    }

    /**
     * Alias for on() - register a listener for an event.
     *
     * @param string $event Event name.
     * @param callable $listener Callback to invoke.
     * @param int $priority Execution priority.
     */
    public static function listen(string $event, callable $listener, int $priority = 10): void
    {
        self::on($event, $listener, $priority);
    }

    /**
     * Register a listener that fires before the default listeners.
     *
     * Lower default priority (5) means it runs before regular listeners.
     *
     * @param string $event Event name.
     * @param callable $listener Callback to invoke.
     * @param int $priority Execution priority (default 5).
     */
    public static function before(string $event, callable $listener, int $priority = 5): void
    {
        self::on($event, $listener, $priority);
    }

    /**
     * Register a listener that fires after the default listeners.
     *
     * Higher default priority (15) means it runs after regular listeners.
     *
     * @param string $event Event name.
     * @param callable $listener Callback to invoke.
     * @param int $priority Execution priority (default 15).
     */
    public static function after(string $event, callable $listener, int $priority = 15): void
    {
        self::on($event, $listener, $priority);
    }

    /**
     * Register a filter listener: first non-null result wins.
     *
     * Filters modify data and return the modified value. Only the first
     * non-null return value is used as the final result.
     *
     * @param string $event Event name.
     * @param callable $listener Callback that receives data and returns modified data.
     * @param int $priority Execution priority (default 10).
     */
    public static function filter(string $event, callable $listener, int $priority = 10): void
    {
        self::on($event, $listener, $priority);
    }

    /**
     * Apply filter listeners to a value.
     *
     * Runs all filter listeners for the event. The first non-null
     * modification wins; if none modify, returns the original value.
     *
     * @param string $event Event name.
     * @param mixed $value The value to filter.
     * @param mixed $data Optional additional data to pass to listeners.
     * @return mixed The filtered value.
     */
    public static function filterApply(string $event, mixed $value, mixed $data = null): mixed
    {
        $listeners = self::$listeners[$event] ?? [];
        usort($listeners, fn($a, $b) => $a['priority'] - $b['priority']);

        foreach ($listeners as $item) {
            $result = call_user_func($item['listener'], $value, $data);
            if ($result !== null) {
                return $result;
            }
        }

        return $value;
    }

    /**
     * Apply every filter to a value, in priority order (chain semantics).
     *
     * Unlike filterApply() — where the first non-null result wins and the
     * rest of the chain is skipped — every listener runs here and a non-null
     * return replaces the carried value. This is the composition extensions
     * need for page-level rewrites: several of them append to the same HTML
     * (meta tags from one, assets from another), and first-non-null would
     * silently starve every extension after the first one that returns. Null
     * still means "no change", so core fallbacks that compare explicitly
     * keep working.
     *
     * @param string $event Event name.
     * @param mixed $value The value to filter.
     * @param mixed $data Optional additional data to pass to listeners.
     * @return mixed The filtered value.
     */
    public static function filterChain(string $event, mixed $value, mixed $data = null): mixed
    {
        $listeners = self::$listeners[$event] ?? [];
        usort($listeners, fn($a, $b) => $a['priority'] - $b['priority']);

        foreach ($listeners as $item) {
            $result = call_user_func($item['listener'], $value, $data);
            if ($result !== null) {
                $value = $result;
            }
        }

        return $value;
    }

    /**
     * Get all registered listeners for an event.
     *
     * Useful for debugging and introspection.
     *
     * @param string $event Event name.
     * @return array<array{listener: callable, priority: int}> List of listeners.
     */
    public static function getListeners(string $event): array
    {
        return self::$listeners[$event] ?? [];
    }

    /**
     * Register a listener that fires only once.
     *
     * @param string $event Event name.
     * @param callable $listener Callback to invoke.
     * @param int $priority Execution priority.
     */
    public static function once(string $event, callable $listener, int $priority = 10): void
    {
        // Create a self-referencing wrapper so it can remove itself after first call.
        // The original $listener is not what was registered — the wrapper is.
        $wrapper = null;
        $wrapper = function($data) use ($event, $listener, &$wrapper) {
            $result = $listener($data);
            self::removeListener($event, $wrapper);
            return $result;
        };
        self::on($event, $wrapper, $priority);
    }

    /**
     * Remove a specific listener from an event.
     *
     * Public API: extensions that register listeners at activation must be
     * able to unregister them at deactivation — otherwise a long-lived
     * process keeps firing a "deactivated" extension's code.
     *
     * @param string $event Event name.
     * @param callable $listener The listener to remove.
     */
    public static function removeListener(string $event, callable $listener): void
    {
        if (!isset(self::$listeners[$event])) return;
        self::$listeners[$event] = array_filter(
            self::$listeners[$event],
            fn($item) => $item['listener'] !== $listener
        );
    }

    /**
     * Get the event dispatch history.
     *
     * @return array<array{event: string, data: mixed, results: array}>
     */
    public static function history(): array
    {
        return self::$history;
    }
}
