<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - cache
 * file-based caching system.
 *
 * Provides a simple, file-based cache layer to reduce disk I/O
 * for frequently accessed content (pages, entries, collections).
 * cache files are stored in a hidden `.cache` directory and use
 * MD5-hashed keys for consistent filenames.
 */
class Cache
{
    /**
     * Singleton instance.
     */
    protected static ?self $instance = null;

    /**
     * Directory where cache files are stored.
     */
    protected string $cacheDir;

    /**
     * Default TTL in seconds (1 hour).
     */
    protected int $defaultTtl;

    /**
     * Constructor.
     *
     * @param string|null $cacheDir Directory for cache files. Defaults to BASE_PATH/.cache
     * @param int $defaultTtl Default time-to-live in seconds.
     */
    public function __construct(?string $cacheDir = null, int $defaultTtl = 3600)
    {
        $this->cacheDir = $cacheDir ?? (defined('BASE_PATH') ? BASE_PATH : __DIR__ . '/../../') . '/.cache';
        $this->defaultTtl = $defaultTtl;
        $this->ensureCacheDir();
    }

    /**
     * Get the singleton instance.
     */
    public static function instance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Ensure the cache directory exists.
     */
    protected function ensureCacheDir(): void
    {
        if (!is_dir($this->cacheDir)) {
            if (!mkdir($this->cacheDir, 0700, true)) {
                throw new \RuntimeException('Failed to create cache directory: ' . $this->cacheDir);
            }
        }
    }

    /**
     * Get the cache file path for a given key.
     */
    protected function getCacheFile(string $key): string
    {
        return $this->cacheDir . '/' . md5($key) . '.cache';
    }

    /**
     * Encode a value for cache storage using JSON.
     *
     * @param mixed $value The value to encode.
     * @return string The encoded JSON string.
     */
    protected function encodeValue(mixed $value): string
    {
        return json_encode([
            '__type__' => get_debug_type($value),
            '__value__' => $value,
        ], JSON_THROW_ON_ERROR);
    }

    /**
     * Decode a value from cache storage, handling both JSON and legacy PHP serialize formats.
     *
     * @param string $content The file contents to decode.
     * @return array{expires: int, value: mixed}|null Decoded data or null on failure.
     */
    protected function decodeValue(string $content): ?array
    {
        // Check for JSON format (starts with '{')
        if (str_starts_with(trim($content), '{')) {
            $data = json_decode($content, true);
            if (!is_array($data) || !isset($data['expires'], $data['value'])) {
                return null;
            }
            return ['expires' => $data['expires'], 'value' => $data['value']];
        }

        // Legacy PHP serialize format — attempt backward-compatible decode
        $decoded = @unserialize($content);
        if (is_array($decoded) && isset($decoded['expires'], $decoded['value'])) {
            // log deprecation warning for legacy format
            error_log('[cache] Deprecation warning: Cache file uses PHP serialize format, please clear cache to migrate to JSON');
            return ['expires' => $decoded['expires'], 'value' => $decoded['value']];
        }

        return null;
    }

    /**
     * Retrieve a value from the cache.
     *
     * @param string $key The cache key.
     * @param mixed $default Default value returned when the key is missing or expired.
     * @return mixed The cached value or the default.
     */
    public function get(string $key, mixed $default = null): mixed
    {
        $file = $this->getCacheFile($key);
        if (!file_exists($file)) {
            return $default;
        }

        $content = file_get_contents($file);
        if ($content === false) {
            return $default;
        }

        $data = $this->decodeValue($content);
        if ($data === null) {
            @unlink($file);
            return $default;
        }

        if (time() > $data['expires']) {
            @unlink($file);
            return $default;
        }

        return $data['value'];
    }

    /**
     * Store a value in the cache.
     *
     * @param string $key The cache key.
     * @param mixed $value The value to store.
     * @param int|null $ttl Time-to-live in seconds. Uses default TTL if null.
     * @return bool True on success, false on failure.
     */
    public function set(string $key, mixed $value, ?int $ttl = null): bool
    {
        try {
            $maxSize = 1_000_000; // 1MB max per cache entry
            $sizeCheck = $this->encodeValueForSizeCheck($value);
            if (strlen($sizeCheck) > $maxSize) {
                return false; // Skip caching oversized data
            }

            $cacheFile = $this->getCacheFile($key);
            $expires = time() + ($ttl ?? $this->defaultTtl);
            $data = ['value' => $value, 'expires' => $expires];

            // Use simple JSON encoding for storage
            $serialized = json_encode($data);
            if ($serialized === false) {
                return false;
            }

            return atomicFilePutContents($cacheFile, $serialized) !== false;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Encode a value for size checking (lightweight JSON encoding).
     *
     * @param mixed $value The value to encode.
     * @return string The encoded JSON string.
     */
    protected function encodeValueForSizeCheck(mixed $value): string
    {
        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    }

    /**
     * Check if a key exists in the cache and is not expired.
     *
     * @param string $key The cache key.
     * @return bool True if the key exists and is valid.
     */
    public function has(string $key): bool
    {
        $cacheFile = $this->getCacheFile($key);
        if (!is_file($cacheFile)) {
            return false;
        }

        $content = @file_get_contents($cacheFile);
        if ($content === false) {
            throw new \RuntimeException('Cannot read cache file: ' . $cacheFile);
        }

        // Try JSON format first
        if (str_starts_with(trim($content), '{')) {
            $data = json_decode($content, true);
            if ($data === null || !isset($data['expires'])) {
                return false;
            }
            if ($data['expires'] < time()) {
                @unlink($cacheFile);
                return false;
            }
            return true;
        }

        // Legacy PHP serialize format
        $decoded = @unserialize($content);
        if ($decoded === false || !isset($decoded['expires'])) {
            return false;
        }
        if ($decoded['expires'] < time()) {
            @unlink($cacheFile);
            return false;
        }

        return true;
    }

    /**
     * Remove a key from the cache.
     *
     * @param string $key The cache key.
     * @return bool True on success.
     */
    public function forget(string $key): bool
    {
        $file = $this->getCacheFile($key);
        if (file_exists($file)) {
            return @unlink($file);
        }
        return true;
    }

    /**
     * Remove all cached items.
     *
     * @return bool True on success.
     */
    public function flush(): bool
    {
        if (!is_dir($this->cacheDir)) {
            return true;
        }
        foreach (glob($this->cacheDir . '/*.cache') as $file) {
            @unlink($file);
        }
        return true;
    }

    /**
     * Get a value from the cache, or compute and cache it via the callback.
     *
     * @param string $key The cache key.
     * @param callable $callback Callable that returns the value to cache.
     * @param int|null $ttl Time-to-live in seconds.
     * @return mixed The cached or computed value.
     */
    public function remember(string $key, callable $callback, ?int $ttl = null): mixed
    {
        if ($this->has($key)) {
            return $this->get($key);
        }

        $value = $callback();
        $this->set($key, $value, $ttl);
        return $value;
    }
}
