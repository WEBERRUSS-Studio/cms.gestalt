<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use gestalt\ContentMigrator;
use gestalt\utils\LegacyFormatReader;
use PHPUnit\Framework\TestCase;

use function renderBlockFields;

/**
 * FORMAT-03 — the migration converter (Decision 0050, plan § 4).
 *
 * One converter turns `===` content files into frontmatter files: the frozen
 * reader reads, FrontmatterWriter (through renderBlockFields()) writes, the
 * content field maps to the body. The claims pinned here are the task's
 * acceptance criteria: the shape (1), idempotency by fence detection (2),
 * dry-run (3), write-then-replace (4), the scope — entries, pages, locale
 * variants and trashed files migrate; blueprints, revisions and sidecars do
 * not (5) — and the byte-equality of the conversion with the emitter (7).
 */
final class ContentMigratorTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/gestalt-migrate-' . uniqid();
        $this->mkdir($this->dir . '/collections/news');
        $this->mkdir($this->dir . '/01.home');
        $this->mkdir($this->dir . '/01.home/deep');
        $this->mkdir($this->dir . '/02.about');
        $this->mkdir($this->dir . '/03.contact');
        $this->mkdir($this->dir . '/revisions/news/2026-01-01.post');
        $this->mkdir($this->dir . '/trash/news');

        file_put_contents($this->dir . '/collections/news/2026-01-01.post.md', self::entry());
        file_put_contents($this->dir . '/collections/news/2026-01-01.post.de.md', str_replace('Hello World', 'Hallo Welt', self::entry()));
        file_put_contents($this->dir . '/collections/news/hostile.md', self::hostileEntry());
        file_put_contents($this->dir . '/collections/news/_config.yml', "name: News\nblueprint:\n  fields:\n    title:\n      type: text\n");
        file_put_contents($this->dir . '/01.home/index.md', "=== title\nHome\n\n=== content\nHome body.\n\n");
        file_put_contents($this->dir . '/01.home/index.de.md', "=== title\nStart\n\n=== content\nStart body.\n\n");
        file_put_contents($this->dir . '/01.home/deep/index.md', "=== title\nDeep\n\n=== content\nDeep body.\n\n");
        file_put_contents($this->dir . '/02.about/index.md', "---\ntitle: About\n---\nAbout body.\n");
        file_put_contents($this->dir . '/03.contact/index.md', "Pure markdown, no fields, no fence.\n");
        file_put_contents($this->dir . '/revisions/news/2026-01-01.post/v1.json', '{"fields":{"title":"Hello World"}}');
        file_put_contents($this->dir . '/trash/news/2025-12-31.old.md', "=== title\nOld\n\n=== content\nOld body.\n\n");
        file_put_contents($this->dir . '/.migrations.json', '{"applied":{}}');
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->dir);
    }

    private function mkdir(string $dir): void
    {
        mkdir($dir, 0777, true);
    }

    private function removeDirectory(string $dir): void
    {
        foreach (glob($dir . '/*') ?: [] as $file) {
            is_dir($file) ? $this->removeDirectory($file) : @chmod($file, 0644) || @unlink($file);
        }
        foreach (glob($dir . '/.*') ?: [] as $file) {
            if (!str_ends_with($file, '.') && !str_ends_with($file, '..')) {
                is_dir($file) ? $this->removeDirectory($file) : @unlink($file);
            }
        }
        @rmdir($dir);
    }

    /** The shape the old writer left behind: === blocks, blank line between. */
    private static function entry(): string
    {
        return "=== title\nHello World\n\n=== content\nFirst paragraph.\n\nSecond paragraph.\n\n=== tags\na, b\n\n";
    }

    /** A field whose value carries quotes — the emitter's block-scalar path. */
    private static function hostileEntry(): string
    {
        return "=== title\nHe said \"hi\"\n\n=== content\nBody.\n\n";
    }

    /** Every file's bytes, keyed by path relative to the test dir. */
    private function snapshot(): array
    {
        $files = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->dir, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $name = str_replace($this->dir . '/', '', $file->getPathname());
                // *.md.lock sidecars are write infrastructure (withContentWriteLock),
                // never content — the save path leaves them too.
                if (str_ends_with($name, '.lock')) {
                    continue;
                }
                $files[$name] = (string) file_get_contents($file->getPathname());
            }
        }
        ksort($files);

        return $files;
    }

    // ========================
    // Criterion 1 + 7: the shape, and the emitter's bytes
    // ========================

    public function testAnEntryFileIsConvertedWithTheContentFieldAsTheBody(): void
    {
        $path = $this->dir . '/collections/news/2026-01-01.post.md';

        $action = ContentMigrator::migrateFile($path);

        $this->assertSame('migrated', $action);
        $this->assertSame(
            "---\ntitle: Hello World\ntags: a, b\n---\nFirst paragraph.\n\nSecond paragraph.",
            (string) file_get_contents($path),
            'fence in map order, the content field as the body, no trailing newline'
        );
    }

    public function testTheConversionIsTheEmitterOnTheFrozenRead(): void
    {
        // Criterion 7 — one truth, two doors: the converter's output for a
        // given === file equals the FORMAT-02 emitter's output for the same
        // field set. The pin guards against a bespoke write creeping in.
        $files = [
            $this->dir . '/collections/news/2026-01-01.post.md',
            $this->dir . '/collections/news/hostile.md',
            $this->dir . '/01.home/index.md',
            $this->dir . '/trash/news/2025-12-31.old.md',
        ];

        foreach ($files as $path) {
            $raw = (string) file_get_contents($path);
            $expected = renderBlockFields(LegacyFormatReader::read($raw));

            $this->assertSame('migrated', ContentMigrator::migrateFile($path));
            $this->assertSame(
                $expected,
                (string) file_get_contents($path),
                'the converter diverged from the emitter on ' . basename($path)
            );
        }
    }

    public function testARiskyValueEmitsAsABlockScalar(): void
    {
        $path = $this->dir . '/collections/news/hostile.md';

        ContentMigrator::migrateFile($path);

        $this->assertStringContainsString(
            "title: |-\n  He said \"hi\"\n",
            (string) file_get_contents($path),
            'a value with quotes goes through the emitter\'s block-scalar path'
        );
    }

    // ========================
    // Criterion 2: idempotency — the fence is the detection
    // ========================

    public function testASecondRunChangesNoByte(): void
    {
        ContentMigrator::migrateDirectory($this->dir);
        $afterFirst = $this->snapshot();

        ContentMigrator::migrateDirectory($this->dir);
        $afterSecond = $this->snapshot();

        $this->assertSame($afterFirst, $afterSecond, 'a migrated tree is a fixed point');
    }

    public function testAFrontmatterFileWhoseBodyCarriesAMarkerLineIsNotReconverted(): void
    {
        // The load-bearing idempotency fixture: a frontmatter file whose BODY
        // carries a `=== marker` line. The frozen grammar would happily read
        // that line as a field — the fence detection is what keeps the file
        // a frontmatter file. Remove the detection and this pin reddens.
        $path = $this->dir . '/04.handmade/index.md';
        $this->mkdir(dirname($path));
        file_put_contents($path, "---\ntitle: Handmade\n---\nBody.\n=== marker\nQuote.\n");
        $before = (string) file_get_contents($path);

        $this->assertSame('skipped', ContentMigrator::migrateFile($path));
        $this->assertSame($before, (string) file_get_contents($path), 'the file is frontmatter — the body is body');

        ContentMigrator::migrateFile($path);
        $this->assertSame($before, (string) file_get_contents($path), 'and stays so on a second run');
    }

    // ========================
    // Criterion 3: dry-run
    // ========================

    public function testDryRunReportsEveryPlannedChangeAndWritesNothing(): void
    {
        $before = $this->snapshot();

        $report = ContentMigrator::migrateDirectory($this->dir, dryRun: true);

        $this->assertSame($before, $this->snapshot(), 'a dry run writes nothing');

        $actions = [];
        foreach ($report as $line) {
            $actions[$line['file']] = $line['action'];
        }
        $this->assertSame('planned', $actions['collections/news/2026-01-01.post.md']);
        $this->assertSame('planned', $actions['01.home/index.md']);
        $this->assertSame('skipped', $actions['02.about/index.md'], 'an already-migrated file reports skipped');
        $this->assertSame('skipped', $actions['03.contact/index.md'], 'a fieldless file reports skipped');
    }

    // ========================
    // Criterion 4: write-then-replace
    // ========================

    public function testAFailedWriteLeavesTheOriginalIntact(): void
    {
        // The Migrator convention: never throw away data. A file that is
        // neither the directory nor the file itself writable cannot be
        // replaced — the original bytes must survive the attempt (the temp
        // write fails, and it fails before any rename or copy touches the
        // target).
        $locked = $this->dir . '/locked';
        $this->mkdir($locked . '/05.locked');
        $path = $locked . '/05.locked/index.md';
        $original = "=== title\nLocked\n\n=== content\nBody.\n\n";
        file_put_contents($path, $original);
        chmod($locked . '/05.locked', 0555);
        chmod($path, 0444);

        try {
            $this->assertSame('failed', ContentMigrator::migrateFile($path));
            $this->assertSame($original, (string) file_get_contents($path), 'the original survived the failed write');
            $this->assertSame([], glob($locked . '/05.locked/.atomic_*') ?: [], 'no temp file survived');
        } finally {
            chmod($path, 0644);
            chmod($locked . '/05.locked', 0755);
        }
    }

    // ========================
    // Criterion 5: the scope
    // ========================

    public function testEverySurfaceInScopeMigrates(): void
    {
        ContentMigrator::migrateDirectory($this->dir);

        $this->assertStringStartsWith("---\n", (string) file_get_contents($this->dir . '/collections/news/2026-01-01.post.md'), 'entry');
        $this->assertStringStartsWith("---\n", (string) file_get_contents($this->dir . '/collections/news/2026-01-01.post.de.md'), 'entry locale variant');
        $this->assertStringStartsWith("---\n", (string) file_get_contents($this->dir . '/01.home/index.md'), 'page');
        $this->assertStringStartsWith("---\n", (string) file_get_contents($this->dir . '/01.home/index.de.md'), 'page locale variant');
        $this->assertStringStartsWith("---\n", (string) file_get_contents($this->dir . '/01.home/deep/index.md'), 'nested page');
        $this->assertStringStartsWith("---\n", (string) file_get_contents($this->dir . '/trash/news/2025-12-31.old.md'), 'trashed entry — restore() moves it back (trashed-entry.php)');
    }

    public function testBlueprintsRevisionsAndSidecarsAreUntouched(): void
    {
        $untouched = [
            'collections/news/_config.yml',
            'revisions/news/2026-01-01.post/v1.json',
            '.migrations.json',
            '02.about/index.md',
            '03.contact/index.md',
        ];
        $before = $this->snapshot();

        ContentMigrator::migrateDirectory($this->dir);
        $after = $this->snapshot();

        foreach ($untouched as $file) {
            $this->assertSame($before[$file], $after[$file], "{$file} must not be touched");
        }
    }

    // ========================
    // The report
    // ========================

    public function testTheReportNamesEveryFileWithItsAction(): void
    {
        $report = ContentMigrator::migrateDirectory($this->dir);

        $actions = [];
        foreach ($report as $line) {
            $this->assertArrayHasKey('file', $line);
            $this->assertArrayHasKey('action', $line);
            $this->assertContains($line['action'], ['migrated', 'skipped', 'failed']);
            $actions[$line['file']] = $line['action'];
        }

        $this->assertArrayHasKey('collections/news/2026-01-01.post.md', $actions);
        $this->assertArrayHasKey('01.home/index.md', $actions);
        $this->assertArrayHasKey('trash/news/2025-12-31.old.md', $actions);

        $keys = array_keys($actions);
        sort($keys);
        $this->assertSame($keys, array_keys($actions), 'the report is sorted — byte-stable output');
    }
}
