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
            @unlink($file);
        }
        @rmdir($this->dir);
        parent::tearDown();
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
