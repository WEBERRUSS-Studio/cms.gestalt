<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use gestalt\Collection;
use PHPUnit\Framework\TestCase;

/**
 * Collections provided by modules (PILLAR-02): the content runtime resolves a
 * collection name into the module directory that provides it — the
 * co-location rule made real. The shipped first-party module is the fixture
 * (modules/shop provides "products"): if it stops resolving, a real install
 * stops working too.
 */
class CollectionModuleTest extends TestCase
{
    public function testTheModuleCollectionResolvesIntoTheModuleDirectory(): void
    {
        $this->assertSame(
            BASE_PATH . '/modules/shop/content',
            Collection::directoryFor('products')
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
        $this->assertSame(1, $counts['products'] ?? 0, 'the module collection is listed, and listed exactly once');
        $this->assertContains('news', $names, 'content collections keep working');
    }

    public function testTheModuleCollectionConfigIsReadFromTheModuleDirectory(): void
    {
        $collection = new Collection('products');

        $this->assertSame(
            'Editions & Services',
            $collection->name(),
            'the blueprint comes from modules/shop/content/_config.yml'
        );
    }
}
