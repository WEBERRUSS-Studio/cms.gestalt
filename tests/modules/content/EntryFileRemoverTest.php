<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use gestalt\EntryFileRemover;
use PHPUnit\Framework\TestCase;

/**
 * QUALITY-08 split 8 — the RED-FIRST seam test for EntryFileRemover.
 *
 * Written against the class before it existed (the EntryFilenameTest pattern).
 * The class is the disk mechanics of the entry deletion lifecycle — which
 * files match an entry's grammar and their removal. The recoverability policy
 * (trash routing, revision-before-delete, the exists write, cache
 * invalidation) stays in Entry; the behaviour around it is pinned by
 * EntryLocaleBehaviourTest (testDeleteTranslationFileRemovesOnlyThatLocale,
 * testDeleteRemovesEveryLocaleVariant), which ran green before the move.
 */
final class EntryFileRemoverTest extends TestCase
{
    private string $testDir;

    protected function setUp(): void
    {
        $this->testDir = sys_get_temp_dir() . '/gestalt-entry-remover-' . uniqid();
        mkdir($this->testDir, 0777, true);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->testDir . '/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->testDir);
    }

    public function testDeleteAllVariantsRemovesTheWholeFamily(): void
    {
        file_put_contents($this->testDir . '/2024-07-05.news-item.md', "---\ntitle: Base\n---\n");
        file_put_contents($this->testDir . '/2024-07-05.news-item.de.md', "---\ntitle: Basis\n---\n");
        file_put_contents($this->testDir . '/2024-07-05.news-item.en.md', "---\ntitle: Suffix\n---\n");

        $this->assertTrue(
            EntryFileRemover::deleteAllVariants($this->testDir, '2024-07-05.news-item.md')
        );
        $this->assertFileDoesNotExist($this->testDir . '/2024-07-05.news-item.md');
        $this->assertFileDoesNotExist($this->testDir . '/2024-07-05.news-item.de.md');
        $this->assertFileDoesNotExist($this->testDir . '/2024-07-05.news-item.en.md');
    }

    public function testDeleteAllVariantsHandlesUndatedEntries(): void
    {
        file_put_contents($this->testDir . '/news-item.md', "---\ntitle: Base\n---\n");
        file_put_contents($this->testDir . '/news-item.de.md', "---\ntitle: Basis\n---\n");

        $this->assertTrue(EntryFileRemover::deleteAllVariants($this->testDir, 'news-item.md'));
        $this->assertFileDoesNotExist($this->testDir . '/news-item.md');
        $this->assertFileDoesNotExist($this->testDir . '/news-item.de.md');
    }

    public function testDeleteAllVariantsLeavesOtherEntriesAlone(): void
    {
        file_put_contents($this->testDir . '/news-item.md', "---\ntitle: Base\n---\n");
        file_put_contents($this->testDir . '/news-item.de.md', "---\ntitle: Basis\n---\n");
        file_put_contents($this->testDir . '/other-entry.md', "---\ntitle: Other\n---\n");
        file_put_contents($this->testDir . '/news-item2.md', "---\ntitle: Lookalike\n---\n");

        EntryFileRemover::deleteAllVariants($this->testDir, 'news-item.md');

        $this->assertFileExists($this->testDir . '/other-entry.md');
        $this->assertFileExists(
            $this->testDir . '/news-item2.md',
            'the pattern is anchored: a longer slug is a different entry'
        );
    }

    public function testDeleteAllVariantsIsTrueWithoutADirectory(): void
    {
        // Pinned as-is: the moved body answers true when the directory is gone
        // (nothing left to delete) — the delegation keeps that contract.
        $this->assertTrue(
            EntryFileRemover::deleteAllVariants($this->testDir . '/does-not-exist', 'news-item.md')
        );
    }

    public function testDeleteAllVariantsIsFalseWithoutMatchingFiles(): void
    {
        file_put_contents($this->testDir . '/other-entry.md', "---\ntitle: Other\n---\n");

        $this->assertFalse(
            EntryFileRemover::deleteAllVariants($this->testDir, 'news-item.md'),
            'a directory with no matching variant reports false'
        );
        $this->assertFileExists($this->testDir . '/other-entry.md');
    }

    public function testDeleteTranslationFileRemovesOnlyThatVariant(): void
    {
        file_put_contents($this->testDir . '/news-item.md', "---\ntitle: Base\n---\n");
        file_put_contents($this->testDir . '/news-item.de.md', "---\ntitle: Basis\n---\n");
        file_put_contents($this->testDir . '/news-item.fr.md', "---\ntitle: French\n---\n");

        $this->assertTrue(
            EntryFileRemover::deleteTranslationFile($this->testDir, 'news-item.md', 'de')
        );
        $this->assertFileDoesNotExist($this->testDir . '/news-item.de.md');
        $this->assertFileExists($this->testDir . '/news-item.md', 'the base file is untouched');
        $this->assertFileExists($this->testDir . '/news-item.fr.md', 'other translations are untouched');
    }

    public function testDeleteTranslationFileIsFalseWithoutTheFile(): void
    {
        file_put_contents($this->testDir . '/news-item.md', "---\ntitle: Base\n---\n");

        $this->assertFalse(
            EntryFileRemover::deleteTranslationFile($this->testDir, 'news-item.md', 'de'),
            'a locale with no file reports false'
        );
    }
}
