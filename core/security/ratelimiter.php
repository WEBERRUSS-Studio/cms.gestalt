<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - Rate Limiter
 *
 * Provides rate limiting for API endpoints and login attempts.
 * Uses file-based storage in the cache directory for persistence across requests
 * and processes.
 */

class RateLimiter
{
    /**
     * Directory where rate limit files are stored.
     *
     * @var string
     */
    protected static string $rateLimitDir;

    /**
     * Initialize the rate limiter directory.
     *
     * @return void
     */
    protected static function initRateLimitDir(): void
    {
        if (!isset(self::$rateLimitDir)) {
            $cacheDir = defined('BASE_PATH') ? BASE_PATH . '/core/cache' : __DIR__ . '/../cache';
            self::$rateLimitDir = $cacheDir . '/rate_limits';
            if (!is_dir(self::$rateLimitDir)) {
                mkdir(self::$rateLimitDir, 0770, true);
            }
        }
    }

    /**
     * Get the file path for a given rate limit key.
     *
     * @param string $key The rate limit key.
     * @return string The file path.
     */
    protected static function getRateLimitFile(string $key): string
    {
        return self::$rateLimitDir . '/' . md5($key) . '.json';
    }

    /**
     * Load rate limit data from file for a given key.
     * Returns an array of timestamps (sliding window entries).
     *
     * @param string $key The rate limit key.
     * @return array<int> Array of timestamps.
     */
    protected static function loadRateLimitData(string $key): array
    {
        $file = self::getRateLimitFile($key);
        if (!file_exists($file)) {
            return [];
        }

        $content = file_get_contents($file);
        if ($content === false) {
            return [];
        }

        $data = json_decode($content, true);
        if (!is_array($data) || !isset($data['timestamps'])) {
            return [];
        }

        return $data['timestamps'];
    }

    /**
     * Save rate limit data to file for a given key.
     *
     * @param string $key The rate limit key.
     * @param array<int> $timestamps Array of timestamps.
     * @return bool True on success.
     */
  private static function writeTimestamps(&$resource, array $timestamps): void
    {
        ftruncate($resource, 0);
        fseek($resource, 0);
        fwrite($resource, json_encode(['timestamps' => $timestamps], JSON_THROW_ON_ERROR));
        fflush($resource);
        flock($resource, LOCK_UN);
        fclose($resource);
    }

    /**
     * Record a rate limit attempt and check if it's within limits.
     * Uses sliding window with file-based persistence.
     *
     * @param string $key Unique identifier for the rate limit (e.g., IP address).
     * @param int $maxAttempts Maximum number of allowed attempts in the window.
     * @param int $window Time window in seconds (default 300 = 5 minutes).
     * @return bool True if the attempt is allowed, false if rate limited.
     */
   public static function attempt(string $key, int $maxAttempts = 5, int $window = 300): bool
    {
        self::initRateLimitDir();

        $now = time();
        $key = 'rate:' . $key;
        $file = self::getRateLimitFile($key);

        // Acquire exclusive lock for the entire load-check-save cycle to prevent race conditions.
        $resource = @fopen($file, 'c');
        if ($resource === false) {
            return true; // Cannot open file — allow and fail silently
        }

        if (!flock($resource, LOCK_EX)) {
            fclose($resource);
            return true; // Cannot lock — allow and fail silently
        }

        // Load existing timestamps (under lock)
        $content = '';
        fseek($resource, 0);
        while (!feof($resource)) {
            $chunk = fread($resource, 8192);
            if ($chunk === false) break;
            $content .= $chunk;
        }

        $timestamps = [];
        if (trim($content) !== '') {
            $data = json_decode($content, true);
            if (is_array($data) && isset($data['timestamps']) && is_array($data['timestamps'])) {
                $timestamps = $data['timestamps'];
            }
        }

        // Clean up expired entries
        $cutoff = $now - $window;
        $timestamps = array_values(array_filter($timestamps, fn($t) => (int)$t > $cutoff));

        // Check if limit exceeded
        if (count($timestamps) >= $maxAttempts) {
            self::writeTimestamps($resource, $timestamps);
            return false;
        }

        // Add new timestamp and save
        $timestamps[] = $now;
        self::writeTimestamps($resource, $timestamps);

        return true;
    }

    /**
     * Get the number of remaining attempts for a given key.
     *
     * @param string $key Unique identifier for the rate limit.
     * @param int $maxAttempts Maximum number of allowed attempts in the window.
     * @param int $window Time window in seconds (default 300 = 5 minutes).
     * @return int Number of remaining attempts.
     */
    public static function remaining(string $key, int $maxAttempts = 5, int $window = 300): int
    {
        self::initRateLimitDir();

        $now = time();
        $key = 'rate:' . $key;

        $timestamps = self::loadRateLimitData($key);
        $cutoff = $now - $window;
        $timestamps = array_values(array_filter($timestamps, fn($t) => $t > $cutoff));

        return max(0, $maxAttempts - count($timestamps));
    }

    /**
     * Get the number of seconds until the rate limit window resets.
     *
     * @param string $key Unique identifier for the rate limit.
     * @param int $window Time window in seconds (default 300 = 5 minutes).
     * @return int Seconds remaining until the window resets.
     */
    public static function resetTime(string $key, int $window = 300): int
    {
        self::initRateLimitDir();

        $now = time();
        $key = 'rate:' . $key;

        $timestamps = self::loadRateLimitData($key);
        $cutoff = $now - $window;
        $timestamps = array_values(array_filter($timestamps, fn($t) => $t > $cutoff));

        if (empty($timestamps)) {
            return 0;
        }

        // The oldest timestamp in the window determines when the first slot opens
        $oldest = min($timestamps);
        return max(0, $window - ($now - $oldest));
    }

    /**
     * Remove expired rate limit files.
     * Should be called periodically to prevent disk bloat.
     *
     * @param int $maxAge Maximum age in seconds for rate limit entries (default: 1 hour).
     * @return int Number of files removed.
     */
    public static function cleanup(int $maxAge = 3600): int
    {
        self::initRateLimitDir();

        if (!is_dir(self::$rateLimitDir)) {
            return 0;
        }

        $removed = 0;
        foreach (glob(self::$rateLimitDir . '/*.json') as $file) {
            if (filemtime($file) < (time() - $maxAge)) {
                @unlink($file);
                $removed++;
            }
        }

        return $removed;
    }
}
