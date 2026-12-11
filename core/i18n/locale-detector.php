<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - locale detection chain (v1.3 TASK-08)
 *
 * One chain, registered steps. Before this class the chain existed but was
 * closed: `Locale::detect()` ran URL prefix → session → browser → default
 * as a hardcoded `??` ladder, and a package that needed a detection step —
 * a cookie, a domain map, an account preference — had no seam to join; it
 * could only observe the result or reimplement the ladder (the row's
 * original problem was three parallel detectors, and the shipped chain
 * would have become a fourth).
 *
 * The rules, each pinned in LocaleDetectorTest:
 *   - the three built-in steps keep their shipped order (url 100, session
 *     90, browser 80) — the mechanism changes nothing until something
 *     registers;
 *   - registering under a built-in name REPLACES it (the package asked for
 *     exactly that step's job);
 *   - every answer passes the availability gate AT THE CHAIN: a strategy
 *     cannot smuggle an unconfigured locale in — the same gate the
 *     built-ins grew one by one (E36, the stale-session finding);
 *   - Iron Loop: a throwing strategy logs and steps aside; locale
 *     detection never takes a request down;
 *   - when every step abstains, the configured default answers last.
 *
 * Reachability: `index.php` runs the extension bootstrap (loadActivated,
 * 132-133) before routing, so an activated package registers its step in
 * its bootstrap and it participates in the same request.
 */
class LocaleDetector
{
    /** @var array<string, array{priority: int, strategy: callable}> */
    private static array $strategies = [];

    /**
     * Register (or replace, by name) a detection step.
     *
     * @param string $name Step name — names double as replacement keys: registering 'url' takes over the URL step.
     * @param callable $strategy Receives the available locale list, answers a locale string or null to abstain.
     * @param int $priority Higher runs first; built-ins sit at 100/90/80.
     */
    public static function registerStrategy(string $name, callable $strategy, int $priority = 10): void
    {
        self::$strategies[$name] = ['priority' => $priority, 'strategy' => $strategy];
    }

    public static function unregisterStrategy(string $name): bool
    {
        if (!isset(self::$strategies[$name])) {
            return false;
        }
        unset(self::$strategies[$name]);
        return true;
    }

    /**
     * The chain's step names in execution order — for tests and diagnosis.
     *
     * @return list<string>
     */
    public static function strategyNames(): array
    {
        return array_keys(self::chain());
    }

    /**
     * Run the chain: first registered step answering an available locale
     * wins; the configured default answers when every step abstains.
     *
     * @param list<string> $availableLocales Override for the availability policy (default: Locale::available()).
     */
    public static function detect(array $availableLocales = []): string
    {
        $available = $availableLocales !== [] ? $availableLocales : Locale::available();

        foreach (self::chain() as $name => $step) {
            try {
                $answer = ($step['strategy'])($available);
            } catch (\Throwable $e) {
                // Iron Loop: a package's strategy failing is that package's
                // problem, not the request's.
                Log::error('Locale detection strategy failed, skipping', [
                    'strategy' => $name,
                    'error' => $e->getMessage(),
                ]);
                continue;
            }

            if (is_string($answer) && $answer !== '' && in_array($answer, $available, true)) {
                return $answer;
            }
        }

        return Locale::default();
    }

    /**
     * Reset to the built-in chain (test seam; the same role as the other
     * registries' reset()).
     *
     * @internal
     */
    public static function clearStrategies(): void
    {
        self::$strategies = [];
    }

    /**
     * Built-ins, overridden by registration, sorted by priority desc —
     * uasort is stable, so equal priorities keep insertion order.
     *
     * @return array<string, array{priority: int, strategy: callable}>
     */
    private static function chain(): array
    {
        $chain = [
            'url'     => ['priority' => 100, 'strategy' => static fn (array $available): ?string => Locale::detectFromUrl()],
            'session' => ['priority' => 90, 'strategy' => static fn (array $available): ?string => Locale::detectFromSession()],
            'browser' => ['priority' => 80, 'strategy' => static fn (array $available): ?string => Locale::detectFromBrowser()],
        ];
        $chain = array_merge($chain, self::$strategies);

        uasort($chain, static fn (array $a, array $b): int => $b['priority'] <=> $a['priority']);

        return $chain;
    }
}
