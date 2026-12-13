<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use gestalt\Collection;
use gestalt\Entry;
use gestalt\tests\TestCase;

/**
 * Content isolation: a test run must not leave a single byte in content/.
 *
 * Measured before this guard (core, plain `phpunit`): the run left four
 * revision files in the real content tree — content/revisions/news/new-slug/,
 * content/revisions/news/blocked-target/ and two e9-globals revision directories.
 * In this repository that residue hides behind the ignored
 * /content/; in a project that versions its content (weberruss.studio/www/content)
 * the same run produces a diff of files no user ever created.
 *
 * tests/bootstrap.php therefore points CONTENT_DIR at a fresh copy of content/
 * under tests/tmp/. These tests guard that arrangement: the constant, the
 * derived directories, the behaviour of a real write, and the one place per
 * file where a content path may be spelled out at all.
 */
final class ContentIsolationTest extends TestCase
{
    /**
     * The save probe's footprint (collection directory, revision directory),
     * removed in tearDown — see the cleanup's comment there.
     *
     * @var array<int,string>
     */
    private array $probeDirs = [];

    /**
     * Files allowed to name the real content path: the entry points that
     * *define* CONTENT_DIR, and one fallback for a context where the constant
     * is not defined at all.
     *
     * @var array<string,string> path => reason
     */
    private const ALLOWED_CONTENT_PATH_HARDCODES = [
        'index.php' => 'entry point: defines CONTENT_DIR',
        'api/bootstrap.php' => 'entry point: defines CONTENT_DIR',
        'panel/index.php' => 'entry point: defines CONTENT_DIR',
        'core/security/api-token-manager.php' => 'fallback branch: only used when CONTENT_DIR is undefined',
    ];

    /** @var list<string> production roots to scan */
    private const SCAN_ROOTS = ['api', 'core', 'panel', 'site'];

    public function testContentDirIsTheScratchCopyNotTheRepoTree(): void
    {
        $scratch = realpath(TESTS_DIR . '/tmp/content');
        $real = realpath(BASE_PATH . '/content');

        $this->assertNotFalse($scratch, 'tests/bootstrap.php must create the scratch content tree.');
        $this->assertSame($scratch, realpath(CONTENT_DIR), 'CONTENT_DIR must be the scratch copy.');
        $this->assertNotSame($real, $scratch, 'CONTENT_DIR must not be the versioned content tree.');
    }

    public function testDerivedContentDirsFollowTheScratch(): void
    {
        foreach (['CONTENT_COLLECTIONS_DIR', 'CONTENT_TRASH_DIR', 'CONTENT_REVISIONS_DIR'] as $name) {
            $this->assertStringStartsWith(
                realpath(CONTENT_DIR) . DIRECTORY_SEPARATOR,
                realpath(constant($name)) ?: constant($name),
                "{$name} must live under the scratch copy, not beside the real content tree.",
            );
        }
    }

    /**
     * The exact operation that used to leave residue: an entry save that records
     * a revision. It must land in the scratch copy and change nothing in content/.
     */
    public function testAnEntrySaveLeavesTheRealContentTreeUntouched(): void
    {
        $real = BASE_PATH . '/content';
        $before = $this->fingerprint($real);

        $collectionName = 'isolation-probe-' . uniqid();
        $collectionDir = CONTENT_COLLECTIONS_DIR . '/' . $collectionName;
        // Recorded before the write: tearDown removes the footprint even when
        // an assertion below fails mid-test.
        $this->probeDirs[] = $collectionDir;
        $this->probeDirs[] = CONTENT_REVISIONS_DIR . '/' . $collectionName;
        $this->assertTrue(mkdir($collectionDir, 0777, true));
        file_put_contents(
            $collectionDir . '/_config.yml',
            "name: {$collectionName}\n"
            . "title: Isolation Probe\n"
            . "blueprint:\n"
            . "  fields:\n"
            . "    title:\n"
            . "      type: text\n"
        );

        $collection = Collection::findByName($collectionName);
        $entry = new Entry($collection->directory(), 'probe-entry.md', $collection);
        $entry->save(['title' => 'Probe'], true);
        // A first save has no previous state to record; the revision arrives on
        // the update — the same path that produced the old residue.
        $entry->save(['title' => 'Probe, second state'], true);

        // The write happened — in the scratch copy.
        $this->assertFileExists($collectionDir . '/probe-entry.md');
        $this->assertDirectoryExists(CONTENT_REVISIONS_DIR . '/' . $collectionName);

        // And nothing of it reached the real tree.
        $this->assertDirectoryDoesNotExist($real . '/collections/' . $collectionName);
        $this->assertDirectoryDoesNotExist($real . '/revisions/' . $collectionName);
        $this->assertSame($before, $this->fingerprint($real), 'A test write changed the versioned content tree.');
    }

    public function testProductionCodeResolvesContentThroughConstants(): void
    {
        $offending = [];

        foreach (self::SCAN_ROOTS as $root) {
            $dir = BASE_PATH . '/' . $root;
            if (!is_dir($dir)) {
                continue;
            }
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
            foreach ($iterator as $file) {
                /** @var \SplFileInfo $file */
                if ($file->getExtension() !== 'php') {
                    continue;
                }
                $relative = ltrim(str_replace(BASE_PATH, '', $file->getPathname()), '/');
                $contents = (string) file_get_contents($file->getPathname());

                foreach ($this->hardcodedContentLines($contents) as $line) {
                    if (isset(self::ALLOWED_CONTENT_PATH_HARDCODES[$relative])) {
                        continue;
                    }
                    $offending[] = "{$relative}:{$line} builds a content path from BASE_PATH — use CONTENT_DIR/CONTENT_COLLECTIONS_DIR/CONTENT_TRASH_DIR/CONTENT_REVISIONS_DIR";
                }
            }
        }

        $this->assertSame([], $offending, 'Only the entry points may name the real content path:');
    }

    public function testScratchTreeIsIgnored(): void
    {
        $gitignore = (string) file_get_contents(BASE_PATH . '/.gitignore');

        $this->assertMatchesRegularExpression(
            '/^\/tests\/tmp\/$/m',
            $gitignore,
            'The test scratch tree must stay out of git, otherwise the next run commits its residue.',
        );
    }

    protected function tearDown(): void
    {
        // The probe's footprint leaves with it. A leftover collection is a
        // leftover route surface: every later test in the run scans the same
        // scratch tree, and once undated entries are routable (EXIT-10) a
        // stray collection whose entries have no renderable template answers
        // 404 — measured: the export tests died rendering the probe route.
        // The scratch is run-scoped (tests/tmp/, gitignored); that never meant
        // tests after this one inherit the probe.
        foreach ($this->probeDirs as $dir) {
            $this->removeTree($dir);
        }
        $this->probeDirs = [];

        parent::tearDown();
    }

    /**
     * Recursive removal of one directory tree; a missing path is a no-op.
     */
    private function removeTree(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = scandir($dir) ?: [];
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . '/' . $item;
            is_dir($path) ? $this->removeTree($path) : @unlink($path);
        }
        @rmdir($dir);
    }

    /**
     * Line numbers of the file that spell out a content path from BASE_PATH.
     *
     * @return list<int>
     */
    private function hardcodedContentLines(string $contents): array
    {
        $lines = explode("\n", $contents);
        $hits = [];

        foreach ($lines as $index => $line) {
            if (str_contains($line, "BASE_PATH . '/content")) {
                $hits[] = $index + 1;
            }
        }

        return $hits;
    }

    /**
     * Stable fingerprint of a directory tree: path, size and mtime of every file.
     *
     * @return list<string>
     */
    private function fingerprint(string $dir): array
    {
        $print = [];

        if (!is_dir($dir)) {
            return $print;
        }

        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            /** @var \SplFileInfo $file */
            $print[] = str_replace($dir . '/', '', $file->getPathname()) . '|' . $file->getSize() . '|' . $file->getMTime();
        }

        sort($print);

        return $print;
    }
}
