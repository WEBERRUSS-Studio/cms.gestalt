<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use gestalt\Collection;
use gestalt\Log;
use gestalt\Revision;
use gestalt\tests\TestCase;

/**
 * QUALITY-95 — the history door degrades per snapshot and alarms (issue #554).
 *
 * DATA-FS-7 (2026-12-16 full-sweep campaign): Revision::getHistory() threw a
 * RuntimeException on the FIRST unreadable or unparseable snapshot — one
 * corrupt byte in one file erased the entry's whole history — and the API
 * catch answered a generic 500 with no Log:: call, so the operator heard
 * nothing. The posture decision on the row moves the QUALITY-75 pattern to
 * the revision walk: a snapshot this reader cannot read is skipped, the
 * readable ones render, and each skip is LOUD once, naming the file (the
 * repair target — an internal path, not entry body).
 *
 * Log isolation rides the CorruptEntryFaultPostureTest pattern (the
 * ExtensionCommandTestBase idiom): a per-test log directory through the
 * private static, readable for assertions.
 */
final class RevisionHistoryFaultPostureTest extends TestCase
{
    private string $suffix = '';
    private string $collectionName = '';
    private string $revisionDir = '';
    private string $pageSlug = '';
    private string $pageRevisionDir = '';
    private string $logDir = '';
    private ?string $savedLogDir = null;
    private ?int $savedMinLevel = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->suffix = uniqid('', true);

        $this->logDir = TESTS_DIR . '/tmp/q95-posture-' . $this->suffix;
        $logDir = new \ReflectionProperty(Log::class, 'logDir');
        $minLevel = new \ReflectionProperty(Log::class, 'minLevel');
        $this->savedLogDir = $logDir->getValue();
        $this->savedMinLevel = $minLevel->getValue();
        $logDir->setValue(null, $this->logDir);
        $minLevel->setValue(null, Log::WARNING);
    }

    protected function tearDown(): void
    {
        $logDir = new \ReflectionProperty(Log::class, 'logDir');
        $minLevel = new \ReflectionProperty(Log::class, 'minLevel');
        $logDir->setValue(null, $this->savedLogDir);
        $minLevel->setValue(null, $this->savedMinLevel);

        if ($this->collectionName !== '') {
            foreach ([$this->revisionDir, CONTENT_DIR . '/collections/' . $this->collectionName] as $dir) {
                if (is_dir($dir)) {
                    exec('rm -rf ' . escapeshellarg($dir));
                }
            }
        }
        if ($this->pageRevisionDir !== '' && is_dir($this->pageRevisionDir)) {
            exec('rm -rf ' . escapeshellarg($this->pageRevisionDir));
        }
        if (is_dir($this->logDir)) {
            exec('rm -rf ' . escapeshellarg($this->logDir));
        }
        parent::tearDown();
    }

    /**
     * Seed a scratch collection whose entry carries three revision
     * snapshots written in the shipped toArray shape (versions written out
     * of order; the walk sorts descending).
     */
    private function seedHistory(): void
    {
        $this->collectionName = 'q95-' . $this->suffix;
        $collectionDir = CONTENT_DIR . '/collections/' . $this->collectionName;
        mkdir($collectionDir, 0755, true);
        file_put_contents($collectionDir . '/_config.yml', "name: Q95\nrevisions: true\nblueprint:\n  fields:\n    title:\n      type: text\n");
        file_put_contents($collectionDir . '/story.md', "---\ntitle: Story\n---\n\nBody.\n");

        $this->revisionDir = CONTENT_REVISIONS_DIR . '/' . $this->collectionName . '/story';
        mkdir($this->revisionDir, 0755, true);
        foreach ([1, 2, 3] as $version) {
            $this->writeSnapshot($version, "Title v{$version}");
        }
    }

    private function writeSnapshot(int $version, string $title): void
    {
        $payload = [
            'collectionName' => $this->collectionName,
            'entrySlug' => 'story',
            'version' => $version,
            'fields' => ['title' => $title],
            'changedBy' => 'tester',
            'changeSummary' => "seed v{$version}",
            'createdAt' => 1700000000 + $version,
        ];
        file_put_contents(
            $this->revisionDir . '/' . str_pad((string) $version, 6, '0', STR_PAD_LEFT) . '.json',
            json_encode($payload, JSON_PRETTY_PRINT)
        );
    }

    private function seedPageHistory(): void
    {
        $this->pageSlug = 'q95-page-' . $this->suffix;
        $this->pageRevisionDir = CONTENT_REVISIONS_DIR . '/pages/' . $this->pageSlug;
        mkdir($this->pageRevisionDir, 0755, true);
        foreach ([1, 2, 3] as $version) {
            $payload = [
                'collectionName' => 'pages',
                'entrySlug' => $this->pageSlug,
                'version' => $version,
                'fields' => ['title' => "Page v{$version}"],
                'changedBy' => 'tester',
                'changeSummary' => "page v{$version}",
                'createdAt' => 1700000000 + $version,
            ];
            file_put_contents(
                $this->pageRevisionDir . '/v' . str_pad((string) $version, 5, '0', STR_PAD_LEFT) . '.json',
                json_encode($payload, JSON_PRETTY_PRINT)
            );
        }
    }

    /** @return list<int> versions the walk returned */
    private function versions(): array
    {
        $collection = Collection::findByName($this->collectionName);
        $this->assertNotNull($collection);
        return array_map(
            static fn (Revision $revision): int => $revision->version(),
            Revision::getHistory($collection, 'story')
        );
    }

    /** @return list<int> page versions the walk returned */
    private function pageVersions(): array
    {
        return array_map(
            static fn (Revision $revision): int => $revision->version(),
            Revision::getPageHistory($this->pageSlug)
        );
    }

    private function log(): string
    {
        $file = $this->logDir . '/' . date('Y-m') . '.log';
        return is_file($file) ? (string) file_get_contents($file) : '';
    }

    public function testACorruptSnapshotDegradesItselfNotTheHistory(): void
    {
        // Red first on main: shipped throws on the corrupt file — the whole
        // door answers nothing and the log stays empty.
        $this->seedHistory();
        $corrupt = $this->revisionDir . '/000002.json';
        file_put_contents($corrupt, '{"version": 2, "fields": {"title": "Half Wri');

        // The readable snapshots render, version-descending, one hole at v2.
        $this->assertSame([3, 1], $this->versions(), 'the corrupt snapshot is skipped, the walk order stands');

        // The degradation is LOUD exactly once, naming the file — the
        // repair target. Shipped: the catch at the API answered a silent 500.
        $log = $this->log();
        $this->assertStringContainsString('000002.json', $log, 'the skip must name the snapshot file');
        $this->assertSame(
            1,
            substr_count($log, '000002.json'),
            'one named line per bad snapshot, not one per access'
        );
    }

    public function testAnUnreadableSnapshotDegradesLoudly(): void
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            $this->markTestSkipped('a root reader is not stopped by chmod 000');
        }

        $this->seedHistory();
        $broken = $this->revisionDir . '/000002.json';
        chmod($broken, 0000);

        try {
            $this->assertSame([3, 1], $this->versions(), 'an unreadable snapshot leaves the readable history');

            $log = $this->log();
            $this->assertStringContainsString('000002.json', $log, 'the skip must name the snapshot file');
            $this->assertSame(1, substr_count($log, '000002.json'), 'one named line per bad snapshot');
        } finally {
            chmod($broken, 0644);
        }
    }

    public function testAnInvalidSchemaDegradesItselfAndAlarms(): void
    {
        $this->seedHistory();
        $broken = $this->revisionDir . '/000002.json';
        file_put_contents($broken, '{"version":2,"fields":"not-an-array"}');

        $this->assertSame([3, 1], $this->versions());
        $this->assertSame(1, substr_count($this->log(), '000002.json'));
    }

    public function testAMissingVersionDegradesItselfAndAlarms(): void
    {
        $this->seedHistory();
        $broken = $this->revisionDir . '/000002.json';
        file_put_contents($broken, '{"fields":[]}');

        $this->assertSame([3, 1], $this->versions());
        $this->assertSame(1, substr_count($this->log(), '000002.json'));
    }

    public function testPageHistoryDegradesItselfAndAlarms(): void
    {
        $this->seedPageHistory();
        $broken = $this->pageRevisionDir . '/v00002.json';
        file_put_contents($broken, '{not-json');

        $this->assertSame([3, 1], $this->pageVersions());
        $this->assertSame(1, substr_count($this->log(), 'v00002.json'));
    }

    public function testEntrySingleVersionReaderAlarmsAndSkipsInvalidSchema(): void
    {
        $this->seedHistory();
        $broken = $this->revisionDir . '/v00002.json';
        file_put_contents($broken, '{"version":2,"fields":"not-an-array"}');
        $collection = Collection::findByName($this->collectionName);
        $this->assertNotNull($collection);

        $this->assertNull(Revision::getVersion($collection, 'story', 2));
        $this->assertSame(1, substr_count($this->log(), 'v00002.json'));
    }

    public function testPageSingleVersionReaderAlarmsAndSkipsMissingVersion(): void
    {
        $this->seedPageHistory();
        $broken = $this->pageRevisionDir . '/v00002.json';
        file_put_contents($broken, '{"fields":[]}');

        $this->assertNull(Revision::getPageVersion($this->pageSlug, 2));
        $this->assertSame(1, substr_count($this->log(), 'v00002.json'));
    }

    public function testAHealthyHistoryAlarmsNothing(): void
    {
        // The walk does not newly chatter when every snapshot reads.
        $this->seedHistory();

        $this->assertSame([3, 2, 1], $this->versions());
        $this->assertSame('', $this->log(), 'a clean walk writes no alarm line');
    }
}
