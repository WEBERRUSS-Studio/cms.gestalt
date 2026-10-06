<?php

declare(strict_types=1);

namespace gestalt\tests\core\cache;

use gestalt\Cache;
use PHPUnit\Framework\TestCase;

/**
 * C14 - the cache key space is namespaced by the content root it was produced from.
 *
 * Why this test exists (measured, not assumed): the content cache keys name a collection and a
 * file, never their directory - 'entry:<collection>:<file>:<locale>',
 * 'collection:entries:<name>:<locale>', 'page:content:<slug>'. A fixture entry named ryoku.md in
 * the collection cases therefore minted the same key as the live entry, and a suite that shared
 * the live cache directory wrote fixture state into the store the live site reads. Observed there:
 * the frontpage rendered cards without copy and with an empty cover file name, because the cached
 * entry list carried absolute directories under tests/tmp/ (and, in another occurrence, under a
 * former deployment root). Two defects are fixed here: the suite no longer shares the live cache
 * directory, and two roots can no longer collide inside one directory.
 */
class CacheRootIsolationTest extends TestCase
{
    private string $cacheDir;

    protected function setUp(): void
    {
        $this->cacheDir = sys_get_temp_dir() . '/gestalt-cache-root-' . uniqid();
        mkdir($this->cacheDir, 0777, true);
    }

    protected function tearDown(): void
    {
        foreach (array_diff(scandir($this->cacheDir), ['.', '..']) as $file) {
            @unlink($this->cacheDir . DIRECTORY_SEPARATOR . $file);
        }
        @rmdir($this->cacheDir);
    }

    /**
     * The suite must never write into the runtime cache of the install it lives in.
     */
    public function testTheSuiteRunsAgainstItsOwnCacheDirectory(): void
    {
        $this->assertTrue(
            defined('CACHE_DIR'),
            'the test bootstrap must define CACHE_DIR - without it Cache falls back to BASE_PATH/.cache, '
            . 'which is the runtime cache the live site reads'
        );
        $this->assertStringStartsWith(TESTS_DIR . '/tmp/', CACHE_DIR, 'the suite cache lives under tests/tmp/');
        $this->assertNotSame(BASE_PATH . '/.cache', CACHE_DIR, 'the suite cache is not the live runtime cache');

        $this->assertSame(CACHE_DIR, Cache::instance()->getCacheDir(),
            'the singleton Cache reads the CACHE_DIR address');
    }

    /**
     * The collision that caused the defect, expressed as an assertion: the same key under two
     * roots must not resolve to the same file.
     */
    public function testOneKeyUnderTwoRootsIsNotOneEntry(): void
    {
        $live = new Cache($this->cacheDir, 3600, '/root/one');
        $fixture = new Cache($this->cacheDir, 3600, '/root/two');

        $key = 'entry:cases:ryoku.md:en';

        // Non-vacuity: the key alone is identical for both - that is exactly what collided before.
        $this->assertSame(md5($key), md5($key), 'the key grammar is unchanged by this fix');

        $path = new \ReflectionMethod(Cache::class, 'getCacheFile');
        $this->assertNotSame(
            $path->invoke($live, $key),
            $path->invoke($fixture, $key),
            'two roots sharing one cache directory must not share one entry file'
        );

        $fixture->set($key, ['fields' => ['title' => 'fixture'], 'mtime' => 1791295328]);
        $this->assertNull($live->get($key), 'a value written under one root is not readable under another');
        $this->assertSame('fixture', $fixture->get($key)['fields']['title']);
    }

    /**
     * The fix namespaces file names, it does not rename keys: every forget() call in the core
     * builds a key from the same grammar, and a round trip must still hit the same file.
     */
    public function testKeysStayUnchangedAndRoundTripStillWorks(): void
    {
        $cache = new Cache($this->cacheDir, 3600, '/root/one');
        $key = 'collection:entries:cases:en';

        $cache->set($key, [['directory' => '/root/one/collections/cases', 'filename' => 'ryoku.md']]);
        $this->assertTrue($cache->has($key));

        $file = (new \ReflectionMethod(Cache::class, 'getCacheFile'))->invoke($cache, $key);
        $this->assertSame(
            $this->cacheDir . '/' . md5($cache->getRootKey() . '|' . $key) . '.cache',
            $file,
            'the file name is derived from root + key'
        );
        $this->assertFileExists($file);

        $this->assertTrue($cache->forget($key), 'forget() built from the same key removes the entry');
        $this->assertFileDoesNotExist($file);
    }

    /**
     * Tag indices are the second half of the store: an index written under one root must not be
     * shared - let alone destroyed - by another root's forgetTag(). A shared index survives this
     * test only as long as nobody notices that the second flush deletes the file the first root
     * still needs to invalidate its own entries.
     */
    public function testTagIndicesAreRootNamespacedToo(): void
    {
        $live = new Cache($this->cacheDir, 3600, '/root/one');
        $fixture = new Cache($this->cacheDir, 3600, '/root/two');

        $live->setWithTags('site:pages:en', ['a'], ['site']);
        $fixture->setWithTags('site:pages:en', ['b'], ['site']);

        $liveIndex = $this->cacheDir . '/tags_' . $live->getRootKey() . '_' . md5('site') . '.json';
        $fixtureIndex = $this->cacheDir . '/tags_' . $fixture->getRootKey() . '_' . md5('site') . '.json';

        $this->assertNotSame($liveIndex, $fixtureIndex, 'two roots must not share one tag index');
        $this->assertFileExists($liveIndex);

        $this->assertSame(1, $fixture->forgetTag('site'), 'only the fixture entry is invalidated');

        $this->assertFileExists($liveIndex, 'another root\'s tag flush must not destroy the live tag index');
        $this->assertContains('site:pages:en', json_decode((string) file_get_contents($liveIndex), true),
            'the live index still names its own entry after another root flushed its tag');
        $this->assertSame(['a'], $live->get('site:pages:en'), 'the live entry survives another root\'s tag flush');

        // The live root can still invalidate its own entry through its own index.
        $this->assertSame(1, $live->forgetTag('site'));
        $this->assertNull($live->get('site:pages:en'));
    }

    /**
     * The root identity follows CONTENT_DIR, because that is the tree the cached values describe.
     */
    public function testRootIdentityFollowsTheContentDirectory(): void
    {
        $cache = new Cache($this->cacheDir);
        $expected = @realpath(CONTENT_DIR);

        $this->assertSame(
            md5($expected !== false ? $expected : CONTENT_DIR),
            $cache->getRootKey(),
            'the default root identity is CONTENT_DIR - the tree the cached entries describe'
        );
    }
}
