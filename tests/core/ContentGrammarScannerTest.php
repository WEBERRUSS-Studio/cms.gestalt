<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use gestalt\tests\TestCase;

/**
 * FORMAT-01 / Decision 0050 — one grammar, one home (acceptance criterion 5).
 *
 * The frontmatter read grammar lives in exactly one runtime file:
 * core/utils/content-reader.php. Before the collapse it was measured in seven
 * places carrying the field-grammar regex plus two carrying a fence regex
 * carrying a fence regex (parseBlockFields, Entry::parseContentFile with its
 * last-resort branch, Content::parseContentFile with its half-landed fence and
 * its body re-scan, Content::loadDefaultLocaleFields, api/trash/show.php's
 * preview, FileUsage::titleOf) — every copy a place the format could drift.
 *
 * FORMAT-02 gave the grammar a write half: core/utils/frontmatter-writer.php
 * emits the fence shape. The writer legitimately carries the fence signature
 * (it writes what the reader reads); it must never carry the `===` signature
 * — the === writer is deleted with FORMAT-02, not kept in parallel (Zero-Debt).
 *
 * FORMAT-03 gave the `===` grammar a frozen home:
 * core/utils/legacy-format-reader.php — the migration converter's reader.
 * FORMAT-04 made that home the only one: the runtime reader lost its fallback
 * branch, so the `===` regex exists in exactly one first-party file — the
 * scanner's tightening is the hard cut's tripwire (FORMAT-04 AC 1). The home
 * rule is per-signature: the reader owns the fence, the frozen reader owns
 * ===, the writer owns the fence, everything else owns nothing.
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
    /** The file that owns the read grammar — the fence signature is its own. */
    private const READER = 'core/utils/content-reader.php';

    /** The frozen `===` reader (FORMAT-03) — the grammar's permanent === home. */
    private const LEGACY = 'core/utils/legacy-format-reader.php';

    /** The file that owns the write grammar (FORMAT-02) — the fence signature only. */
    private const WRITER = 'core/utils/frontmatter-writer.php';

    /** Grammar signatures as source text; see the class docblock. */
    private const NEEDLES = ['===\\s', '---\\'];

    public function testNoSecondCopyOfTheContentGrammar(): void
    {
        $violations = [];

        foreach ($this->firstPartyFiles() as $path) {
            $source = (string) file_get_contents(BASE_PATH . '/' . $path);
            foreach (self::NEEDLES as $needle) {
                if ($this->signatureIsHome($path, $needle)) {
                    continue;
                }
                if (str_contains($source, $needle)) {
                    $violations[] = $path . ' carries "' . $needle . '" — '
                        . ($needle === '===\\s'
                            ? 'the frozen grammar lives in ' . self::LEGACY
                                . ' alone (the migration read; FORMAT-04 hard cut)'
                            : 'the fence grammar lives in ' . self::READER . ' (read)'
                                . ' and ' . self::WRITER . ' (write, Decision 0050)');
                }
            }
        }

        $this->assertSame(
            [],
            $violations,
            "a second copy of the content grammar:\n" . implode("\n", $violations)
        );
    }

    /**
     * True when the signature is the file's own business, not a second copy:
     * the reader reads frontmatter so it owns the fence signature, the frozen
     * reader owns the === grammar it carries for the migration (the hard cut
     * made it the only home — FORMAT-04 AC 1), the writer emits the fence so
     * it owns that one — and the === signature belongs to no other file (the
     * === writer is deleted, FORMAT-02).
     */
    private function signatureIsHome(string $path, string $needle): bool
    {
        if ($path === self::READER) {
            return $needle === '---\\';
        }
        if ($path === self::LEGACY) {
            return $needle === '===\\s';
        }

        return $path === self::WRITER && $needle === '---\\';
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
