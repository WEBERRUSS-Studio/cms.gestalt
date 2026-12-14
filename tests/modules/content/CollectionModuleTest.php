<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use gestalt\Collection;
use gestalt\ModuleRegistry;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * Collections provided by modules (PILLAR-02): the content runtime resolves a
 * collection name into the module directory that provides it — the
 * co-location rule made real.
 *
 * The bundled first-party module fixture left with the shop example removal
 * (operator decision, 2026-12-14: a commerce-flavoured example module confused
 * more than it proved). The wiring proof stays, against a fixture module tree:
 * `ModuleRegistry::setInstance()` is the documented test seam (see its
 * docblock), and `CollectionDiscovery::$moduleCollections` — the per-request
 * cache — is reset around every test so the fixture registry is the one the
 * content runtime reads. The registry's own contract (manifest shape, refusal,
 * collision) is pinned by tests/core/modules/ModuleRegistryTest.php.
 */
class CollectionModuleTest extends TestCase
{
    private string $tmpDir = '';
    private string $modulesDir = '';

    protected function setUp(): void
    {
        $this->tmpDir = sys_get_temp_dir() . '/gestalt-collection-module-' . substr(md5(uniqid('', true)), 0, 8);
        $this->modulesDir = $this->tmpDir . '/modules';
        mkdir($this->modulesDir . '/confer/content', 0777, true);

        file_put_contents(
            $this->modulesDir . '/confer/module.json',
            (string) json_encode([
                'name' => 'Events',
                'slug' => 'confer',
                'version' => '1.0.0',
                'license' => 'MIT',
                'description' => 'Fixture module: the test double for the co-location rule.',
                'author' => 'gestalt tests',
                'gestalt_min_version' => '0.1.0',
                'collections' => ['conferences' => 'content'],
            ], JSON_PRETTY_PRINT)
        );
        file_put_contents(
            $this->modulesDir . '/confer/content/_config.yml',
            "name: Fixture Events\nsoftDeletes: false\nrevisions: true\n"
        );

        $this->resetDiscoveryCache();
        ModuleRegistry::setInstance(new ModuleRegistry($this->modulesDir));
    }

    protected function tearDown(): void
    {
        ModuleRegistry::setInstance(null);
        $this->resetDiscoveryCache();
        $this->removeDir($this->tmpDir);
    }

    public function testTheModuleCollectionResolvesIntoTheModuleDirectory(): void
    {
        $this->assertSame(
            $this->modulesDir . '/confer/content',
            Collection::directoryFor('conferences')
        );
    }

    public function testContentCollectionsStillResolveIntoTheContentDirectory(): void
    {
        $this->assertSame(
            CONTENT_COLLECTIONS_DIR . '/news',
            Collection::directoryFor('news')
        );
    }

    public function testAnUnknownNameFallsBackToTheContentPath(): void
    {
        $this->assertSame(
            CONTENT_COLLECTIONS_DIR . '/no-such-collection',
            Collection::directoryFor('no-such-collection')
        );
    }

    public function testAllListsTheModuleCollectionExactlyOnce(): void
    {
        $names = array_map(
            static fn (Collection $collection): string => $collection->slug(),
            Collection::all()
        );

        $counts = array_count_values($names);
        $this->assertSame(1, $counts['conferences'] ?? 0, 'the module collection is listed, and listed exactly once');
        $this->assertContains('news', $names, 'content collections keep working');
    }

    public function testTheModuleCollectionConfigIsReadFromTheModuleDirectory(): void
    {
        $collection = new Collection('conferences');

        $this->assertSame(
            'Fixture Events',
            $collection->name(),
            'the blueprint comes from the module directory content/_config.yml'
        );
    }

    // ========================
    // Fixture plumbing
    // ========================

    /** The per-request module-collection cache must not leak between tests. */
    private function resetDiscoveryCache(): void
    {
        // CollectionDiscovery caches the module map per request (private
        // static); a test that installs a fixture registry has to start from
        // an empty cache, or the previous answer wins.
        $cache = new ReflectionProperty(\gestalt\CollectionDiscovery::class, 'moduleCollections');
        $cache->setAccessible(true);
        $cache->setValue(null, null);
    }

    private function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $dir . '/' . $entry;
            is_dir($path) ? $this->removeDir($path) : unlink($path);
        }
        rmdir($dir);
    }
}
