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
     * Identity of the content root this cache instance belongs to.
     *
     * Why this exists: the key grammar of the content caches names a collection and a file,
     * not the directory they live in - 'entry:<collection>:<file>:<locale>',
     * 'collection:entries:<name>:<locale>', 'page:content:<slug>'. Two roots therefore mint the
     * same key: a test fixture copy under tests/tmp/ and the real content/, or one checkout seen
     * through two mount paths. Whichever process wrote first decides what the other one reads -
     * an entry list whose 'directory' points into the fixture, or an entry whose 'mtime' is the
     * fixture's. The live render then resolves entries to a path that does not exist and renders
     * empty fields (measured: frontpage cards without copy and with an empty cover file name).
     * Namespacing the file name by the root makes a cross-root collision impossible while the
     * keys themselves - and every forget() call that builds one - stay unchanged.
     */
    protected string $rootKey;

    /**
     * Constructor.
     *
     * @param string|null $cacheDir Directory for cache files. Defaults to the CACHE_DIR constant,
     *                              falling back to BASE_PATH/.cache (CACHE_DIR is the single
     *                              address: the test bootstrap points it at tests/tmp/.cache so a
     *                              suite run can never write into the live runtime cache).
     * @param int $defaultTtl Default time-to-live in seconds.
     * @param string|null $rootKey Root identity override (tests). Defaults to CONTENT_DIR,
     *                             falling back to BASE_PATH.
     */
    public function __construct(?string $cacheDir = null, int $defaultTtl = 3600, ?string $rootKey = null)
    {
        $base = defined('BASE_PATH') ? BASE_PATH : __DIR__ . '/../../';
        $this->cacheDir = $cacheDir ?? (defined('CACHE_DIR') ? CACHE_DIR : $base . '/.cache');
        $this->defaultTtl = $defaultTtl;
        $this->rootKey = self::resolveRootKey($rootKey, $base);
        $this->ensureCacheDir();
    }

    /**
     * Resolve the root identity used to namespace cache file names.
     */
    protected static function resolveRootKey(?string $root, string $fallbackBase): string
    {
        $root = $root ?? (defined('CONTENT_DIR') ? CONTENT_DIR : $fallbackBase);
        $real = @realpath((string) $root);
        return md5($real !== false ? $real : (string) $root);
    }

    /**
     * Directory this cache instance writes to.
     */
    public function getCacheDir(): string
    {
        return $this->cacheDir;
    }

    /**
     * Root identity this cache instance namespaces its file names with.
     */
    public function getRootKey(): string
    {
        return $this->rootKey;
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
     *
     * An unusable store is a degraded mode, not a fatal error (QUALITY-75):
     * the corrupt-cache-FILE posture (miss, never fatal — the unlink-on-
     * garbage below) extends to the store itself. A permission accident
     * must not answer every request with a 500-wave; from here every
     * operation misses naturally (the file functions handle a missing
     * directory) and the alarm is one named log line.
     */
    protected function ensureCacheDir(): void
    {
        if (!is_dir($this->cacheDir)) {
            if (!@mkdir($this->cacheDir, 0700, true) && !is_dir($this->cacheDir)) {
                Log::warning('Cache store unavailable, running uncached: ' . $this->cacheDir);
            }
        }
    }

    /**
     * Get the cache file path for a given key.
     *
     * The file name is derived from root + key, not from the key alone: two roots sharing one
     * cache directory must not share one entry (see $rootKey).
     */
    protected function getCacheFile(string $key): string
    {
        return $this->cacheDir . '/' . md5($this->rootKey . '|' . $key) . '.cache';
    }

    /**
     * Tag index file of one tag, namespaced by the same root identity.
     *
     * The root is a separate path segment (not folded into the hash) because removeKeyFromTags()
     * has to find THIS root's indices by globbing - a shared glob over every index in the
     * directory would let one root delete a key out of another root's index, and an index that
     * empties that way is unlinked: the other root silently loses its ability to invalidate.
     */
    protected function getTagFile(string $tag): string
    {
        return $this->cacheDir . '/tags_' . $this->rootKey . '_' . md5($tag) . '.json';
    }

    /**
     * Encode a value for cache storage using JSON.
     *
     * @param mixed $value The value to encode.
     * @return string The encoded JSON string.
     */
    protected function encodeValue(mixed $value): string
    {
        // Objects may not serialize well — the two extra guards this used to
        // carry (is_scalar/is_array on an is_object-narrowed value) were
        // provably dead: an object is neither scalar nor array, by definition.
        if (is_object($value)) {
            $value = (string)$value;
        }
        return json_encode([
            '__type__' => get_debug_type($value),
            '__value__' => $value,
        ], JSON_THROW_ON_ERROR);
    }

    /**
     * Decode a value from cache storage.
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
                // The ceiling stays; the silence goes (QUALITY-74). The
                // collection list-cache blob crosses 1 MB at a few thousand
                // entries and its caller ignores the return value — a plain
                // false there means the cache quietly stops existing and
                // every request re-parses every file. 0068's posture: the
                // first refusal of a key in a window logs, further ones
                // count silently, the next window's line carries the count.
                self::alarmOversized($key, strlen($sizeCheck), $maxSize);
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
     * Bounded alarm for the 1 MB refusal (QUALITY-74, 0068's pattern): one
     * line per key per window, the suppressed count carried into the next
     * window's line — a dead cache may be loud, but it must not flood the
     * log an operator reads on exactly the request path it slows down.
     * The line names key, size and ceiling — never the payload (the house
     * privacy posture for log lines).
     *
     * @var array<string, array{start:int, suppressed:int}>
     */
    private static array $oversizeAlarms = [];

    private const OVERSIZE_ALARM_WINDOW = 60;

    private static function alarmOversized(string $key, int $size, int $ceiling): void
    {
        $now = time();
        $state = self::$oversizeAlarms[$key] ?? null;

        if ($state === null || $now - $state['start'] >= self::OVERSIZE_ALARM_WINDOW) {
            $suppressed = $state['suppressed'] ?? 0;
            self::$oversizeAlarms[$key] = ['start' => $now, 'suppressed' => 0];
            Log::warning(sprintf(
                'Cache value refused: key %s encodes to %d bytes, over the %d-byte ceiling — reads of this key run uncached%s',
                $key,
                $size,
                $ceiling,
                $suppressed > 0 ? " (previous window suppressed {$suppressed} further refusals)" : ''
            ));
            return;
        }

        self::$oversizeAlarms[$key]['suppressed']++;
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
            return false; // unreadable/corrupt cache file — treat as miss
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

        return false;
    }

    /**
     * Remove a key from the cache (also cleans up tag indices).
     *
     * @param string $key The cache key.
     * @return bool True on success.
     */
    public function forget(string $key): bool
    {
        $this->removeKeyFromTags($key);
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

    /**
     * Store a value in the cache with associated tags.
     *
     * Tags allow granular invalidation: calling forgetTag() with a tag
     * will remove all cache entries associated with that tag.
     *
     * @param string $key The cache key.
     * @param mixed $value The value to store.
     * @param array $tags Array of tag strings.
     * @param int|null $ttl Time-to-live in seconds.
     * @return bool True on success, false on failure.
     */
    public function setWithTags(string $key, mixed $value, array $tags, ?int $ttl = null): bool
    {
        $result = $this->set($key, $value, $ttl);
        if (!$result) {
            return false;
        }

        foreach ($tags as $tag) {
            $this->addTag($tag, $key);
        }

        return true;
    }

    /**
     * Add a cache key to a tag's index.
     *
     * @param string $tag The tag name.
     * @param string $key The cache key to associate with the tag.
     */
    protected function addTag(string $tag, string $key): void
    {
        $tagFile = $this->getTagFile($tag);
        $this->withTagLock($tagFile, function (array $keys) use ($key): array {
            if (in_array($key, $keys, true)) {
                return $keys;
            }
            $keys[] = $key;
            return $keys;
        });
    }

    /**
     * Read-modify-write a tag index file under an exclusive, stable lock.
     *
     * The lock is a sidecar, not the index inode: an empty index may be
     * unlinked and recreated by a concurrent writer, and a lock on the old
     * inode would then exclude nobody. The sidecar stays in place, so addition,
     * removal and empty-index cleanup all serialize on the same lock.
     *
     * Tag indices are a best-effort invalidation optimization: on any I/O
     * failure we silently skip rather than failing the cache operation.
     *
     * @param string $tagFile Path of the tag index file.
     * @param callable $mutator Receives the current key array, returns the new key array.
     * @return void
     */
    protected function withTagLock(string $tagFile, callable $mutator): void
    {
        $lock = @fopen($tagFile . '.lock', 'c');
        if ($lock === false) {
            return;
        }

        if (!flock($lock, LOCK_EX)) {
            fclose($lock);
            return;
        }

        try {
            $content = is_file($tagFile) ? @file_get_contents($tagFile) : '';
            if ($content === false) {
                return;
            }
            $keys = trim($content) !== ''
                ? (json_decode($content, true) ?: [])
                : [];
            $keys = is_array($keys) ? array_values(array_map('strval', $keys)) : [];
            $newKeys = $mutator($keys);
            if (!is_array($newKeys)) {
                return;
            }
            $newKeys = array_values($newKeys);

            // Cleanup belongs inside the same critical section as the
            // read-modify-write. Unlinking after releasing the lock would let
            // a concurrent addTag() recreate the index and then get unlinked.
            if ($newKeys === []) {
                if (file_exists($tagFile)) {
                    @unlink($tagFile);
                }
                return;
            }
            if ($newKeys === $keys) {
                return;
            }

            $encoded = json_encode($newKeys);
            if ($encoded !== false) {
                atomicFilePutContents($tagFile, $encoded);
            }
        } catch (\Throwable $e) {
            // Best-effort index — never fail the cache operation
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /**
     * Remove a cache key from all tag indices.
     *
     * @param string $key The cache key to remove from tags.
     */
    protected function removeKeyFromTags(string $key): void
    {
        foreach (glob($this->cacheDir . '/tags_' . $this->rootKey . '_*.json') ?: [] as $tagFile) {
            // withTagLock() also performs empty-index cleanup while holding
            // the sidecar lock, so no unlocked unlink can erase a new key.
            $this->withTagLock($tagFile, function (array $keys) use ($key): array {
                return array_values(array_filter($keys, fn ($k) => $k !== $key));
            });
        }
    }

    /**
     * Invalidate all cache entries associated with a tag.
     *
     * @param string $tag The tag to invalidate.
     * @return int Number of cache entries removed.
     */
    public function forgetTag(string $tag): int
    {
        $tagFile = $this->getTagFile($tag);
        $keys = [];

        // Take a coherent snapshot, then release the lock before calling
        // forget(): forget() removes the key from every tag index and must not
        // recursively acquire this tag's lock. Each removal preserves any key
        // added to the snapshot's index in the meantime.
        $this->withTagLock($tagFile, static function (array $current) use (&$keys): array {
            $keys = $current;
            return $current;
        });

        $count = 0;
        foreach ($keys as $key) {
            if ($this->forget($key)) {
                $count++;
            }
        }

        // Do not unlink the index here. removeKeyFromTags() has already
        // removed each invalidated key under the sidecar lock; an unconditional
        // unlink could delete a concurrently added key's new index.
        return $count;
    }

    /**
     * Get cache statistics.
     *
     * @return array Statistics including hits, misses, entry count, and total size.
     */
    public function getStats(): array
    {
        $files = glob($this->cacheDir . '/*.cache') ?: []; // degraded store: no files, no warning
        $totalSize = 0;
        $count = 0;
        foreach ($files as $file) {
            $totalSize += filesize($file);
            $count++;
        }

        return [
            'entries' => $count,
            'size' => $totalSize,
            'size_human' => $this->formatSize($totalSize),
            'cache_dir' => $this->cacheDir,
        ];
    }

    /**
     * Format a byte count as a human-readable string.
     *
     * @param int $bytes Number of bytes.
     * @return string Human-readable size (e.g. "1.5 MB").
     */
    protected function formatSize(int $bytes): string
    {
        if ($bytes < 1024) return $bytes . ' B';
        if ($bytes < 1048576) return round($bytes / 1024, 1) . ' KB';
        if ($bytes < 1073741824) return round($bytes / 1048576, 1) . ' MB';
        return round($bytes / 1073741824, 1) . ' GB';
    }
}
