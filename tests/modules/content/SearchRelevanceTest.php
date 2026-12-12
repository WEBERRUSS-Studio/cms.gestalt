<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use gestalt\Collection;
use gestalt\Search;
use PHPUnit\Framework\TestCase;

/**
 * Characterization of the search relevance scoring (GODFILE-02 — the net
 * first). The scores below are the measured output of the scoring rules as
 * they stand: title +40 / excerpt +25 / content +20 / tags +10 / additional
 * blueprint field +10 for a full-term match, per-term points for multi-word
 * terms (15/10/8/5), +15 exact-phrase bonus, capped at 100, threshold 10.
 *
 * The seam split (search.php → search-relevance.php) must not move a single
 * score: every test here runs through the public Search API and is green
 * before AND after the move.
 */
class SearchRelevanceTest extends TestCase
{
    private const DEFAULT_COLL = 'q52char-default';
    private const OVERRIDE_COLL = 'q52char-override';

    protected function setUp(): void
    {
        $this->seedDefaultCollection();
        $this->seedOverrideCollection();
    }

    protected function tearDown(): void
    {
        $this->removeDir(CONTENT_COLLECTIONS_DIR . '/' . self::DEFAULT_COLL);
        $this->removeDir(CONTENT_COLLECTIONS_DIR . '/' . self::OVERRIDE_COLL);
        if (function_exists('cache')) {
            cache()->flush();
        }
    }

    public function testTitleMatchScoresFortyPlusThePhraseBonus(): void
    {
        $score = $this->searchScores(self::DEFAULT_COLL, 'hello')['alpha'];

        // Title contains the full term: +40, phrase bonus +15. Excerpt and
        // content do not contain it; no tags.
        $this->assertSame(55.0, $score);
    }

    public function testContentAndTagMatchesScoreUnderTheDefaultThreshold(): void
    {
        $scores = $this->searchScores(self::DEFAULT_COLL, 'zebra');

        // Content match +20, phrase bonus +15 (content holds the term).
        $this->assertSame(35.0, $scores['beta']);
        // Tag match +10 only — at the default threshold of 10 it survives.
        $this->assertSame(10.0, $scores['gamma']);
    }

    public function testMultiWordTermScoresPerTermPlusTheFullTermTitleMatch(): void
    {
        $scores = $this->searchScores(self::DEFAULT_COLL, 'hello world');

        // Title holds the full term: +40 + bonus 15 = 55.
        $this->assertSame(55.0, $scores['alpha']);
        // Title holds the full term too (+40 +15), content matches "world"
        // in the multi-word branch: +8.
        $this->assertSame(63.0, $scores['delta']);
        $this->assertGreaterThan($scores['alpha'], $scores['delta']);
    }

    public function testEmptyTermReturnsNoResults(): void
    {
        $results = (new Search([$this->collection(self::DEFAULT_COLL)]))
            ->query('')
            ->results();

        $this->assertTrue($results->isEmpty());
        $this->assertSame(0, $results->getTotalHits());
    }

    public function testMinScoreThresholdCutsLowerScoringHits(): void
    {
        $results = (new Search([$this->collection(self::DEFAULT_COLL)]))
            ->query('guide')
            ->minScore(50.0)
            ->results();
        $flat = $results->toFlatArray();

        // Delta's title holds "guide": 40 + 15 = 55, the only hit clearing
        // 50 ("hello" would keep alpha and delta, both at 55 — this term is
        // held by delta alone, pinning the cut rather than a tie).
        $this->assertCount(1, $flat);
        $this->assertSame('delta', $flat[0]['entry']['slug']);
        $this->assertSame(55.0, $flat[0]['score']);
    }

    public function testBlueprintSearchFieldsOverrideRemovesContentAndAddsTheField(): void
    {
        $scores = $this->searchScores(self::OVERRIDE_COLL, 'zebra');

        // The override names [title, subtitle]: the entry whose CONTENT
        // holds the term no longer scores at all (content is not a search
        // field under the override), the entry whose SUBTITLE holds it
        // scores the additional-field +10.
        $this->assertArrayNotHasKey('ov-hidden', $scores);
        $this->assertSame(10.0, $scores['ov-shown']);
    }

    // ========================
    // helpers
    // ========================

    /**
     * @return array<string, float> slug => score, over every hit
     */
    private function searchScores(string $collectionName, string $term): array
    {
        $search = new Search([$this->collection($collectionName)]);
        $flat = $search->query($term)->limit(100)->results()->toFlatArray();

        $scores = [];
        foreach ($flat as $row) {
            $scores[$row['entry']['slug']] = $row['score'];
        }

        return $scores;
    }

    private function collection(string $name): Collection
    {
        $collection = Collection::findByName($name);
        $this->assertNotNull($collection, 'fixture collection ' . $name . ' not found');

        return $collection;
    }

    private function seedDefaultCollection(): void
    {
        $dir = CONTENT_COLLECTIONS_DIR . '/' . self::DEFAULT_COLL;
        mkdir($dir, 0777, true);
        file_put_contents($dir . '/_config.yml', implode("\n", [
            'name: Q52 Char Default',
            'blueprint:',
            '  fields:',
            '    title:',
            '      type: text',
            '    excerpt:',
            '      type: textarea',
            '    content:',
            '      type: markdown',
            '    status:',
            '      type: select',
            '      default: published',
            '      options:',
            '        published: Published',
            '        draft: Draft',
            '',
        ]));

        $entries = [
            'alpha.md' => "---\ntitle: Hello World\nstatus: published\n---\nJust content here.",
            'beta.md' => "---\ntitle: Animal notes\nstatus: published\n---\nThe zebra stripes.",
            'gamma.md' => "---\ntitle: Plain\ntags: zebra, lion\nstatus: published\n---\nNothing here.",
            'delta.md' => "---\ntitle: Hello World Guide\nstatus: published\n---\nAbout the world.",
        ];
        foreach ($entries as $file => $body) {
            file_put_contents($dir . '/' . $file, $body);
        }
    }

    private function seedOverrideCollection(): void
    {
        $dir = CONTENT_COLLECTIONS_DIR . '/' . self::OVERRIDE_COLL;
        mkdir($dir, 0777, true);
        file_put_contents($dir . '/_config.yml', implode("\n", [
            'name: Q52 Char Override',
            'blueprint:',
            '  searchFields:',
            '    - title',
            '    - subtitle',
            '  fields:',
            '    title:',
            '      type: text',
            '    subtitle:',
            '      type: text',
            '    content:',
            '      type: markdown',
            '',
        ]));

        $entries = [
            'ov-hidden.md' => "---\ntitle: No match\nstatus: published\n---\nThe zebra hides here.",
            'ov-shown.md' => "---\ntitle: No match\nsubtitle: The zebra appears\nstatus: published\n---\nNothing.",
        ];
        foreach ($entries as $file => $body) {
            file_put_contents($dir . '/' . $file, $body);
        }
    }

    private function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($items as $item) {
            if ($item->isDir()) {
                @rmdir($item->getPathname());
            } else {
                @unlink($item->getPathname());
            }
        }
        @rmdir($dir);
    }
}
