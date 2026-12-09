<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use gestalt\Entry;
use PHPUnit\Framework\TestCase;

/**
 * QUALITY-08 split 4 — the CHARACTERIZATION net for the entry locale behaviour.
 *
 * These tests drive the PUBLIC Entry API only (getAvailableLocales,
 * cloneToLocale, deleteTranslationFile, delete) and pin what it does today.
 * They were written BEFORE the grammar moved to EntryFilename and must stay
 * green UNCHANGED across the move: that is the proof the move is a move.
 * Measured gap that made this file necessary: getAvailableLocales(),
 * cloneToLocale() and deleteTranslationFile() had no direct test at all —
 * grep found them only in entry.php and the API endpoints that call them.
 *
 * The grammar itself is pinned by EntryFilenameTest (red-first, written against
 * the class that does not exist yet); this file pins the behaviour around it.
 */
final class EntryLocaleBehaviourTest extends TestCase
{
    private string $testDir;

    protected function setUp(): void
    {
        $this->testDir = sys_get_temp_dir() . '/gestalt-entry-locale-' . uniqid();
        mkdir($this->testDir, 0777, true);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->testDir . '/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->testDir);
    }

    public function testGetAvailableLocalesSeesTheFileFamily(): void
    {
        // Dated on purpose: the primary scan only contributes the configured
        // default locale for a DATED base file (pinned as-is — an undated base
        // file adds nothing, the locale variants are all it sees).
        file_put_contents($this->testDir . '/2024-07-05.news-item.md', "=== title\nBase\n\n");
        file_put_contents($this->testDir . '/2024-07-05.news-item.de.md', "=== title\nBasis\n\n");

        $entry = new Entry($this->testDir, '2024-07-05.news-item.md');
        $locales = $entry->getAvailableLocales();

        $this->assertContains('de', $locales);
        $this->assertContains('en', $locales, 'the dated base file contributes the configured default locale');
    }

    public function testCloneToLocaleWritesTheLocaleFileAndPropagatesTheStableId(): void
    {
        file_put_contents($this->testDir . '/news-item.md', "=== title\nBase\n=== date\n2024-07-05\n\n");
        $entry = new Entry($this->testDir, 'news-item.md');
        $entry->save(); // ensures ___id exists

        $clone = $entry->cloneToLocale('de');

        $this->assertFileExists($this->testDir . '/news-item.de.md');
        $this->assertSame('de', $clone->locale());
        $this->assertSame('Base', $clone->get('title'), 'fields travel to the translation');
        $this->assertSame(
            $entry->get('___id'),
            $clone->get('source_id'),
            'the stable id is propagated as source_id for i18n stability'
        );

        // A second clone for the same locale is refused — pinned as-is.
        $this->expectException(\RuntimeException::class);
        $entry->cloneToLocale('de');
    }

    public function testDeleteTranslationFileRemovesOnlyThatLocale(): void
    {
        file_put_contents($this->testDir . '/news-item.md', "=== title\nBase\n\n");
        file_put_contents($this->testDir . '/news-item.de.md', "=== title\nBasis\n\n");
        $entry = new Entry($this->testDir, 'news-item.md');

        $this->assertTrue($entry->deleteTranslationFile('de'));
        $this->assertFileDoesNotExist($this->testDir . '/news-item.de.md');
        $this->assertFileExists($this->testDir . '/news-item.md', 'the default file is untouched');

        $this->assertFalse($entry->deleteTranslationFile('fr'), 'a locale with no file reports false');
    }

    public function testDeleteRemovesEveryLocaleVariant(): void
    {
        file_put_contents($this->testDir . '/news-item.md', "=== title\nBase\n\n");
        file_put_contents($this->testDir . '/news-item.de.md', "=== title\nBasis\n\n");
        $entry = new Entry($this->testDir, 'news-item.md');

        $this->assertTrue($entry->delete());

        $this->assertFileDoesNotExist($this->testDir . '/news-item.md');
        $this->assertFileDoesNotExist($this->testDir . '/news-item.de.md');
    }
}
