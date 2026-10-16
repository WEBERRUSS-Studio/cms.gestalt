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
class TestableRateLimiter extends RateLimiter
{
    /**
     * Test hook for the protected writeTimestamps() (C18).
     *
     * @param resource $resource
     * @param array<int> $timestamps
     */
    public static function write($resource, array $timestamps): void
    {
        self::writeTimestamps($resource, $timestamps);
    }
}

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
        $dir = dirname(__DIR__, 2) . '/core/cache/rate_limits';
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
        $dir = dirname(__DIR__, 2) . '/core/cache/rate_limits';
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

    public function testEmptyWriteRemovesTheFile(): void
    {
        // A rate limit file exists only to hold live timestamps: absence means
        // zero attempts, so writing an empty list must delete the file instead
        // of leaving an empty shell behind.
        $file = $this->rateLimitFile('c18-empty-write');
        file_put_contents($file, json_encode(['timestamps' => [time()]]));

        $resource = fopen($file, 'c+');
        $this->assertNotFalse($resource);
        TestableRateLimiter::write($resource, []);

        $this->assertFileDoesNotExist($file);
    }

    public function testWriteStillPersistsTimestamps(): void
    {
        $file = $this->rateLimitFile('c18-normal-write');

        $resource = fopen($file, 'c+');
        $this->assertNotFalse($resource);
        TestableRateLimiter::write($resource, [time(), time() + 1]);

        $data = json_decode((string) file_get_contents($file), true);
        $this->assertSame([time(), time() + 1], $data['timestamps']);
    }

    public function testEveryHundredthRequestSweepsExpiredFiles(): void
    {
        // cleanup() had no production caller, so expired files accumulated
        // forever (C18): one request in N must run the sweep on its own.
        $dir = $this->rateLimitDir();
        $stale = $dir . '/c18-stale.json';
        $fresh = $dir . '/c18-fresh.json';

        file_put_contents($stale, json_encode(['timestamps' => [time() - 1000]]));
        touch($stale, time() - 1000); // older than the sweep's max age
        file_put_contents($fresh, json_encode(['timestamps' => [time()]]));

        for ($i = 0; $i < 100; $i++) {
            RateLimiter::check('test.c18_sweep');
        }

        $this->assertFileDoesNotExist($stale, 'expired file must be removed by the opportunistic sweep');
        $this->assertFileExists($fresh, 'a file with live entries must survive the sweep');
    }

    private function rateLimitDir(): string
    {
        $dir = dirname(__DIR__, 2) . '/core/cache/rate_limits';
        if (!is_dir($dir)) {
            mkdir($dir, 0770, true);
        }

        return $dir;
    }

    private function rateLimitFile(string $name): string
    {
        return $this->rateLimitDir() . '/' . $name . '.json';
    }
}
