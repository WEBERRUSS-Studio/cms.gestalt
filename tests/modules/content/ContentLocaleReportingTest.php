<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use gestalt\Content;
use PHPUnit\Framework\TestCase;

/**
 * QUALITY-26 follow-up — the content side reports locales by FILENAME
 * alone.
 *
 * The secondary source_id scan that used to run beside the primary scan
 * extracted locales with the same index.* filename patterns, so its result
 * was always a SUBSET — it could never add a locale the primary missed
 * (measured, recorded on the QUALITY-26 row, and why the bug hid there for
 * as long as it did: a broken scan can never fail visibly). The scan is
 * removed; these pins record the behaviour it always actually had, and that
 * the removal changed nothing observable.
 *
 * The ENTRY side keeps its secondary scan — entry filenames vary
 * ({date}.{slug}.{locale}.md), and there the orphans are real; that side is
 * pinned by EntryFilenameTest and
 * EntryLocaleBehaviourTest::testSaveAsKeepsTheTranslationsReported.
 */
final class ContentLocaleReportingTest extends TestCase
{
    private string $baseDir;

    protected function setUp(): void
    {
        $this->baseDir = sys_get_temp_dir() . '/gestalt-content-report-' . uniqid();
        mkdir($this->baseDir, 0777, true);
    }

    protected function tearDown(): void
    {
        $this->removeDir($this->baseDir);
    }

    private function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (array_diff(scandir($dir), ['.', '..']) as $file) {
            $path = $dir . '/' . $file;
            is_dir($path) ? $this->removeDir($path) : @unlink($path);
        }
        @rmdir($dir);
    }

    /**
     * A page directory: index.md + index.de.md, the translation carrying a
     * source_id field reference or not.
     */
    private function writePage(string $dir, bool $withReference): string
    {
        mkdir($dir, 0777, true);
        file_put_contents($dir . '/index.md', "---\n___id: src-123\ntitle: Default\n---\n");
        $de = "---\n___id: src-123\n";
        if ($withReference) {
            $de .= "source_id: src-123\n";
        }
        $de .= "title: Basis\n---\n";
        file_put_contents($dir . '/index.de.md', $de);
        return $dir;
    }

    public function testTheLocaleSetComesFromTheFileNamesAlone(): void
    {
        // Two page directories with the SAME file names — one whose
        // translation carries a source_id reference, one without. The sets
        // are identical: a content reference plays no part on this side.
        // Green before the scan was removed (it could only ever return a
        // subset) and green after — that is the preservation proof of the
        // removal, and the mutation (break the primary pattern) turns this
        // pin red, so it is not vacuous.
        $withRef = $this->writePage($this->baseDir . '/with-ref', true);
        $withoutRef = $this->writePage($this->baseDir . '/without-ref', false);

        $localesWith = (new Content($withRef))->getAvailableLocales();
        $localesWithout = (new Content($withoutRef))->getAvailableLocales();

        $this->assertEqualsCanonicalizing(['en', 'de'], $localesWith);
        $this->assertEqualsCanonicalizing($localesWith, $localesWithout);
    }

    public function testHasTranslationAgreesWithTheReport(): void
    {
        // hasTranslation() is the public consumer of getAvailableLocales() —
        // pin the agreement, not just the list.
        $dir = $this->writePage($this->baseDir . '/page', true);
        $content = new Content($dir);

        $this->assertTrue($content->hasTranslation('de'));
        $this->assertTrue($content->hasTranslation('en'));
        $this->assertFalse($content->hasTranslation('fr'), 'a locale with no file is not reported');
    }
}
