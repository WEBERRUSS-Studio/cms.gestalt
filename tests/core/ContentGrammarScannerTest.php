<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use gestalt\tests\TestCase;

/**
 * FORMAT-01 / Decision 0050 — one grammar, one home (acceptance criterion 5).
 *
 * The read grammar — the frontmatter fence and the `=== field` block format —
 * lives in exactly one file: core/utils/content-reader.php. Before the collapse
 * it was measured in seven places carrying the field-grammar regex plus two
 * carrying a fence regex (parseBlockFields, Entry::parseContentFile with its
 * last-resort branch, Content::parseContentFile with its half-landed fence and
 * its body re-scan, Content::loadDefaultLocaleFields, api/trash/show.php's
 * preview, FileUsage::titleOf) — every copy a place the format could drift.
 *
 * The scanner is the tripwire: any other first-party PHP file whose source
 * carries a grammar signature fails the build. Two signatures, measured to be
 * exact against the pre-collapse tree (zero false positives, zero misses):
 *
 * - the field-grammar regex escape (backslash-s after three equals signs) —
 *   every `===` grammar regex in the tree carried it;
 * - a `---` fence regex — a fence spans lines, so its pattern carries a
 *   newline escape right after the dashes. A bare dashes regex without one
 *   (Str's horizontal-rule rule) is markdown rendering, not the content
 *   grammar, and stays legal.
 *
 * Mutation-verified (FORMAT-01 row): dropping a field-grammar regex into a
 * scratch file under core/ turns this test red; removing it turns it green.
 */
final class ContentGrammarScannerTest extends TestCase
{
    /** The one file that owns the grammar — its signatures are the grammar. */
    private const READER = 'core/utils/content-reader.php';

    /** Grammar signatures as source text; see the class docblock. */
    private const NEEDLES = ['===\\s', '---\\'];

    public function testNoSecondCopyOfTheContentGrammar(): void
    {
        $violations = [];

        foreach ($this->firstPartyFiles() as $path) {
            if ($path === self::READER) {
                continue;
            }
            $source = (string) file_get_contents(BASE_PATH . '/' . $path);
            foreach (self::NEEDLES as $needle) {
                if (str_contains($source, $needle)) {
                    $violations[] = $path . ' carries "' . $needle . '" — the grammar lives in '
                        . self::READER . ' (Decision 0050, FORMAT-01)';
                }
            }
        }

        $this->assertSame(
            [],
            $violations,
            "a second copy of the content grammar:\n" . implode("\n", $violations)
        );
    }

    public function testTheScanCoversTheSurfacesThatReadContent(): void
    {
        // The scanner is only as good as its roots — the house pattern pins
        // them the way HtmlEscapingSinkTest pins its scan.
        $roots = [];
        foreach ($this->firstPartyFiles() as $path) {
            $roots[explode('/', $path)[0]] = true;
        }
        foreach (['core', 'modules', 'api'] as $root) {
            $this->assertArrayHasKey($root, $roots, "the scan must cover {$root}/ — that is where content is read");
        }
    }

    /**
     * Every first-party PHP file, as repo-root-relative paths — the same
     * surface HtmlEscapingSinkTest scans (app roots + root-level entries).
     *
     * @return list<string>
     */
    private function firstPartyFiles(): array
    {
        $files = [];
        foreach (['core', 'modules', 'extensions', 'api', 'panel', 'site'] as $dir) {
            if (!is_dir(BASE_PATH . '/' . $dir)) {
                continue;
            }
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator(BASE_PATH . '/' . $dir, \FilesystemIterator::SKIP_DOTS)
            );
            foreach ($iterator as $file) {
                if ($file->isFile() && $file->getExtension() === 'php') {
                    $files[] = ltrim(str_replace(BASE_PATH, '', $file->getPathname()), '/');
                }
            }
        }
        foreach (glob(BASE_PATH . '/*.php') ?: [] as $root) {
            $files[] = basename($root);
        }

        return $files;
    }
}
