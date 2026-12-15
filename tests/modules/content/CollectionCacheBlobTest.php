<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use gestalt\Cache;
use gestalt\Collection;
use gestalt\tests\TestCase;

/**
 * The collection list-cache blob carries only what the reconstruction reads
 * (QUALITY-74, assessment N9 § 2).
 *
 * `serializeEntries()` wrote each entry's FULL field data into the blob;
 * `reconstructEntries()` re-opens the entry file and throws that data away —
 * dead weight that pushed the 1 MB store ceiling (a plain silent `return
 * false`, see CacheTest) to a few thousand entries: beyond it the list cache
 * quietly stopped existing and every request parsed every file again. The
 * second bound in ScaleTripwireTest holds the size at N=3 000; this file
 * pins the shape.
 */
final class CollectionCacheBlobTest extends TestCase
{
    private string $suffix = '';
    private string $collectionName = '';
    private string $collectionDir = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->suffix = substr(md5((string) mt_rand()), 0, 6);
        $this->collectionName = 'q74blob-' . $this->suffix;
        $this->collectionDir = CONTENT_DIR . '/collections/' . $this->collectionName;
        mkdir($this->collectionDir, 0755, true);
        file_put_contents($this->collectionDir . '/_config.yml', "name: Q74\nblueprint:\n  fields:\n    title:\n      type: text\n");
        file_put_contents($this->collectionDir . '/first.md', "---\ntitle: First Entry\nexcerpt: One.\n---\n\nBody one.\n");
        file_put_contents($this->collectionDir . '/second.md', "---\ntitle: Second Entry\nexcerpt: Two.\n---\n\nBody two.\n");
        Collection::clearCache($this->collectionName);
    }

    protected function tearDown(): void
    {
        if (is_dir($this->collectionDir)) {
            foreach (scandir($this->collectionDir) ?: [] as $f) {
                if ($f !== '.' && $f !== '..') {
                    @unlink($this->collectionDir . '/' . $f);
                }
            }
            @rmdir($this->collectionDir);
        }
        Collection::clearCache($this->collectionName);
        Cache::instance()->flush();
        parent::tearDown();
    }

    public function testTheBlobCarriesOnlyWhatTheReconstructionReads(): void
    {
        $collection = Collection::findByName($this->collectionName);
        $this->assertNotNull($collection);

        $serialize = new \ReflectionMethod($collection, 'serializeEntries');
        $items = $serialize->invoke($collection, $collection->entries()->toArray());

        $this->assertCount(2, $items);
        foreach ($items as $item) {
            $this->assertSame(
                ['directory', 'filename'],
                array_keys($item),
                'reconstructEntries() opens directory+filename and re-parses the file — field data in the blob is dead weight that pulls the 1 MB ceiling down the scale curve'
            );
        }
    }

    public function testTheCachedRoundTripStillYieldsFullEntries(): void
    {
        // The shape claim is only honest if the warm read still answers the
        // fields: reconstruction re-parses each entry file, so the dropped
        // blob payload was never load-bearing.
        $collection = Collection::findByName($this->collectionName);
        $this->assertNotNull($collection);

        $titles = [];
        foreach ($collection->entries() as $entry) {
            $titles[$entry->slug()] = (string) $entry->get('title');
        }
        $this->assertSame(['first' => 'First Entry', 'second' => 'Second Entry'], $titles, 'cold path');

        // Warm: the blob goes through the store and back.
        $recollect = Collection::findByName($this->collectionName);
        $this->assertNotNull($recollect);
        $titles = [];
        foreach ($recollect->entries() as $entry) {
            $titles[$entry->slug()] = (string) $entry->get('title');
        }
        $this->assertSame(['first' => 'First Entry', 'second' => 'Second Entry'], $titles, 'warm path through the store');
    }
}
