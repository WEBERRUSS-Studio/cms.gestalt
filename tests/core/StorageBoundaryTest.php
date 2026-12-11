<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use gestalt\tests\TestCase;

/**
 * The storage-boundary ratchet (Decision 0055) — the seam a future database
 * driver must be able to cut along, kept free at shrinking-debt prices.
 *
 * Decision 0055 settles the shape of a later DB extension: Markdown stays the
 * canonical portable format, a database attaches as an optional driver inside
 * modules/content (Core untouched), and a content item's identity is
 * (collection, slug, locale, ___id) — never its filename, its directory, or
 * its mtime. What makes that extension cheap or expensive is decided in the
 * present tense: every new feature that spells a content path, lists a
 * directory, or keys on directory()/getFilePath() outside the content module
 * is one more place a store driver cannot reach. This gate freezes the
 * measured coupling sites so the count can only shrink — a new site, or a
 * grown one, fails the suite naming the file.
 *
 * Markers (counted as matching lines, comment-only lines skipped):
 *   scandir         — a directory listing answering "what content exists"
 *   glob            — the same, counted inside the content module only;
 *                     outside it, glob lists media or translation files,
 *                     which are their own stores, not the content store
 *   content-const   — a CONTENT_* constant spelled outside the module
 *   path-accessor   — ->directory() / ->getFilePath() called by a consumer
 *
 * Zones: modules/content/src is the store's home — coupling there is the
 * implementation the future driver replaces, frozen so extraction shrinks
 * it. Everywhere else (api/, cli/, site/, extensions/, other modules) the
 * same markers are leaks. The two entry points that DEFINE the constants
 * (api/bootstrap.php, cli/bootstrap.php) are exempt — the same shape as
 * ContentIsolationTest's allowed hardcodes.
 *
 * Scope is first-party PHP under the roots below. core/ is deliberately not
 * scanned: Core's directory walks serve module/extension discovery, not the
 * content store, and CoreBoundaryTest already refuses it content names.
 */
final class StorageBoundaryTest extends TestCase
{
    private const BASELINE = 'tests/baselines/storage-coupled-sites.txt';

    /** @var list<string> production roots to scan */
    private const ROOTS = ['api', 'site', 'extensions', 'cli', 'modules'];

    private const STORE_HOME = 'modules/content/src/';

    /** @var array<string,string> path => reason the file may spell content paths */
    private const EXEMPT = [
        'api/bootstrap.php' => 'entry point: defines CONTENT_DIR and its derived directories',
        'cli/bootstrap.php' => 'entry point: defines CONTENT_DIR and its derived directories',
    ];

    /** @var array<string,string> marker => line pattern */
    private const MARKERS = [
        'scandir' => '/\bscandir\s*\(/',
        'glob' => '/\bglob\s*\(/',
        'content-const' => '/\bCONTENT_(COLLECTIONS_DIR|TRASH_DIR|REVISIONS_DIR|DIR)\b/',
        'path-accessor' => '/->\s*(?:directory|getFilePath)\s*\(/',
    ];

    public function testTheBaselineCarriesTheMeasuredDebt(): void
    {
        $baseline = $this->baseline();

        $this->assertNotEmpty(
            $baseline,
            'the baseline is empty — the scan must see the measured coupling sites, or this gate passes vacuously'
        );
        $this->assertGreaterThanOrEqual(
            20,
            $this->total($baseline),
            'the baseline counts matching lines; measured against main it carries far more than 20 — a scan that finds fewer is scanning the wrong thing'
        );
    }

    public function testNoStorageCouplingBeyondTheBaseline(): void
    {
        $baseline = $this->baseline();
        $measured = $this->measure();

        $new = [];
        foreach ($measured as $key => $count) {
            $listed = $baseline[$key] ?? 0;
            if ($count > $listed) {
                $new[] = $key . ' — measured ' . $count . ', listed ' . $listed
                    . ' (route the access through the content module, or carry the growth in '
                    . self::BASELINE . ' with a reason — a listing is a debt record, not an approval)';
            }
        }

        $this->assertSame([], $new, "new or grown storage-coupling sites:\n" . implode("\n", $new));
    }

    public function testTheBaselineCarriesNoStaleEntry(): void
    {
        $baseline = $this->baseline();
        $measured = $this->measure();

        $stale = [];
        foreach ($baseline as $key => $listed) {
            $seen = $measured[$key] ?? 0;
            if ($seen !== $listed) {
                $stale[] = $key . ' — measured ' . $seen . ', listed ' . $listed
                    . '; correct the number in ' . self::BASELINE . ' (the baseline only shrinks)';
            }
        }

        $this->assertSame([], $stale, "stale baseline entries:\n" . implode("\n", $stale));
    }

    /**
     * Measured coupling per "<path> <marker>" key, matching lines counted.
     *
     * @return array<string,int>
     */
    private function measure(): array
    {
        $counts = [];

        foreach ($this->phpFiles() as $relative => $path) {
            foreach ($this->markersFor($relative) as $marker) {
                $n = $this->countMarker($path, self::MARKERS[$marker]);
                if ($n > 0) {
                    $counts[$relative . ' ' . $marker] = $n;
                }
            }
        }

        return $counts;
    }

    /**
     * Markers counted for a file: glob only inside the store's home.
     *
     * @return list<string>
     */
    private function markersFor(string $relative): array
    {
        if (str_starts_with($relative, self::STORE_HOME)) {
            return array_keys(self::MARKERS);
        }

        return ['scandir', 'content-const', 'path-accessor'];
    }

    private function countMarker(string $path, string $pattern): int
    {
        $n = 0;
        foreach (explode("\n", (string) file_get_contents($path)) as $line) {
            $trimmed = ltrim($line);
            if (str_starts_with($trimmed, '*') || str_starts_with($trimmed, '//')) {
                continue;
            }
            if (preg_match($pattern, $line) === 1) {
                $n++;
            }
        }

        return $n;
    }

    /**
     * First-party PHP files under the roots, relative path => absolute path.
     *
     * @return array<string,string>
     */
    private function phpFiles(): array
    {
        $files = [];

        foreach (self::ROOTS as $root) {
            $dir = BASE_PATH . '/' . $root;
            if (!is_dir($dir)) {
                continue;
            }
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)
            );
            foreach ($iterator as $file) {
                /** @var \SplFileInfo $file */
                if (!$file->isFile() || $file->getExtension() !== 'php') {
                    continue;
                }
                $relative = ltrim(str_replace(BASE_PATH, '', $file->getPathname()), '/');
                if (isset(self::EXEMPT[$relative])) {
                    continue;
                }
                $files[$relative] = $file->getPathname();
            }
        }

        ksort($files);

        return $files;
    }

    /**
     * Baseline lines: "<path> <marker> <count>"; '#' lines are the record.
     *
     * @return array<string,int>
     */
    private function baseline(): array
    {
        $path = BASE_PATH . '/' . self::BASELINE;
        $entries = [];

        foreach (explode("\n", (string) file_get_contents($path)) as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            $parts = preg_split('/\s+/', $line) ?: [];
            $this->assertCount(3, $parts, 'baseline line must be "<path> <marker> <count>": ' . $line);
            $entries[$parts[0] . ' ' . $parts[1]] = (int) $parts[2];
        }

        return $entries;
    }

    /** @param array<string,int> $entries */
    private function total(array $entries): int
    {
        return array_sum($entries);
    }
}
