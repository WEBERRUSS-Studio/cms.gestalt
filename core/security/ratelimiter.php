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
     * Default rate limit configuration.
     */
    private const DEFAULT_READ_LIMIT = 100;
    private const DEFAULT_READ_WINDOW = 60;
    private const DEFAULT_WRITE_LIMIT = 30;
    private const DEFAULT_WRITE_WINDOW = 60;

    /**
     * Directory maintenance (C18): at most one sweep per this many seconds.
     */
    private const CLEANUP_MIN_INTERVAL = 300;

    /** Rate limiter statistics. */
    private static array $stats = [
        'total_requests' => 0,
        'allowed' => 0,
        'blocked' => 0,
        'fail_open' => 0,
    ];

    /**
     * The per-address front of the limiter: keys the endpoint to the client
     * address (C37) and counts it. @return array{allowed: bool, limit: int, remaining: int, reset: int, retryAfter?: int}
     */
    public static function check(string $endpoint, bool $isWrite = false): array
    {
        self::$stats['total_requests']++;
        $ip = self::clientIp();
        $key = $ip . ':' . $endpoint;

        // Determine rate limit based on endpoint type
        if ($isWrite) {
            $limit = self::DEFAULT_WRITE_LIMIT;
            $window = self::DEFAULT_WRITE_WINDOW;
        } else {
            $limit = self::DEFAULT_READ_LIMIT;
            $window = self::DEFAULT_READ_WINDOW;
        }

        return self::checkBucket($key, $limit, $window);
    }

    /**
     * check()'s counting half, on the caller's own key: named buckets (the MCP
     * call leg, issue #578) answer with the SAME info, so applyHeaders and the
     * 429 body answer identically everywhere.
     * @return array{allowed: bool, limit: int, remaining: int, reset: int, retryAfter?: int}
     */
    public static function checkBucket(string $key, int $limit, int $window): array
    {
        // Check if rate limited
        $allowed = self::attempt($key, $limit, $window);
        $remaining = max(0, $limit - count(self::getCurrentTimestamps($key, $window)));
        $reset = self::resetTime($key, $window);

        // Update statistics
        if ($allowed) {
            self::$stats['allowed']++;
        } else {
            self::$stats['blocked']++;
        }

        // The rate_limits directory must not grow monotonically (C18).
        self::maybeCleanup();

        $result = [
            'allowed' => $allowed,
            'limit' => $limit,
            'remaining' => $remaining,
            'reset' => $reset,
        ];

        if (!$allowed) {
            $result['retryAfter'] = $reset;
        }

        return $result;
    }

    /**
     * Apply rate limiting headers to the response.
     *
     * @param array $rateInfo The rate limit info from check().
     * @return void
     */
    public static function applyHeaders(array $rateInfo): void
    {
        header('X-RateLimit-Limit: ' . $rateInfo['limit']);
        header('X-RateLimit-Remaining: ' . $rateInfo['remaining']);
        header('X-RateLimit-Reset: ' . (time() + $rateInfo['reset']));

        if (!$rateInfo['allowed']) {
            header('Retry-After: ' . ($rateInfo['retryAfter'] ?? $rateInfo['reset']));
        }
    }

    /**
     * Handle rate limit exceeded response.
     *
     * @param string $endpoint The endpoint that was rate limited.
     * @return never
     */
    public static function handleExceeded(string $endpoint, bool $isWrite = false): void
    {
        $window = $isWrite ? self::DEFAULT_WRITE_WINDOW : self::DEFAULT_READ_WINDOW;

        http_response_code(429);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'success' => false,
            'message' => 'Too many requests. Please try again later.',
            'errors' => [], // ONE envelope (issue #578); rate_limit rides beside it
            'rate_limit' => [
                'endpoint' => $endpoint,
                'retry_after' => self::resetTime(self::clientIp() . ':' . $endpoint, $window),
            ],
        ]);
        exit;
    }

    /**
     * The address this request should be attributed to - the one door every
     * rate-limit key in the product goes through.
     *
     * Default: REMOTE_ADDR, the peer of the PHP process. `X-Forwarded-For` is
     * believed only when that peer is a proxy the site declared in
     * `site/config.php` -> `security.trusted_proxies` (a list of addresses or
     * CIDRs; empty = never believed). Then the chain is walked RIGHT to LEFT and
     * the first entry that is not itself a declared proxy is the client: a proxy
     * can only lie about hops to the left of itself, so the entry it appends is
     * the only one worth reading, and everything after it is either another
     * proxy we run or the client.
     *
     * Why not the previous shape (C37, 2026-10-26): with the boolean
     * `TRUSTED_PROXY` defined, the code took the **leftmost** X-Forwarded-For
     * entry - the one entry the client always controls - so the flag did not
     * enable correct attribution, it let any request pick its own bucket and
     * walk past the limit. Without the flag (the shipped state) every visitor
     * behind one proxy shared a single bucket, because REMOTE_ADDR is the proxy:
     * the login limit (`api/login.php`, 5 per 300 s) and the password gate
     * (10 per 60 s) then lock out the whole site after a handful of attempts by
     * unrelated people. The same shape in the presence relay
     * (`ops/presence-ws-rs/src/main.rs`) already walks right to left.
     *
     * @return string The client address.
     */
    public static function clientIp(): string
    {
        $remote = (string) ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');
        $trusted = self::trustedProxies();

        if ($trusted === [] || !self::ipInList($remote, $trusted)) {
            return $remote;
        }

        foreach (array_reverse(array_map('trim', explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? '')))) as $hop) {
            if ($hop === '' || filter_var($hop, FILTER_VALIDATE_IP) === false) {
                continue;   // not an address: a junk hop is not a client either
            }
            if (!self::ipInList($hop, $trusted)) {
                return $hop;
            }
        }

        // Every hop is a proxy we declared: the peer is the honest answer.
        return $remote;
    }

    /**
     * Declared proxies from `security.trusted_proxies` (site config).
     * A comma-separated string is accepted too, so one line in config works.
     *
     * @return list<string> addresses/CIDRs; empty means XFF is never believed
     */
    private static function trustedProxies(): array
    {
        $raw = function_exists('config') ? config('security.trusted_proxies', []) : [];
        if (is_string($raw)) {
            $raw = explode(',', $raw);
        }
        if (!is_array($raw)) {
            return [];
        }

        $out = [];
        foreach ($raw as $entry) {
            $entry = trim((string) $entry);
            if ($entry !== '') {
                $out[] = $entry;
            }
        }
        return $out;
    }

    /**
     * Address match against a list of bare addresses and CIDRs, v4 and v6.
     * No extension, no string-prefix tricks ("10.0.0.1" must not match
     * "10.0.0.10").
     */
    private static function ipInList(string $ip, array $list): bool
    {
        $bin = inet_pton($ip);
        if ($bin === false) {
            return false;
        }

        foreach ($list as $entry) {
            if (!str_contains($entry, '/')) {
                $one = inet_pton($entry);
                if ($one !== false && $one === $bin) {
                    return true;
                }
                continue;
            }

            [$net, $bits] = explode('/', $entry, 2);
            $netBin = inet_pton($net);
            if ($netBin === false || strlen($netBin) !== strlen($bin)) {
                continue;   // family mismatch: a v4 range never matches a v6 peer
            }
            $bits = (int) $bits;
            if ($bits < 0 || $bits > strlen($netBin) * 8) {
                continue;
            }
            $bytes = intdiv($bits, 8);
            if ($bytes > 0 && substr($netBin, 0, $bytes) !== substr($bin, 0, $bytes)) {
                continue;
            }
            $rest = $bits % 8;
            if ($rest === 0) {
                return true;
            }
            $mask = (0xFF << (8 - $rest)) & 0xFF;
            if ((ord($netBin[$bytes]) & $mask) === (ord($bin[$bytes]) & $mask)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Directory where rate limit files are stored.
     *
     * @var string
     */
    protected static string $rateLimitDir;

    /**
     * Get current timestamps for a key (without modifying).
     *
     * @param string $key The rate limit key.
     * @param int $window The time window in seconds.
     * @return array<int> Array of timestamps.
     */
    private static function getCurrentTimestamps(string $key, int $window): array
    {
        self::initRateLimitDir();

        $now = time();
        $key = 'rate:' . $key;
        $timestamps = self::loadRateLimitData($key);
        $cutoff = $now - $window;
        return array_values(array_filter($timestamps, fn($t) => (int)$t > $cutoff));
    }

    /**
     * Initialize the rate limiter directory.
     *
     * @return void
     */
    protected static function initRateLimitDir(): void
    {
        if (!isset(self::$rateLimitDir)) {
            // SEC-02 (audit F4): the store used to sit at BASE_PATH/core/cache/
            // rate_limits — inside the served tree, files at umask mode, and
            // the shipped nginx served .json happily. The dot root CACHE_DIR
            // (BASE_PATH/.cache) is the one cache home both shipped configs
            // already refuse at any depth, and the same place auth-credentials
            // and the preview keys already keep their state (the relocation
            // logic of the preview-key fix).
            $base = defined('CACHE_DIR')
                ? CACHE_DIR
                : (defined('BASE_PATH') ? BASE_PATH . '/.cache' : __DIR__ . '/../../.cache');
            self::$rateLimitDir = $base . '/rate_limits';
            if (!is_dir(self::$rateLimitDir)) {
                mkdir(self::$rateLimitDir, 0770, true);
            }
            self::dropServedTreeStore();
        }
    }

    /**
     * Upgrade migration (SEC-02): stale counters under core/cache/rate_limits
     * are dropped. The decision is on the board row — window TTLs are minutes,
     * so losing the old files costs a few extra seconds of fresh counters and
     * the served tree keeps no limiter state at all.
     */
    private static function dropServedTreeStore(): void
    {
        $old = (defined('BASE_PATH') ? BASE_PATH : dirname(__DIR__, 2)) . '/core/cache/rate_limits';
        if (!is_dir($old)) {
            return;
        }
        // scandir, not glob('*'): the sweep's dot marker (.cleanup) must go too,
        // or the served-tree directory survives the migration name-hidden.
        foreach ((array) scandir($old) as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $file = $old . '/' . $entry;
            if (is_file($file)) {
                @unlink($file);
            }
        }
        @rmdir($old);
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
     * Run cleanup() from a trigger that survives the request.
     *
     * A counter cannot live in a static: PHP resets statics per request and
     * production calls check() once per request, so a modulo threshold is never
     * reached (measured: 100 requests, zero sweeps). The marker file's mtime is
     * the persistent clock. LOCK_NB means a concurrent process is already
     * sweeping, so the per-request cost is one fopen + flock + stat.
     *
     * A file whose mtime is older than the largest window in use can hold no
     * live entry, so that age is the sweep's cut-off.
     */
    private static function maybeCleanup(): void
    {
        self::initRateLimitDir();

        $marker = self::$rateLimitDir . '/.cleanup';
        $handle = @fopen($marker, 'c');
        if ($handle === false) {
            return; // maintenance is best-effort: never fail a request over it
        }

        if (!flock($handle, LOCK_EX | LOCK_NB)) {
            fclose($handle);
            return;
        }

        clearstatcache(true, $marker);
        if (time() - (int) @filemtime($marker) >= self::CLEANUP_MIN_INTERVAL) {
            self::cleanup(Config::RATE_LIMIT_API_WINDOW);
            @touch($marker);
        }

        flock($handle, LOCK_UN);
        fclose($handle);
    }

    /**
     * Write timestamps to an already-open and locked file resource.
     *
     * Truncates the file, writes JSON-encoded timestamps, flushes, and closes the handle.
     * After this call, the resource handle is closed and the flock is released.
     *
     * @param resource $resource An open file handle (opened with 'c+'), held under LOCK_EX.
     * @param array<int> $timestamps Array of timestamps to write.
     */
    private static function writeTimestamps($resource, array $timestamps): void
    {
        ftruncate($resource, 0);
        fseek($resource, 0);
        fwrite($resource, json_encode(['timestamps' => $timestamps], JSON_THROW_ON_ERROR));
        fflush($resource);
        fclose($resource);  // fclose automatically releases the flock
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
        $resource = @fopen($file, 'c+');
        if ($resource === false) {
            self::$stats['fail_open']++;
            RateLimitAlarm::raise('cannot open counter file', $file);
            return true; // fail open, loudly but bounded — Decision 0068
        }

        // SEC-02: mode before content. `c+` creates at umask rights (0644 on a
        // stock host), and the counter file names another address's exact
        // lockout timestamps — so the mode is tightened the instant the handle
        // exists, before any byte is written, and re-tightened on every use
        // (the preview-key discipline in core/security/preview.php).
        @chmod($file, 0600);

        if (!flock($resource, LOCK_EX)) {
            self::$stats['fail_open']++;
            fclose($resource);
            RateLimitAlarm::raise('cannot lock counter file', $file);
            return true; // fail open, loudly but bounded — Decision 0068
        }

        // Load existing timestamps (under lock)
        fseek($resource, 0); // Reset file pointer to beginning
        $content = stream_get_contents($resource);
        if ($content === false) {
            $content = '';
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

    /**
     * Get rate limiter statistics.
     *
     * @return array{total_requests: int, allowed: int, blocked: int, fail_open: int}
     */
    public static function getStats(): array
    {
        return self::$stats;
    }

    /**
     * Reset rate limiter statistics.
     */
    public static function resetStats(): void
    {
        self::$stats = [
            'total_requests' => 0,
            'allowed' => 0,
            'blocked' => 0,
            'fail_open' => 0,
        ];
        // The alarm window is process state like the stats are — a fresh
        // process starts with no alarm debt (Decision 0068).
        RateLimitAlarm::reset();
    }
}
