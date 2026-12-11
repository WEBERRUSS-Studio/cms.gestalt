<?php

declare(strict_types=1);

namespace Webhooks;

/**
 * webhooks — configuration (committed defaults + per-site overrides).
 *
 * Two layers as every generic extension: config.json committed with
 * portable defaults, runtime/config.json machine-local (gitignored, and
 * refused at the URL layer by extensions/.htaccess since #192).
 *
 * Keys (each tested in both states somewhere in tests/extensions/webhooks):
 *   allow_private_hosts  bool  dev escape: allow loopback/RFC1918 targets
 *   delivery_timeout     int   curl seconds per attempt, 1..15
 *   max_retries          int   extra attempts per webhook, 0..2
 *   delivery_budget_ms   int   whole-request wall for ALL deliveries, 100..15000
 */
final class Config
{
    /** @var array<string,mixed>|null */
    private static ?array $overrides = null;

    /** @var array<string,mixed>|null */
    private static ?array $cache = null;

    /** @param array<string,mixed>|null $overrides test seam; null restores the files */
    public static function useConfigForTests(?array $overrides): void
    {
        self::$overrides = $overrides;
        self::$cache = null;
    }

    /** @return array<string,mixed> */
    public static function all(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }

        $config = [
            'allow_private_hosts' => false,
            'delivery_timeout' => 5,
            'max_retries' => 1,
            'delivery_budget_ms' => 4000,
        ];
        foreach ([self::packageDir() . '/config.json', self::packageDir() . '/runtime/config.json'] as $file) {
            if (is_file($file)) {
                $decoded = json_decode((string) file_get_contents($file), true);
                if (is_array($decoded)) {
                    $config = array_merge($config, $decoded);
                }
            }
        }
        if (self::$overrides !== null) {
            $config = array_merge($config, self::$overrides);
        }

        self::$cache = $config;
        return $config;
    }

    public static function allowPrivateHosts(): bool
    {
        return (bool) (self::all()['allow_private_hosts'] ?? false);
    }

    public static function deliveryTimeout(): int
    {
        return self::clamp((int) (self::all()['delivery_timeout'] ?? 5), 1, 15);
    }

    public static function maxRetries(): int
    {
        return self::clamp((int) (self::all()['max_retries'] ?? 1), 0, 2);
    }

    public static function deliveryBudgetMs(): int
    {
        return self::clamp((int) (self::all()['delivery_budget_ms'] ?? 4000), 100, 15000);
    }

    private static function clamp(int $value, int $min, int $max): int
    {
        return max($min, min($max, $value));
    }

    private static function packageDir(): string
    {
        return defined('BASE_PATH') ? BASE_PATH . '/extensions/webhooks' : dirname(__DIR__);
    }
}
