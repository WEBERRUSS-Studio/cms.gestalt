<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use gestalt\Collection;
use gestalt\ContentMigrator;
use gestalt\Revision;
use PHPUnit\Framework\TestCase;

/**
 * The identity claim becomes a gate at the create door (QUALITY-92,
 * issue #574 — the slug half of the decided identity rule).
 *
 * A content item IS (collection, slug, locale, ___id) — but revisions key on
 * (collection, slug), and create() de-collided FILENAMES only: the counter
 * fired only when the same-day filename existed. Same slug, different date —
 * the duplicate flow's everyday shape — meant one slug, ONE revision dir,
 * interleaved versions, and findBySlug answering whichever entry the list
 * happens to read first: restore-by-slug could write the wrong entry's
 * state. The lifecycle twin: a deleted entry keeps its revision family, and
 * a new entry created onto that slug INHERITS the dead entry's history.
 *
 * The gate (the decided identity rule): creation-time de-collision extends to the slug across
 * the whole collection — every date, every locale variant, and every
 * ORPHANED revision family. The counter mechanism is the one create()
 * already had; the SCOPE of what it asks is what the identity claim decides.
 *
 * Translations are NOT collisions: cloneToLocale shares the slug by design
 * (locale is the identity component) and does not pass through create() —
 * pinned so the gate cannot be widened into breaking that.
 */
final class SlugUniquenessGateTest extends TestCase
{
    private string $suffix = '';
    private string $collectionName = '';
    private string $collectionDir = '';
    /** @var array<string,mixed> */
    private array $savedConfig = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->suffix = uniqid('', true);

        // The locale world is pinned per test (EntryFilenameTest's seam and
        // its warning: ambient config differs between local and CI, and the
        // locale-variant neighbour below depends on `de` being configured).
        $property = new \ReflectionProperty(\gestalt\Application::class, 'config');
        $this->savedConfig = (array) $property->getValue(\gestalt\Application::instance());
        $property->setValue(\gestalt\Application::instance(), array_merge($this->savedConfig, [
            'locale' => ['available_locales' => ['en', 'de'], 'default_locale' => 'en'],
        ]));

        $this->collectionName = 'q92-' . $this->suffix;
        $this->collectionDir = CONTENT_DIR . '/collections/' . $this->collectionName;
        mkdir($this->collectionDir, 0755, true);
        file_put_contents($this->collectionDir . '/_config.yml', "name: Q92\ntemplate: q92\nrevisions: true\n");
        Collection::clearCache($this->collectionName);
    }

    protected function tearDown(): void
    {
        $property = new \ReflectionProperty(\gestalt\Application::class, 'config');
        $property->setValue(\gestalt\Application::instance(), $this->savedConfig);

        if ($this->collectionDir !== '' && is_dir($this->collectionDir)) {
            foreach (scandir($this->collectionDir) ?: [] as $f) {
                if ($f !== '.' && $f !== '..') {
                    @unlink($this->collectionDir . '/' . $f);
                }
            }
            @rmdir($this->collectionDir);
        }
        $revDir = CONTENT_REVISIONS_DIR . '/' . $this->collectionName;
        if (is_dir($revDir)) {
            exec('rm -rf ' . escapeshellarg($revDir));
        }
        Collection::clearCache($this->collectionName);
        cache()->forget('collections:list');
        parent::tearDown();
    }

    private function collection(): Collection
    {
        $c = Collection::findByName($this->collectionName);
        $this->assertNotNull($c);
        return $c;
    }

    public function testTheSameTitleOnDifferentDatesGetsDistinctSlugsAndSeparateRevisionFamilies(): void
    {
        $collection = $this->collection();

        // The pre-fix measurement: BOTH entries were slug `hello`, ONE dir
        // interleaved v00001..v00004, and findBySlug answered one of them for
        // both. Different dates — the filename counter never fired.
        $a = $collection->create(['title' => 'Hello', 'date' => '2026-01-01', 'content' => 'First.']);
        $b = $collection->create(['title' => 'Hello', 'date' => '2026-02-02', 'content' => 'Second.']);

        // A create writes no revision (the recorded posture: saves of an
        // EXISTING entry record the state they replace) — one save each, so
        // each family carries its entry's state. Pre-fix these landed in
        // ONE dir for one slug, interleaved v00001..v00004.
        $a->save(['title' => 'Hello', 'content' => 'First.']);
        $b->save(['title' => 'Hello', 'content' => 'Second.']);

        $this->assertNotSame($a->slug(), $b->slug(), 'two entries, one collection: one slug cannot carry two identities');

        $revBase = CONTENT_REVISIONS_DIR . '/' . $this->collectionName;
        $this->assertDirectoryExists($revBase . '/' . $a->slug());
        $this->assertDirectoryExists($revBase . '/' . $b->slug());

        // Each family holds ONLY its own entry's snapshots: the versions of a
        // family all decode to that entry's body.
        $historyA = Revision::getHistory($collection, $a->slug());
        $historyB = Revision::getHistory($collection, $b->slug());
        $this->assertNotCount(0, $historyA);
        $this->assertNotCount(0, $historyB);
        $this->assertCount(count($historyA), $historyB, 'neither family borrowed versions from the other');
        foreach ($historyA as $rev) {
            $this->assertSame('First.', $rev->fields()['content'] ?? '', 'the family is ONE entry history');
        }
        foreach ($historyB as $rev) {
            $this->assertSame('Second.', $rev->fields()['content'] ?? '', 'the family is ONE entry history');
        }
    }

    public function testAnExplicitCollidingSlugIsTakenLikeTheFilenameWas(): void
    {
        $collection = $this->collection();

        $a = $collection->create(['title' => 'Original', 'slug' => 'planned', 'date' => '2026-01-01']);
        $b = $collection->create(['title' => 'Other', 'slug' => 'planned', 'date' => '2026-03-03']);

        $this->assertSame('planned', $a->slug());
        $this->assertSame('planned-1', $b->slug(), 'the counter mechanism is old; asking the SLUG is new');
    }

    public function testADeletedEntryKeepsItsSlugTakenAndGetHistoryStaysHonest(): void
    {
        $collection = $this->collection();

        $a = $collection->create(['title' => 'Gone', 'date' => '2026-01-01', 'content' => 'Dead.']);
        $slug = $a->slug();
        $this->assertTrue($a->delete(false), 'hard delete keeps the revision family (the recorded posture)');

        $orphanFamily = Revision::getHistory($collection, $slug);
        $this->assertNotCount(0, $orphanFamily, 'the orphan family is the state the row names');

        $b = $collection->create(['title' => 'Gone', 'date' => '2026-05-05', 'content' => 'Alive.']);

        $this->assertNotSame($slug, $b->slug(), 'a slug whose revision family survives its entry is taken too — no inherited history');
        $this->assertSame([], Revision::getHistory($collection, $b->slug()), 'the new entry history starts EMPTY, not with the dead entry snapshots');
    }

    public function testTheLocaleVariantPathSharesItsSlugByDesignAndStaysUntouched(): void
    {
        $collection = $this->collection();

        $a = $collection->create(['title' => 'Translation', 'date' => '2026-01-01']);
        $clone = $a->cloneToLocale('de');

        $this->assertSame($a->slug(), $clone->slug(), 'locale is the identity component, not a collision — the gate lives at create() only');
    }
}
