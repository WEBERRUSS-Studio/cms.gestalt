<?php

declare(strict_types=1);

namespace gestalt\tests\Support;

use gestalt\Collection;
use gestalt\Request;
use gestalt\Response;
use gestalt\Revision;
use gestalt\Router;
use gestalt\Search;

/**
 * The N=300 scale fixture and the measurements taken over it — QUALITY-49.
 *
 * One generation, one operation set, two consumers: ScaleTripwireTest (the
 * regression gate, bounds enforced in CI) and bin/perf-report.php (the
 * published face — the numbers the docs carry). The row's rule is that the
 * harness extends the tripwire's fixture, never a second one: the published
 * medians and the enforced bounds are measured over the same shape, with
 * the same calls, under the same cold/warm protocol.
 *
 * The fixture shape (unchanged from the tripwire): N_ENTRIES collection
 * entries, N_PAGES page directories, and REV_ENTRIES × REVS_PER_ENTRY
 * revision files — a realistic edit pattern (some entries edited, most not).
 * Generated at runtime into the caller's content root (the suite's scratch
 * copy); the caller owns removal and cache flush (Decisions 0014/0016: the
 * fixture never writes versioned content or the site config).
 *
 * measure() carries the gate's protocol verbatim — median of N runs, the
 * median reported, the minimum kept for the cache-payoff ratio — so a report
 * number and a bound are the same kind of number.
 */
final class ScaleFixture
{
    public const N_ENTRIES = 300;
    public const N_PAGES = 300;
    public const REV_ENTRIES = 30;
    public const REVS_PER_ENTRY = 8;

    public string $runId;
    public string $collectionName;
    public string $collectionDir;
    public string $term;

    /** @var string[] */
    private array $pageDirs = [];

    public function __construct(
        private readonly string $collectionsDir,
        private readonly string $revisionsDir,
        private readonly string $contentDir,
        // QUALITY-74: the shape is parameterized, the harness is not forked —
        // the second bound (N=3 000) runs THIS fixture with larger counts and
        // no revision/page legs (rows: entry list + search only).
        public readonly int $nEntries = self::N_ENTRIES,
        public readonly int $nPages = self::N_PAGES,
        public readonly int $revEntries = self::REV_ENTRIES,
    ) {
        $this->runId = substr(md5(uniqid('', true)), 0, 8);
        $this->collectionName = 'scaletripwire' . $this->runId;
        $this->collectionDir = $collectionsDir . '/' . $this->collectionName;
        $this->term = 'scaletripwireterm' . $this->runId;
    }

    public function generate(): void
    {
        $this->createCollection();
        $this->createEntries();
        $this->createRevisions();
        $this->createPages();
    }

    public function remove(): void
    {
        foreach ($this->pageDirs as $dir) {
            self::removeDir($dir);
        }
        $this->pageDirs = [];
        self::removeDir($this->collectionDir);
        self::removeDir($this->revisionsDir . '/' . $this->collectionName);
    }

    /**
     * The gate's timing protocol: median of $runs runs, the median reported,
     * the minimum kept for best-case comparisons (the noise-resistant side).
     *
     * @param callable(): void $op
     *
     * @return array{median: float, min: float}
     */
    public static function measure(callable $op, int $runs): array
    {
        $times = [];
        for ($i = 0; $i < $runs; $i++) {
            $t0 = hrtime(true);
            $op();
            $times[] = (hrtime(true) - $t0) / 1e6;
        }
        sort($times);

        return ['median' => $times[intdiv($runs, 2)], 'min' => $times[0]];
    }

    /** One frontend route through the real router, reflection into the front leg. */
    public static function route(string $path): Response
    {
        $router = new Router(Request::create());
        $method = new \ReflectionMethod($router, 'routeFrontend');

        return $method->invoke($router, $path);
    }

    /**
     * One api/search.php-shaped search over the fixture collection.
     * Returns the number of hits (the endpoint's total_hits).
     */
    public function search(int $expectedHits): int
    {
        $hits = $this->searchOnce();
        if ($hits !== $expectedHits) {
            throw new \RuntimeException("expected {$expectedHits} hits, got {$hits}");
        }

        return $hits;
    }

    public function listEntries(): int
    {
        return count($this->collection()->entries()->toArray());
    }

    public function revisionWalk(): int
    {
        $collection = $this->collection();
        $total = 0;
        for ($i = 1; $i <= $this->revEntries; $i++) {
            $total += count(Revision::getHistory($collection, sprintf('entry-%03d', $i)));
        }

        return $total;
    }

    private function searchOnce(): int
    {
        $search = new Search([$this->collection()]);
        $search->query($this->term)->limit(100);

        return $search->results()->getTotalHits();
    }

    private function collection(): Collection
    {
        $collection = Collection::findByName($this->collectionName);
        if ($collection === null) {
            throw new \RuntimeException('fixture collection ' . $this->collectionName . ' not found');
        }

        return $collection;
    }

    private function createCollection(): void
    {
        if (!mkdir($this->collectionDir, 0777, true) && !is_dir($this->collectionDir)) {
            throw new \RuntimeException('scale fixture: cannot create ' . $this->collectionDir);
        }

        file_put_contents($this->collectionDir . '/_config.yml', implode("\n", [
            'name: Scale Tripwire',
            'blueprint:',
            '  fields:',
            '    title:',
            '      type: text',
            '      label: Title',
            '    excerpt:',
            '      type: textarea',
            '      label: Excerpt',
            '    content:',
            '      type: markdown',
            '      label: Content',
            '    status:',
            '      type: select',
            '      label: Status',
            '      default: published',
            '      options:',
            '        published: Published',
            '        draft: Draft',
            '',
        ]));
    }

    private function createEntries(): void
    {
        for ($i = 1; $i <= $this->nEntries; $i++) {
            $slug = sprintf('entry-%03d', $i);
            $body = "---\ntitle: Scale Tripwire Entry {$i}\nslug: {$slug}\n"
                . 'date: 2026-01-' . sprintf('%02d', 1 + ($i % 28)) . "\nstatus: published\n"
                . 'excerpt: Entry ' . $i . ' excerpt about ' . $this->term . ".\n"
                . "---\nBody text of entry {$i}. The " . $this->term . ' appears in every entry body.';
            if (file_put_contents($this->collectionDir . "/{$slug}.md", $body) === false) {
                throw new \RuntimeException('scale fixture: cannot write entry ' . $slug);
            }
        }
    }

    private function createRevisions(): void
    {
        for ($i = 1; $i <= $this->revEntries; $i++) {
            $slug = sprintf('entry-%03d', $i);
            $dir = $this->revisionsDir . '/' . $this->collectionName . '/' . $slug;
            if (!mkdir($dir, 0777, true) && !is_dir($dir)) {
                throw new \RuntimeException('scale fixture: cannot create ' . $dir);
            }
            for ($v = 1; $v <= self::REVS_PER_ENTRY; $v++) {
                $file = $dir . '/v' . str_pad((string) $v, 5, '0', STR_PAD_LEFT) . '.json';
                $json = json_encode([
                    'collectionName' => $this->collectionName,
                    'entrySlug' => $slug,
                    'version' => $v,
                    'fields' => ['title' => "Revision {$v} of entry {$i}", 'status' => 'published'],
                    'changedBy' => 'scale-tripwire',
                    'changeSummary' => 'measurement fixture',
                    'createdAt' => 1767225600 + $v,
                ]);
                if (file_put_contents($file, $json) === false) {
                    throw new \RuntimeException('scale fixture: cannot write ' . $file);
                }
            }
        }
    }

    private function createPages(): void
    {
        for ($i = 1; $i <= $this->nPages; $i++) {
            $dir = $this->contentDir . sprintf('/91.scalepage-%03d', $i);
            if (!mkdir($dir, 0777, true) && !is_dir($dir)) {
                throw new \RuntimeException('scale fixture: cannot create ' . $dir);
            }
            file_put_contents($dir . '/index.md', "---\ntitle: Scale Page {$i}\n---\nPage body {$i}.\n");
            $this->pageDirs[] = $dir;
        }
    }

    private static function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($items as $item) {
            $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }
        @rmdir($dir);
    }
}
