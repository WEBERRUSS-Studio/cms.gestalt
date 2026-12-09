<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use gestalt\Content;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * QUALITY-26 — the CONTENT side of the secondary source_id scan.
 *
 * Content::findLocalesBySourceId() carried the same bug as the entry side:
 * it searched for the literal "source_id: {id}", a shape no CMS writer ever
 * produces (cloneToLocale writes the BLOCK). The fix routes both scanners
 * through parseBlockFields() — the reader Entry::load itself uses — so the
 * grammar lives in one place.
 *
 * The second test is a measured CONTROL, and it records a finding: on the
 * content side the secondary scan can never add a locale the primary scan
 * missed — it extracts locales with the SAME index.* filename patterns the
 * primary uses, so its result is always a subset. That is why the content-side
 * bug was invisible for as long as it lived, and why this side is measured
 * at the unit level (reflection into the protected method) while the entry
 * side has the public end-to-end path (EntryLocaleBehaviourTest::
 * testSaveAsKeepsTheTranslationsReported). Recorded on the QUALITY-26 row;
 * removing the redundant scan entirely is a follow-up decision, not this fix.
 */
final class ContentSourceIdScanTest extends TestCase
{
    private string $testDir;

    protected function setUp(): void
    {
        $this->testDir = sys_get_temp_dir() . '/gestalt-content-scan-' . uniqid();
        mkdir($this->testDir, 0777, true);

        // The block shape is what the CMS writes (ContentI18nTest's fixtures
        // carry it too): index.de.md references the base entry's stable id.
        file_put_contents(
            $this->testDir . '/index.md',
            "=== ___id\nsrc-123\n=== title\nDefault\n"
        );
        file_put_contents(
            $this->testDir . '/index.de.md',
            "=== ___id\nsrc-123\n=== source_id\nsrc-123\n=== title\nBasis\n"
        );
    }

    protected function tearDown(): void
    {
        foreach (glob($this->testDir . '/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->testDir);
    }

    public function testTheSecondaryScanAnswersToTheBlockShape(): void
    {
        // Red before the fix: the literal "source_id: src-123" is not in the
        // file (the block writes "source_id\nsrc-123"), so the scan returned
        // [] — the protection its comment promised, never delivered.
        $content = new Content($this->testDir);
        $method = new ReflectionMethod(Content::class, 'findLocalesBySourceId');
        $locales = $method->invoke($content, 'src-123');

        $this->assertSame(['de'], $locales, 'the block shape is the reference the scan must answer to');
    }

    public function testThePublicPathIsUnchangedByTheFix(): void
    {
        // The control: the content-side secondary scan is a SUBSET of the
        // primary (same index.* patterns), so the public locale list is the
        // same before and after the fix. Pinned so the fix cannot be accused
        // of changing what pages report — and so the redundancy finding stays
        // measured instead of remembered.
        $content = new Content($this->testDir);
        $locales = $content->getAvailableLocales();

        $this->assertEqualsCanonicalizing(['en', 'de'], $locales);
    }
}
