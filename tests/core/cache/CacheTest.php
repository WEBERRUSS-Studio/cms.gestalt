<?php

declare(strict_types=1);

namespace gestalt\tests\core\cache;

use gestalt\Cache;
use PHPUnit\Framework\TestCase;

/**
 * Cache-Tests.
 *
 * Testet Tag-Index-Integrität, inklusive Lost-Update-Race beim parallelen
 * Schreiben mehrerer Prozesse auf denselben Tag-Index.
 */
class CacheTest extends TestCase
{
    private string $cacheDir;

    protected function setUp(): void
    {
        $this->cacheDir = sys_get_temp_dir() . '/gestalt-cache-test-' . uniqid();
        mkdir($this->cacheDir, 0777, true);
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->cacheDir);
    }

    private function removeDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (array_diff(scandir($dir), ['.', '..']) as $file) {
            $path = $dir . DIRECTORY_SEPARATOR . $file;
            is_dir($path) ? $this->removeDirectory($path) : @unlink($path);
        }
        @rmdir($dir);
    }

    /**
     * Tag index file as the Cache itself derives it: namespaced by the root identity, not by
     * the tag alone (C14). Mirroring the implementation here is deliberate - if the derivation
     * changes without this helper, the assertions below read a file that does not exist.
     */
    private function tagFile(Cache $cache, string $tag): string
    {
        return $this->cacheDir . '/tags_' . $cache->getRootKey() . '_' . md5($tag) . '.json';
    }

    public function testSetWithTagsAndForgetTag(): void
    {
        $cache = new Cache($this->cacheDir);

        $cache->setWithTags('key-one', ['v' => 1], ['news']);
        $cache->setWithTags('key-two', ['v' => 2], ['news']);

        $this->assertTrue($cache->has('key-one'));
        $this->assertTrue($cache->has('key-two'));

        $removed = $cache->forgetTag('news');

        $this->assertSame(2, $removed);
        $this->assertFalse($cache->has('key-one'));
        $this->assertFalse($cache->has('key-two'));
    }

    public function testAddTagMergesWithExistingIndex(): void
    {
        $cache = new Cache($this->cacheDir);

        $method = new \ReflectionMethod(Cache::class, 'addTag');

        $method->invoke($cache, 'news', 'key-a');
        $method->invoke($cache, 'news', 'key-b');
        $method->invoke($cache, 'news', 'key-a'); // duplicate — must not double up

        $keys = json_decode(file_get_contents($this->tagFile($cache, 'news')) ?: '[]', true);

        $this->assertSame(['key-a', 'key-b'], $keys);
    }

    /**
     * Lost-update regression: N processes each add a unique key to the same
     * tag index concurrently. Without the exclusive lock, concurrent
     * read-modify-write cycles drop keys (each process reads, appends, and
     * overwrites the whole file). All keys must survive.
     */
    public function testConcurrentAddTagLosesNoKeys(): void
    {
        if (!function_exists('pcntl_fork')) {
            $this->markTestSkipped('pcntl not available');
        }

        $cache = new Cache($this->cacheDir);
        $method = new \ReflectionMethod(Cache::class, 'addTag');

        // Warm the index file so every child performs a read-modify-write
        $method->invoke($cache, 'news', 'seed');

        $workers = 8;
        $keysPerWorker = 10;

        $pids = [];
        for ($w = 0; $w < $workers; $w++) {
            $pid = pcntl_fork();
            if ($pid === -1) {
                $this->fail('pcntl_fork failed');
            }
            if ($pid === 0) {
                // Child: add $keysPerWorker unique keys to the same tag
                for ($i = 0; $i < $keysPerWorker; $i++) {
                    $m = new \ReflectionMethod(Cache::class, 'addTag');
                    $m->invoke(new Cache($this->cacheDir), 'news', "w{$w}-k{$i}");
                }
                exit(0);
            }
            $pids[] = $pid;
        }

        foreach ($pids as $pid) {
            pcntl_waitpid($pid, $status);
            $this->assertSame(0, pcntl_wexitstatus($status), "child {$pid} exited non-zero");
        }

        $keys = json_decode(file_get_contents($this->tagFile($cache, 'news')) ?: '[]', true);
        $expected = $workers * $keysPerWorker + 1; // + seed

        $this->assertCount($expected, array_unique($keys), 'concurrent tag writers must not lose keys');
        $this->assertContains('seed', $keys);
    }

    public function testAnOversizedValueIsRefusedLoudlyAndBounded(): void
    {
        // QUALITY-74: the 1 MB value ceiling answered a plain `return false`
        // — the collection list blob crosses it at a few thousand entries
        // and the collection cache ignores the return, so the cache silently
        // stopped working and every request re-parsed every file. The refusal
        // stays (the ceiling is the point), the silence goes: the 0068
        // posture — first refusal in a window logs, further refusals of the
        // same key count silently, the next window's line carries the count.
        $logDir = sys_get_temp_dir() . '/gestalt-cache-oversize-' . uniqid('', true);
        $logProp = new \ReflectionProperty(\gestalt\Log::class, 'logDir');
        $levelProp = new \ReflectionProperty(\gestalt\Log::class, 'minLevel');
        $savedDir = $logProp->getValue();
        $savedLevel = $levelProp->getValue();
        $logProp->setValue(null, $logDir);
        $levelProp->setValue(null, \gestalt\Log::WARNING);

        try {
            $cache = new Cache($this->cacheDir);
            $oversized = str_repeat('x', 1_100_000);

            $this->assertFalse($cache->set('q74-oversize', $oversized), 'the ceiling still refuses — the loud half must not turn into a store that swallows megabytes');
            $this->assertFalse($cache->set('q74-oversize', $oversized));
            $this->assertFalse($cache->set('q74-oversize', $oversized));

            $log = (string) @file_get_contents($logDir . '/' . date('Y-m') . '.log');
            $this->assertStringContainsString('q74-oversize', $log, 'the refusal must name the key — a silently dead cache is the scale cliff QUALITY-74 measures');
            $this->assertSame(
                1,
                substr_count($log, 'q74-oversize'),
                'bounded per key per window (0068): three refusals, one line'
            );
        } finally {
            $logProp->setValue(null, $savedDir);
            $levelProp->setValue(null, $savedLevel);
        }
    }

    public function testAnUnusableStoreRunsDegradedNotFatal(): void
    {
        // QUALITY-75: a `.cache` that cannot be created used to throw from the
        // constructor — a permission accident answered a 500-wave instead of
        // running uncached. The corrupt-cache-FILE posture (miss, never fatal)
        // extends to the store itself: degraded, every op misses, and the
        // alarm is exactly one named log line.
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            $this->markTestSkipped('mkdir under /proc cannot be denied to a root reader');
        }

        $logDir = sys_get_temp_dir() . '/gestalt-cache-alarm-' . uniqid('', true);
        $logProp = new \ReflectionProperty(\gestalt\Log::class, 'logDir');
        $levelProp = new \ReflectionProperty(\gestalt\Log::class, 'minLevel');
        $savedDir = $logProp->getValue();
        $savedLevel = $levelProp->getValue();
        $logProp->setValue(null, $logDir);
        $levelProp->setValue(null, \gestalt\Log::WARNING);

        try {
            $cache = new Cache('/proc/q75-not-a-path/.cache'); // threw here before the fix

            $this->assertFalse($cache->set('q75-key', 'payload'), 'a degraded store must not claim a write');
            $this->assertNull($cache->get('q75-key'), 'the degraded store misses');
            $this->assertFalse($cache->has('q75-key'));
            $this->assertTrue($cache->forget('q75-key'), 'forgetting what is not there succeeds vacuously');
            $this->assertSame(
                'live',
                $cache->remember('q75-remember', static fn (): string => 'live'),
                'remember must still run the callback uncached'
            );

            $log = (string) @file_get_contents($logDir . '/' . date('Y-m') . '.log');
            $this->assertStringContainsString('q75-not-a-path', $log, 'the degraded store alarms once, naming itself');
        } finally {
            $logProp->setValue(null, $savedDir);
            $levelProp->setValue(null, $savedLevel);
        }
    }
}
