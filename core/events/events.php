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
     * @param string $event Event name.
     * @param array $data Optional data to pass to listeners.
     * @return array Array of all listener results.
     */
    public static function dispatch(string $event, mixed $data = null): array
    {
        $results = [];
        foreach (self::$listeners[$event] ?? [] as $item) {
            $result = call_user_func($item['listener'], $data);
            if ($result !== null) {
                $results[] = $result;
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
     * @param string $event Event name.
     * @param callable $listener The listener to remove.
     */
    protected static function removeListener(string $event, callable $listener): void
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
