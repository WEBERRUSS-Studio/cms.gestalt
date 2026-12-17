<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use gestalt\Collection;
use gestalt\ContentMigrator;
use gestalt\Log;
use gestalt\utils\ContentReader;
use PHPUnit\Framework\TestCase;

/**
 * The fence shape gets its third answer (FORMAT-08, issue #572 — the
 * decided rule: ambiguous shape, alarm + skip, never reinterpret).
 *
 * A file that OPENS the frontmatter fence (`---` at byte 0) and never closes
it
 * used to be reinterpreted at both doors: the runtime hard-cut read it as
 * `fields=[]` — an entry that listed with a NULL title and, through
 * `isPublished()`'s default, published as a plausible empty skeleton the
 * static freeze rendered; the migrator's binary `hasFence` test sent it to
 * the legacy reader, which discards the frontmatter side with no alarm and
 * reports the file migrated. One ambiguous shape, two silent
 * reclassifications.
 *
 * The decided rule: alarm + skip, never reinterpret. These pins:
 *   - the reader alarms, naming the file, and STILL returns [] (the skip
 *     semantics of FORMAT-04's hard cut stand — the silence is what goes);
 *   - the entry never publishes: isPublished() answers false for the shape
 *     while the neighbours (complete fence, no fence at all) are untouched;
 *   - the migrator refuses: 'failed', nothing written, the loss it prevents
 *     named in the log — while the `===` conversion and the skipped path
 *     keep their exact behaviour.
 *
 * Log isolation rides the CorruptEntryFaultPostureTest pattern: reflection
 * onto Log's static directory, one scratch directory per test.
 */
final class FenceShapeThirdAnswerTest extends TestCase
{
    private string $suffix = '';
    private string $logDir = '';
    private ?string $savedLogDir = null;
    private ?int $savedMinLevel = null;

    private string $collectionName = '';
    private string $collectionDir = '';
    private string $migrateDir = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->suffix = uniqid('', true);

        $logDirProp = new \ReflectionProperty(Log::class, 'logDir');
        $minLevelProp = new \ReflectionProperty(Log::class, 'minLevel');
        $this->savedLogDir = $logDirProp->getValue();
        $this->savedMinLevel = $minLevelProp->getValue();
        $this->logDir = sys_get_temp_dir() . '/gestalt-fence-log-' . $this->suffix;
        mkdir($this->logDir, 0777, true);
        $logDirProp->setValue(null, $this->logDir);
        $minLevelProp->setValue(null, Log::WARNING);
    }

    protected function tearDown(): void
    {
        $logDirProp = new \ReflectionProperty(Log::class, 'logDir');
        $minLevelProp = new \ReflectionProperty(Log::class, 'minLevel');
        $logDirProp->setValue(null, $this->savedLogDir);
        $minLevelProp->setValue(null, $this->savedMinLevel);
        if (is_dir($this->logDir)) {
            exec('rm -rf ' . escapeshellarg($this->logDir));
        }
        if ($this->collectionDir !== '') {
            foreach (scandir($this->collectionDir) ?: [] as $f) {
                if ($f !== '.' && $f !== '..') {
                    @unlink($this->collectionDir . '/' . $f);
                }
            }
            @rmdir($this->collectionDir);
            Collection::clearCache($this->collectionName);
        }
        cache()->forget('collections:list');
        if ($this->migrateDir !== '') {
            exec('rm -rf ' . escapeshellarg($this->migrateDir));
        }
        parent::tearDown();
    }

    private function log(): string
    {
        $out = '';
        foreach (glob($this->logDir . '/*.log') ?: [] as $file) {
            $out .= file_get_contents($file);
        }
        return $out;
    }

    // ---------------------------------------------------------------- the reader

    public function testTheReaderAlarmsOnTheOpenerWithoutCloserAndStillSkips(): void
    {
        $raw = "---\ntitle: Half\nstatus: draft\n";

        $this->assertTrue(
            ContentReader::openerWithoutCloser($raw),
            'the shape the row names: fence at byte 0, no closing side'
        );

        $fields = ContentReader::read($raw, '/content/collections/news/half.md');

        $this->assertSame([], $fields, 'skip stays: the half-written frontmatter is not reinterpreted into fields');
        $this->assertStringContainsString('half.md', $this->log(), 'the alarm names the file');
    }

    public function testTheNeighbourShapesStayExactlyThemselves(): void
    {
        // A complete fence: read normally, no alarm.
        $this->assertSame(
            ['title' => 'Whole', 'content' => 'Body.'],
            ContentReader::read("---\ntitle: Whole\n---\n\nBody.\n", '/whole.md')
        );
        // No opener at all (the FORMAT-04 hard cut): [] with NO alarm — the
        // alarm belongs to the ambiguous shape, not to legacy content.
        $this->assertSame([], ContentReader::read("Pure markdown body.\n", '/plain.md'));
        // The closer at EOF (FENCE allows \z): still a fence, no alarm.
        $this->assertNotEmpty(ContentReader::read("---\ntitle: Eof\n---", '/eof.md'));

        $this->assertSame('', $this->log(), 'none of the three neighbours alarms');
    }

    // ---------------------------------------------------------------- the entry door

    public function testTheBrokenFenceEntryNeverPublishesWhileItsNeighboursDo(): void
    {
        $this->collectionName = 'f08-' . $this->suffix;
        $this->collectionDir = CONTENT_DIR . '/collections/' . $this->collectionName;
        mkdir($this->collectionDir, 0755, true);
        file_put_contents($this->collectionDir . '/_config.yml', "name: F08\ntemplate: f08\n");
        file_put_contents($this->collectionDir . '/half.md', "---\ntitle: Half\n");
        file_put_contents($this->collectionDir . '/whole.md', "---\ntitle: Whole\n---\n\nBody.\n");
        file_put_contents($this->collectionDir . '/plain.md', "Just a body, no fence at all.\n");
        Collection::clearCache($this->collectionName);

        $collection = Collection::findByName($this->collectionName);
        $this->assertNotNull($collection);

        $published = [];
        foreach ($collection->entries() as $entry) {
            if ($entry->isPublished()) {
                $published[] = $entry->slug();
            }
        }

        $this->assertNotContains('half', $published, 'the ambiguous shape is never published as an empty skeleton');
        $this->assertContains('whole', $published, 'the complete fence is untouched');
        $this->assertContains('plain', $published, 'the no-fence default (legacy listing) is untouched');
    }

    // ---------------------------------------------------------------- the migrator door

    public function testALegacyCacheEntryWithoutTheFlagIsRejectedAndReparsed(): void
    {
        // The entry cache grew the 'fb' key (QUALITY-58's precedent: a
        // payload without the validator shape is rejected, not trusted).
        // A cache entry from before the deploy must not starve the gate:
        // plant the old payload — fields plus a current validator, no flag —
        // and the load must re-parse the broken file and refuse it.
        $this->collectionName = 'f08c-' . $this->suffix;
        $this->collectionDir = CONTENT_DIR . '/collections/' . $this->collectionName;
        mkdir($this->collectionDir, 0755, true);
        file_put_contents($this->collectionDir . '/_config.yml', "name: F08C\ntemplate: f08c\n");
        $file = $this->collectionDir . '/half.md';
        file_put_contents($file, "---\ntitle: Half\n");
        Collection::clearCache($this->collectionName);

        if (!cache_enabled()) {
            $this->markTestSkipped('the legacy-payload rejection is about the cache');
        }

        cache()->set(
            'entry:' . $this->collectionName . ':half.md:' . \gestalt\Locale::current(),
            ['fields' => ['title' => 'Half'], 'v' => contentFileValidator($file)]
        );

        $collection = Collection::findByName($this->collectionName);
        $this->assertNotNull($collection);
        $seen = false;
        foreach ($collection->entries() as $entry) {
            if ($entry->slug() === 'half') {
                $seen = true;
                $this->assertFalse($entry->isPublished(), 'the stale cache read re-parsed and the gate stands');
            }
        }
        $this->assertTrue($seen, 'the broken entry is still listed — the skip is about publishing, not existence');
    }

    public function testTheMigratorRefusesTheShapeInsteadOfDiscardingIt(): void
    {        $this->migrateDir = sys_get_temp_dir() . '/gestalt-f08-migrate-' . $this->suffix;
        mkdir($this->migrateDir . '/collections/news', 0777, true);

        $broken = $this->migrateDir . '/collections/news/half.md';
        $bytes = "---\ntitle: Half\n\n=== content\nBody that the legacy reader WOULD keep.\n";
        file_put_contents($broken, $bytes);

        $this->assertSame(
            'failed',
            ContentMigrator::migrateFile($broken),
            'the refusal is the existing reported status — not planned, not migrated, not skipped'
        );
        $this->assertSame($bytes, (string) file_get_contents($broken), 'refuse writes nothing');
        $this->assertStringContainsString('half.md', $this->log(), 'the refusal names the file it refuses');

        // The neighbours keep their behaviour byte for byte.
        $this->assertSame('skipped', ContentMigrator::migrateFile($this->migrateDir . '/collections/news/none.md') , 'no file, still skipped');
        $legacy = $this->migrateDir . '/collections/news/legacy.md';
        file_put_contents($legacy, "=== title\nLegacy\n\n=== content\nBody.\n");
        $this->assertSame('planned', ContentMigrator::migrateFile($legacy, true), 'the `===` conversion path is untouched');
    }
}
