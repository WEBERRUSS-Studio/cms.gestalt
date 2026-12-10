<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use gestalt\Collection;
use gestalt\Entry;
use gestalt\SearchResults;
use PHPUnit\Framework\TestCase;

/**
 * Characterization of the result-shape readers (ARCH-13 batch 2).
 *
 * SearchResults carries `array<int, array{entry: Entry, score: float,
 * collection: Collection}>` end to end — the constructor's declared shape is
 * what every producer hands in and every reader below consumes. Batch 1→2 of
 * the phpstan baseline payment removed the dead defenses those readers carried
 * (`?? null` on offsets the shape always has, `instanceof` guards on types the
 * shape guarantees): this test pins the observable output across that removal,
 * so the payment is measured, not asserted.
 */
class SearchResultsTest extends TestCase
{
    private string $testDir;
    private Collection $collection;

    protected function setUp(): void
    {
        $this->testDir = sys_get_temp_dir() . '/gestalt-search-results-' . uniqid();
        mkdir($this->testDir, 0777, true);
        $this->collection = Collection::fromConfig('news', []);
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->testDir);
        if (function_exists('cache')) {
            cache()->flush();
        }
    }

    public function testToFlatArrayCarriesScoreEntryAndCollection(): void
    {
        $entry = new Entry($this->testDir, '2024-06-15.hello-world.md', $this->collection);
        $results = new SearchResults([
            ['entry' => $entry, 'score' => 87.5, 'collection' => $this->collection],
        ], 1);

        $flat = $results->toFlatArray();

        $this->assertCount(1, $flat);
        $this->assertSame(87.5, $flat[0]['score']);
        $this->assertSame('hello-world', $flat[0]['entry']['slug']);
        $this->assertSame('2024-06-15.hello-world.md', $flat[0]['entry']['filename']);
        $this->assertSame('news', $flat[0]['collection']);
    }

    public function testHighestAndLowestScoreReadTheSameResults(): void
    {
        $one = new Entry($this->testDir, '2024-06-15.one.md', $this->collection);
        $two = new Entry($this->testDir, '2024-06-14.two.md', $this->collection);
        $results = new SearchResults([
            ['entry' => $one, 'score' => 42.25, 'collection' => $this->collection],
            ['entry' => $two, 'score' => 87.5, 'collection' => $this->collection],
        ], 2);

        $this->assertSame(87.5, $results->highestScore());
        $this->assertSame(42.25, $results->lowestScore());
    }

    public function testEmptyResultsScoreZero(): void
    {
        $results = new SearchResults([], 0);

        $this->assertSame(0.0, $results->highestScore());
        $this->assertSame(0.0, $results->lowestScore(), 'the empty case answers 0.0 from its own guard, recorded not changed');
    }

    public function testGroupByCollectionCountsAndNestsTheResults(): void
    {
        $one = new Entry($this->testDir, '2024-06-15.one.md', $this->collection);
        $events = Collection::fromConfig('events', []);
        $two = new Entry($this->testDir, '2024-06-14.two.md', $events);
        $results = new SearchResults([
            ['entry' => $one, 'score' => 90.0, 'collection' => $this->collection],
            ['entry' => $two, 'score' => 60.0, 'collection' => $events],
            ['entry' => $one, 'score' => 30.0, 'collection' => $this->collection],
        ], 3);

        $grouped = $results->groupByCollection();

        $this->assertSame(['news', 'events'], array_keys($grouped), 'insertion order: first seen wins');
        $this->assertSame(2, $grouped['news']['count']);
        $this->assertSame(1, $grouped['events']['count']);
        $this->assertCount(2, $grouped['news']['results']);
        $this->assertSame('news', $grouped['news']['collection']);
    }

    private function removeDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $files = array_diff(scandir($dir) ?: [], ['.', '..']);
        foreach ($files as $file) {
            $path = $dir . DIRECTORY_SEPARATOR . $file;
            is_dir($path) ? $this->removeDirectory($path) : @unlink($path);
        }
        @rmdir($dir);
    }
}
