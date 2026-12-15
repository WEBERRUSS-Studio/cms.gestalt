<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use PHPUnit\Framework\TestCase;

/**
 * atomicFilePutContents() replaces a file behind an unchanged path. PHP keeps
 * the resolved path and its stat data in the realpath cache (and, for PHP
 * files, the compiled script in opcache), so a reader that runs right after a
 * write can still see the previous content.
 *
 * That is not theoretical: api/users/create.php answered "created
 * successfully" while the very next api/users/index.php did not list the
 * account, because site/config.php is read with include and had just been
 * replaced under the same path.
 */
final class AtomicWriteTest extends TestCase
{
    private string $dir = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir() . '/gestalt-atomic-' . uniqid('', true);
        mkdir($this->dir, 0755, true);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*') ?: [] as $file) {
            is_dir($file) ? @rmdir($file) : @unlink($file);
        }
        @rmdir($this->dir);
        if (in_array('shortwrite', stream_get_wrappers(), true)) {
            stream_wrapper_unregister('shortwrite');
        }
        parent::tearDown();
    }

    public function testAShortWriteIsRefusedAtTheHandleSeam(): void
    {
        // QUALITY-72, red first: today `atomicFilePutContents()` checks only
        // `fwrite(...) === false` — a write that SUCCEEDS SHORT (the count is
        // less than the length, not false) is renamed over the real file and
        // the caller reads the count as success. The seam that owns the
        // write must refuse it.
        $scheme = $this->registerShortWriter();
        $target = $this->dir . '/frontmatter.md';
        file_put_contents($target, "COMPLETE PREVIOUS CONTENT\n");

        $handle = fopen($scheme . '://' . basename($target), 'w');
        $this->assertNotFalse($handle);

        $written = writeContentsToHandle($handle, str_repeat('NEW DATA ', 40));
        fclose($handle);

        $this->assertFalse($written, 'a short write is not a success');
        // The corrupted temp handle is discarded by the CALLER (the atomic
        // write unlinks it); the guard's job is the refusal itself.
    }

    public function testACompleteWriteThroughTheSameSeamPasses(): void
    {
        // The guard must not refuse a full write: 10 bytes through a
        // wrapper capped at 10 writes complete.
        $scheme = $this->registerShortWriter();
        $target = $this->dir . '/exact.md';

        $handle = fopen($scheme . '://' . basename($target), 'w');
        $this->assertNotFalse($handle);
        $written = writeContentsToHandle($handle, '0123456789');
        fclose($handle);

        $this->assertSame(10, $written);
        $this->assertSame('0123456789', file_get_contents($target));
    }

    public function testAFailedWriteKeepsTheTargetBytesAndLeavesNoTempLitter(): void
    {
        // The end-to-end contract of the refusal: the previous file keeps
        // its bytes and the temp file is gone — the caller (atomic write)
        // owns that cleanup on every failure path, including the short
        // write the seam now refuses.
        $dir = $this->dir . '/frozen';
        mkdir($dir, 0755, true);
        $target = $dir . '/content.md';
        file_put_contents($target, 'THE PREVIOUS BYTES');
        chmod($target, 0444); // the file itself resists the write
        chmod($dir, 0500);    // and no temp may land next to the target

        $litterBefore = $this->systemTempLitter();
        $written = atomicFilePutContents($target, 'THE NEW BYTES');
        chmod($dir, 0755);
        chmod($target, 0644);

        $this->assertFalse($written);
        $this->assertSame('THE PREVIOUS BYTES', file_get_contents($target));
        $this->assertSame(
            $litterBefore,
            $this->systemTempLitter(),
            'the failed write left a temp file behind'
        );
    }

    public function testAFailedWriteLeavesNoLitterNextToTheTarget(): void
    {
        // The primary path's proof. tempnam($dir) falls back to the system
        // temp dir when $dir is not writable (measured) — so the pin above
        // only ever sees the fallback. Here the directory IS writable: the
        // temp lands next to the target, and the failure injection is the
        // target itself (a directory — the rename refuses with EISDIR and
        // the copy fallback refuses with it too). The failure path must
        // unlink the temp: no litter in the target's own directory.
        $dir = $this->dir . '/blocked';
        mkdir($dir, 0755, true);
        mkdir($dir . '/isdir'); // the target name is taken by a directory

        $written = atomicFilePutContents($dir . '/isdir', 'THE NEW BYTES');

        $this->assertFalse($written);
        $this->assertSame(
            [],
            glob($dir . '/.atomic_*') ?: [],
            'the failed write left a temp file next to the target'
        );
    }

    public function testAFlushFailureIsRefusedAtTheSameSeam(): void
    {
        // The row's other silent half: `fflush($handle)` was unchecked before
        // the rename — buffered bytes lost after a good fwrite read as
        // success. The same refusal covers it.
        $scheme = $this->registerShortWriter();
        $target = $this->dir . '/flushy.md';

        $handle = fopen($scheme . '://' . basename($target), 'w');
        $this->assertNotFalse($handle);
        ShortWriteStream::$failFlush = true;
        $written = writeContentsToHandle($handle, '0123456789');
        ShortWriteStream::$failFlush = false;
        fclose($handle);

        $this->assertFalse($written, 'a failed flush is not a success');
    }

    /**
     * The system-temp litter, this process's own euid only: /tmp is shared
     * on CI, and another user's `.atomic_*` must not flake the diff.
     *
     * @return array<int,string>
     */
    private function systemTempLitter(): array
    {
        $litter = [];
        foreach (glob(sys_get_temp_dir() . '/.atomic_*') ?: [] as $file) {
            if (function_exists('posix_geteuid') && fileowner($file) !== posix_geteuid()) {
                continue;
            }
            $litter[] = $file;
        }
        sort($litter);

        return $litter;
    }

    /** Register (once per test) the 10-byte short-write wrapper. */
    private function registerShortWriter(): string
    {
        $scheme = 'shortwrite';
        if (in_array($scheme, stream_get_wrappers(), true)) {
            stream_wrapper_unregister($scheme);
        }
        ShortWriteStream::$root = $this->dir;
        stream_wrapper_register($scheme, ShortWriteStream::class);
        return $scheme;
    }

    public function testTheRealpathCacheDoesNotOutliveAnAtomicReplace(): void
    {
        $file = $this->dir . '/config.php';
        file_put_contents($file, '<?php return 1;');

        // Populate the caches the way the CMS does: read the file with include.
        $this->assertSame(1, include $file);

        $written = atomicFilePutContents($file, '<?php return 2;');
        $this->assertNotFalse($written, 'the atomic write reported failure');

        clearstatcache(true, $file);
        $cached = realpath_cache_get();
        $key = realpath($file);
        if (isset($cached[$key])) {
            $this->assertSame(
                fileinode($file),
                $cached[$key]['inode'],
                'the realpath cache still describes the file that was replaced'
            );
        }

        $this->assertSame(2, include $file, 'the replacement must be readable immediately');
    }

    public function testAReplacedFileIsReadableWithoutCacheTuning(): void
    {
        $file = $this->dir . '/users.json';
        atomicFilePutContents($file, '{"users":["a"]}');
        $first = json_decode((string) file_get_contents($file), true);

        // Replace it the way api/users/*.php does, then read again at once.
        atomicFilePutContents($file, '{"users":["a","b"]}');
        $second = json_decode((string) file_get_contents($file), true);

        $this->assertSame(['a'], $first['users']);
        $this->assertSame(['a', 'b'], $second['users']);
    }
}

/**
 * A stream wrapper that SUCCEEDS SHORT — it writes at most 10 bytes and
 * returns that count, the exact shape `fwrite()` takes under disk pressure
 * (QUALITY-72). It serves plain real files under `$root`, so the handle-level
 * seam runs against real bytes on a real disk; the wrapper is only the fault.
 */
final class ShortWriteStream
{
    public static string $root = '';
    public $context;

    /** The short-write ceiling: 10 bytes per opened stream. */
    private const CAP = 10;

    /** @var resource|null */
    private $handle = null;

    private int $written = 0;

    /** Second fault face: refuse the flush while the write looks fine. */
    public static bool $failFlush = false;

    private function pathOf(string $url): string
    {
        $parts = parse_url($url);
        return self::$root . '/' . ($parts['host'] ?? '') . ($parts['path'] ?? '');
    }

    public function stream_open(string $url, string $mode, int $options, ?string &$opened): bool
    {
        $this->written = 0;
        $this->handle = @fopen($this->pathOf($url), $mode);
        $opened = $this->handle !== false ? $url : null;
        return $this->handle !== false;
    }

    public function stream_write(string $data): int
    {
        // The fault: a hard 10-byte ceiling per stream. Writing fewer bytes
        // and returning 0 when full is exactly how a real write refuses
        // mid-flight (disk pressure): `fwrite()` then returns the bytes
        // taken so far — short, not false.
        if ($this->written >= self::CAP) {
            return 0;
        }
        $take = min(strlen($data), self::CAP - $this->written);
        $wrote = (int) fwrite($this->handle, substr($data, 0, $take));
        $this->written += $wrote;
        return $wrote;
    }

    public function stream_read(int $count): string
    {
        return (string) fread($this->handle, $count);
    }

    public function stream_eof(): bool
    {
        return feof($this->handle);
    }

    public function stream_flush(): bool
    {
        if (self::$failFlush) {
            return false;
        }
        return fflush($this->handle);
    }

    public function stream_close(): void
    {
        if ($this->handle !== null) {
            fclose($this->handle);
            $this->handle = null;
        }
    }

    /** @return array<int,int>|false */
    public function url_stat(string $url, int $flags)
    {
        $stat = @stat($this->pathOf($url));
        return $stat === false ? false : array_slice($stat, 0, 13);
    }
}
