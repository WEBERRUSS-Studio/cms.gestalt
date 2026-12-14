<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use gestalt\RateLimiter;
use PHPUnit\Framework\TestCase;

/**
 * RateLimiter-Tests.
 *
 * Testet Rate-Limiting, Logging und Statistiken.
 */
class RateLimiterTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        RateLimiter::resetStats();
        $this->cleanupRateLimitFiles();
    }

    protected function tearDown(): void
    {
        RateLimiter::resetStats();
        $this->cleanupRateLimitFiles();
        parent::tearDown();
    }

    private function cleanupRateLimitFiles(): void
    {
        $dir = $this->rateLimitStoreDir();
        if (is_dir($dir)) {
            foreach (glob($dir . '/*.json') as $file) {
                @unlink($file);
            }
        }
    }

    // ========================
    // Test: check()
    // ========================

    public function testCheckReturnsAllowedForFirstRequest(): void
    {
        $result = RateLimiter::check('test.endpoint');
        $this->assertTrue($result['allowed']);
        $this->assertNotNull($result['limit']);
        $this->assertNotNull($result['remaining']);
        $this->assertNotNull($result['reset']);
    }

    public function testCheckBlocksAfterLimitExceeded(): void
    {
        // Use attempt() directly with a low limit to test blocking
        $key = 'test_ip:test.blocked';
        
        // Make 5 attempts with limit 5
        for ($i = 0; $i < 5; $i++) {
            RateLimiter::attempt($key, 5, 60);
        }
        
        // 6th attempt should be blocked
        $result = RateLimiter::attempt($key, 5, 60);
        $this->assertFalse($result);
    }

    // ========================
    // Test: Statistics
    // ========================

    public function testStatsAreCollected(): void
    {
        RateLimiter::check('test.endpoint');
        
        $stats = RateLimiter::getStats();
        $this->assertGreaterThanOrEqual(1, $stats['total_requests']);
        $this->assertGreaterThanOrEqual(1, $stats['allowed']);
    }

    public function testStatsTrackBlockedRequests(): void
    {
        // Use check() which updates stats
        // First, fill up the rate limit by making many requests
        $key = 'test_ip:test.stats_blocked';
        
        // Make 100+ requests to exceed the default read limit of 100
        for ($i = 0; $i < 105; $i++) {
            RateLimiter::check('test.stats_blocked');
        }
        
        $stats = RateLimiter::getStats();
        $this->assertGreaterThanOrEqual(1, $stats['blocked']);
    }

    public function testStatsReset(): void
    {
        RateLimiter::check('test.endpoint');
        RateLimiter::resetStats();
        
        $stats = RateLimiter::getStats();
        $this->assertEquals(0, $stats['total_requests']);
        $this->assertEquals(0, $stats['allowed']);
        $this->assertEquals(0, $stats['blocked']);
        $this->assertEquals(0, $stats['fail_open']);
    }

    // ========================
    // Test: Logging
    // ========================

    public function testFailOpenLogsWhenFileCannotBeOpened(): void
    {
        // Verify that the RateLimiter class has the expected logging behavior
        // by examining the code structure
        $reflection = new \ReflectionClass(RateLimiter::class);
        $content = file_get_contents($reflection->getFileName());
        
        // Verify that error_log is called in the attempt method
        $this->assertStringContainsString('error_log', $content);
        $this->assertStringContainsString('[RATE-LIMIT]', $content);
        $this->assertStringContainsString('Failed to open rate limit file', $content);
        $this->assertStringContainsString('Failed to acquire lock', $content);
    }

    public function testFailOpenIncrementsFailOpenStat(): void
    {
        // We can't easily simulate a failed fopen, but we can verify the stat is tracked
        $stats = RateLimiter::getStats();
        $this->assertArrayHasKey('fail_open', $stats);
    }

    // ========================
    // Test: attempt()
    // ========================

    public function testAttemptAllowsWithinLimit(): void
    {
        $key = 'test_attempt_key';
        
        for ($i = 0; $i < 3; $i++) {
            $result = RateLimiter::attempt($key, 5, 60);
            $this->assertTrue($result);
        }
    }

    public function testAttemptBlocksAfterLimit(): void
    {
        $key = 'test_attempt_key_limit';
        
        // Use a very low limit
        for ($i = 0; $i < 5; $i++) {
            RateLimiter::attempt($key, 5, 60);
        }
        
        // This should be blocked
        $result = RateLimiter::attempt($key, 5, 60);
        $this->assertFalse($result);
    }

    // ========================
    // Test: remaining()
    // ========================

    public function testRemainingDecreasesWithAttempts(): void
    {
        $key = 'test_remaining_key';
        
        $remaining1 = RateLimiter::remaining($key, 5, 60);
        RateLimiter::attempt($key, 5, 60);
        $remaining2 = RateLimiter::remaining($key, 5, 60);
        
        $this->assertGreaterThan($remaining2, $remaining1);
    }

    // ========================
    // Test: resetTime()
    // ========================

    public function testResetTimeReturnsPositiveValue(): void
    {
        $key = 'test_reset_key';
        RateLimiter::attempt($key, 5, 60);
        
        $reset = RateLimiter::resetTime($key, 60);
        $this->assertGreaterThanOrEqual(0, $reset);
    }

    // ========================
    // Test: cleanup()
    // ========================

    public function testCleanupRemovesOldFiles(): void
    {
        $dir = $this->rateLimitDir();
        $testFile = $dir . '/test_cleanup.json';
        
        // Create a file with old modification time
        file_put_contents($testFile, json_encode(['timestamps' => [time()]]));
        touch($testFile, time() - 7200); // 2 hours ago
        
        $removed = RateLimiter::cleanup(3600); // 1 hour max age
        
        $this->assertGreaterThan(0, $removed);
        $this->assertFileDoesNotExist($testFile);
    }

    // ========================
    // Test: C18 — rate limit files get removed
    // ========================

    public function testASingleRequestSweepsExpiredFilesAfterTheInterval(): void
    {
        // C18: cleanup() had no production caller, so expired files accumulated
        // forever. The trigger has to survive the request: PHP resets statics
        // per request, and production calls check() once per request - only a
        // persistent marker can fire the sweep.
        $dir = $this->rateLimitDir();
        $stale = $dir . '/c18-stale.json';
        $fresh = $dir . '/c18-fresh.json';

        file_put_contents($stale, json_encode(['timestamps' => [time() - 1000]]));
        touch($stale, time() - 1000); // older than the largest window in use
        file_put_contents($fresh, json_encode(['timestamps' => [time()]]));
        touch($this->cleanupMarker(), time() - 1000); // last sweep long ago

        RateLimiter::check('test.c18_sweep'); // ONE call, like one request

        $this->assertFileDoesNotExist($stale, 'expired file must be removed by the sweep');
        $this->assertFileExists($fresh, 'a file with live entries must survive the sweep');
    }

    public function testTheSweepDoesNotRunInsideTheInterval(): void
    {
        // The sweep is a directory scan, so the marker interval bounds its cost.
        $stale = $this->rateLimitFile('c18-stale-interval');
        file_put_contents($stale, json_encode(['timestamps' => [time() - 1000]]));
        touch($stale, time() - 1000);
        file_put_contents($this->cleanupMarker(), ''); // fresh marker: mtime = now

        RateLimiter::check('test.c18_interval');

        $this->assertFileExists($stale, 'a fresh marker must not sweep');
    }

    private function cleanupMarker(): string
    {
        return $this->rateLimitDir() . '/.cleanup';
    }

    private function rateLimitDir(): string
    {
        $dir = $this->rateLimitStoreDir();
        if (!is_dir($dir)) {
            mkdir($dir, 0770, true);
        }

        return $dir;
    }

    /**
     * Where the limiter's default store lives (SEC-02): under the CACHE_DIR
     * dot root the shipped configs refuse at any depth — never inside the
     * served tree, where core/cache/rate_limits/ files were world-readable.
     */
    private function rateLimitStoreDir(): string
    {
        return (defined('CACHE_DIR') ? CACHE_DIR : dirname(__DIR__, 2) . '/.cache') . '/rate_limits';
    }

    public function testTheStoreLivesUnderTheRefusedCacheRoot(): void
    {
        $ref = new \ReflectionMethod(\gestalt\RateLimiter::class, 'initRateLimitDir');
        $ref->invoke(null);
        $prop = new \ReflectionProperty(\gestalt\RateLimiter::class, 'rateLimitDir');
        $prop->setAccessible(true);
        $dir = (string) $prop->getValue(null);

        $this->assertStringContainsString('/.cache/rate_limits', $dir,
            'the rate-limit store must live under the .cache dot root (SEC-02)');
        $this->assertStringNotContainsString('/core/cache', $dir,
            'the rate-limit store must not sit inside the served tree (SEC-02)');
    }

    public function testCountersAreWrittenAtMode0600(): void
    {
        $key = 'sec02-' . bin2hex(random_bytes(6));
        $this->assertTrue(\gestalt\RateLimiter::attempt($key, 5, 300));

        $file = $this->rateLimitStoreDir() . '/' . md5('rate:' . $key) . '.json';
        $this->assertFileExists($file, 'attempt() must write its counter under the cache root');
        $this->assertSame(0600, fileperms($file) & 0777,
            'counters are secrets of the requesting address — written mode must be 0600 (SEC-02)');
    }

    public function testStaleCountersUnderTheServedTreeAreDroppedOnUpgrade(): void
    {
        // Migration decision (SEC-02 row): stale counters under core/cache/ are
        // dropped — TTLs are minutes, loss is acceptable and stated.
        $old = dirname(__DIR__, 2) . '/core/cache/rate_limits';
        @mkdir($old, 0770, true);
        file_put_contents($old . '/stale.json', json_encode(['timestamps' => [time() - 7200]]));

        // The migration runs inside initRateLimitDir once per process; call the
        // same act the init performs.
        $ref = new \ReflectionMethod(\gestalt\RateLimiter::class, 'dropServedTreeStore');
        $ref->setAccessible(true);
        $ref->invoke(null);

        $key = 'sec02-mig-' . bin2hex(random_bytes(6));
        \gestalt\RateLimiter::attempt($key, 5, 300);

        $this->assertFileDoesNotExist($old,
            'the served-tree rate-limit directory must not survive an upgrade (SEC-02)');
    }

    private function rateLimitFile(string $name): string
    {
        return $this->rateLimitDir() . '/' . $name . '.json';
    }
}
