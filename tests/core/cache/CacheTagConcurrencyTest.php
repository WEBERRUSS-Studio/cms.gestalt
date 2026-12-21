<?php

declare(strict_types=1);

namespace gestalt\tests\core\cache;

use gestalt\Cache;
use PHPUnit\Framework\TestCase;

/**
 * QUALITY-115 — tag invalidation must not erase a concurrent index addition.
 *
 * The child is paused immediately before it locks the second tag index. The
 * parent then adds a key to the first index. Locking both the index and its
 * sidecar makes the same interleaving deterministic with the old index-inode
 * lock and with a stable sidecar lock.
 */
final class CacheTagConcurrencyTest extends TestCase
{
    private string $cacheDir = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->cacheDir = sys_get_temp_dir() . '/gestalt-cache-tag-race-' . uniqid('', true);
        mkdir($this->cacheDir, 0777, true);
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->cacheDir);
        parent::tearDown();
    }

    public function testForgetTagPreservesAConcurrentIndexAddition(): void
    {
        if (!function_exists('pcntl_fork')) {
            $this->markTestSkipped('pcntl not available');
        }

        $cache = new Cache($this->cacheDir);
        $cache->setWithTags('old-cache', 'old', ['news']);
        $cache->setWithTags('other-cache', 'other', ['other']);

        $newsFile = $this->tagFile($cache, 'news');
        $otherFile = $this->tagFile($cache, 'other');
        $readyFile = $this->cacheDir . '/child-ready';
        $resultFile = $this->cacheDir . '/child-result';

        // The old implementation locks the index inode; the fixed implementation
        // locks the sidecar. Holding both makes the child pause in either version.
        $indexLock = @fopen($otherFile, 'c+');
        $sidecarLock = @fopen($otherFile . '.lock', 'c');
        if ($indexLock === false || $sidecarLock === false) {
            throw new \RuntimeException('could not open the tag test locks');
        }
        if (!flock($indexLock, LOCK_EX) || !flock($sidecarLock, LOCK_EX)) {
            throw new \RuntimeException('could not lock the tag test locks');
        }

        $cache = new class ($this->cacheDir) extends Cache {
            public ?string $pauseTagFile = null;
            public ?string $readyFile = null;

            protected function withTagLock(string $tagFile, callable $mutator): void
            {
                if ($tagFile === $this->pauseTagFile && $this->readyFile !== null) {
                    file_put_contents($this->readyFile, 'ready');
                }
                parent::withTagLock($tagFile, $mutator);
            }
        };

        $pid = pcntl_fork();
        if ($pid === -1) {
            $this->releaseLock($indexLock);
            $this->releaseLock($sidecarLock);
            $this->fail('pcntl_fork failed');
        }
        if ($pid === 0) {
            $cache->pauseTagFile = $otherFile;
            $cache->readyFile = $readyFile;
            try {
                $count = $cache->forgetTag('news');
                file_put_contents($resultFile, (string) $count);
                exit(0);
            } catch (\Throwable $e) {
                file_put_contents($resultFile, $e->getMessage());
                exit(1);
            }
        }

        $status = 0;
        try {
            $deadline = microtime(true) + 5.0;
            while (!file_exists($readyFile) && microtime(true) < $deadline) {
                usleep(10_000);
            }
            $this->assertFileExists($readyFile, 'the child did not reach the controlled tag-lock seam');

            $this->assertTrue($cache->setWithTags('new-cache', 'new', ['news']));
            $keys = json_decode((string) @file_get_contents($newsFile), true);
            $this->assertIsArray($keys);
            $this->assertContains('new-cache', $keys);
        } finally {
            $this->releaseLock($indexLock);
            $this->releaseLock($sidecarLock);
            pcntl_waitpid($pid, $status);
        }

        $this->assertSame(0, pcntl_wexitstatus($status), 'child result: ' . (string) @file_get_contents($resultFile));
        // The parent's write may linearize after the first flush. What must not
        // happen is loss of its index entry, which would make this second flush
        // unable to invalidate the key.
        $this->assertSame('new', $cache->get('new-cache'));
        $this->assertSame(1, $cache->forgetTag('news'), 'the retained index must allow a later flush to remove the concurrent key');
        $this->assertNull($cache->get('new-cache'));
    }

    private function tagFile(Cache $cache, string $tag): string
    {
        return $this->cacheDir . '/tags_' . $cache->getRootKey() . '_' . md5($tag) . '.json';
    }

    /** @param resource $lock */
    private function releaseLock($lock): void
    {
        if (is_resource($lock)) {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function removeDirectory(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }
        foreach (array_diff(scandir($directory) ?: [], ['.', '..']) as $entry) {
            $path = $directory . '/' . $entry;
            if (is_dir($path) && !is_link($path)) {
                $this->removeDirectory($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($directory);
    }
}
