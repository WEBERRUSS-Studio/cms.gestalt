<?php

declare(strict_types=1);

namespace Webhooks;

/**
 * webhooks — the subscriber registry (per-install state).
 *
 * Records live in one JSON document at extensions/webhooks/runtime/
 * webhooks.json — atomic whole-file writes (atomicFilePutContents), the
 * runtime directory gitignored and refused at the URL layer since #192,
 * because this file carries the per-webhook HMAC signing secrets.
 *
 * The secret is answered ONCE: create returns it, all() strips it. An
 * operator who lost it re-creates the webhook — a "reveal" endpoint would
 * put the signing key on every list read.
 */
final class Store
{
    /** @var string|null test seam overriding the state file path */
    private static ?string $stateFileOverride = null;

    /** Events this package actually listens for — mirrors the manifest hooks. */
    public const EVENTS = [
        'entry.created',
        'entry.updated',
        'entry.deleted',
        'entry.trashed',
        'entry.restored',
        'page.created',
        'page.updated',
        'page.deleted',
        'file.afterUpload',
        'file.beforeDelete',
    ];

    /** @param string|null $path test seam; null restores the BASE_PATH location */
    public static function useStateFileForTests(?string $path): void
    {
        self::$stateFileOverride = $path;
    }

    /** @param array<string,mixed>|null $overrides delegates to the config seam */
    public static function useConfigForTests(?array $overrides): void
    {
        Config::useConfigForTests($overrides);
    }

    /** @return list<string> */
    public static function events(): array
    {
        return self::EVENTS;
    }

    /**
     * @param array<string,mixed> $options timeout, max_retries (clamped)
     * @return array{success: bool, message?: string, webhook?: array<string,mixed>}
     */
    public static function create(string $url, string $event, array $options = []): array
    {
        $urlError = UrlGuard::check($url, Config::allowPrivateHosts());
        if ($urlError !== null) {
            return ['success' => false, 'message' => $urlError];
        }

        if (!in_array($event, self::EVENTS, true)) {
            return ['success' => false, 'message' => 'Unknown or undispatched event: ' . $event];
        }

        $record = [
            'id' => 'whk_' . substr(bin2hex(random_bytes(8)), 0, 10),
            'url' => $url,
            'event' => $event,
            'secret' => bin2hex(random_bytes(32)),
            'timeout' => self::clampInt($options['timeout'] ?? Config::deliveryTimeout(), 1, 15),
            'max_retries' => self::clampInt($options['max_retries'] ?? Config::maxRetries(), 0, 2),
            'last_triggered_at' => 0,
            'created_at' => time(),
        ];

        $all = self::raw();
        $all[$record['id']] = $record;
        self::write($all);

        return ['success' => true, 'webhook' => $record];
    }

    /**
     * The panel listing — the secret is stripped here, on purpose.
     *
     * @return list<array<string,mixed>>
     */
    public static function all(): array
    {
        $rows = [];
        foreach (self::raw() as $record) {
            unset($record['secret']);
            $rows[] = $record;
        }
        return $rows;
    }

    /**
     * Full record including the secret — dispatcher and create only.
     *
     * @return array<string,mixed>|null
     */
    public static function get(string $id): ?array
    {
        return self::raw()[$id] ?? null;
    }

    public static function remove(string $id): bool
    {
        $all = self::raw();
        if (!isset($all[$id])) {
            return false;
        }
        unset($all[$id]);
        self::write($all);
        return true;
    }

    public static function touch(string $id, int $when): void
    {
        $all = self::raw();
        if (!isset($all[$id])) {
            return;
        }
        $all[$id]['last_triggered_at'] = $when;
        self::write($all);
    }

    /** @return array<string, array<string,mixed>> */
    private static function raw(): array
    {
        $file = self::stateFile();
        if (!is_file($file)) {
            return [];
        }
        $decoded = json_decode((string) file_get_contents($file), true);
        return is_array($decoded) ? $decoded : [];
    }

    /** @param array<string, array<string,mixed>> $all */
    private static function write(array $all): void
    {
        $file = self::stateFile();
        $dir = dirname($file);
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        atomicFilePutContents($file, json_encode($all, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
    }

    private static function stateFile(): string
    {
        if (self::$stateFileOverride !== null) {
            return self::$stateFileOverride;
        }
        $base = defined('BASE_PATH') ? BASE_PATH : dirname(__DIR__, 3);
        return $base . '/extensions/webhooks/runtime/webhooks.json';
    }

    private static function clampInt(mixed $value, int $min, int $max): int
    {
        $int = is_numeric($value) ? (int) $value : $min;
        return max($min, min($max, $int));
    }
}
