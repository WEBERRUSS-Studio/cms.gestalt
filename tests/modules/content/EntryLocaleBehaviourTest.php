<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use gestalt\Application;
use gestalt\Entry;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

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

    /** @var array<string,mixed> the app config as it was before the pin */
    private array $savedConfig = [];

    protected function setUp(): void
    {
        $this->testDir = sys_get_temp_dir() . '/gestalt-entry-locale-' . uniqid();
        mkdir($this->testDir, 0777, true);

        // The same pin as EntryFilenameTest (measured the same day: the
        // ambient config does not exist on CI — site/config.php is
        // gitignored). testGetAvailableLocalesSeesTheFileFamily asserts the
        // base file contributes the DEFAULT locale, so that default must be
        // the test's own, not the environment's. The seam is ClientIpTest's,
        // inlined for the same reason as in the sibling file: a shared
        // tests/Support class cannot autoload from a worktree vendor.
        $this->savedConfig = $this->readAppConfig();
        $this->writeAppConfig(array_merge($this->savedConfig, [
            'locale' => ['available_locales' => ['en', 'de'], 'default_locale' => 'en'],
        ]));
    }

    protected function tearDown(): void
    {
        $this->writeAppConfig($this->savedConfig);
        foreach (glob($this->testDir . '/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->testDir);
    }

    /** Application caches the config in a property — read it, ClientIpTest-style. */
    private function readAppConfig(): array
    {
        $property = new ReflectionProperty(Application::class, 'config');
        return (array) $property->getValue(Application::instance());
    }

    /** @param array<string,mixed> $config */
    private function writeAppConfig(array $config): void
    {
        $property = new ReflectionProperty(Application::class, 'config');
        $property->setValue(Application::instance(), $config);
    }

    public function testGetAvailableLocalesSeesTheFileFamily(): void
    {
        // Dated on purpose: the base file contributes the configured default
        // locale. EXIT-10 extended the contribution to undated base files —
        // the file's presence is what counts, not the date (the primary scan
        // used to require a date, so an undated entry answered [] and the
        // manifest's route inventory dropped it while the router served it).
        file_put_contents($this->testDir . '/2024-07-05.news-item.md', "---\ntitle: Base\n---\n");
        file_put_contents($this->testDir . '/2024-07-05.news-item.de.md', "---\ntitle: Basis\n---\n");

        $entry = new Entry($this->testDir, '2024-07-05.news-item.md');
        $locales = $entry->getAvailableLocales();

        $this->assertContains('de', $locales);
        $this->assertContains('en', $locales, 'the dated base file contributes the configured default locale');
    }

    public function testCloneToLocaleWritesTheLocaleFileAndPropagatesTheStableId(): void
    {
        file_put_contents($this->testDir . '/news-item.md', "---\ntitle: Base\ndate: 2024-07-05\n---\n");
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
        file_put_contents($this->testDir . '/news-item.md', "---\ntitle: Base\n---\n");
        file_put_contents($this->testDir . '/news-item.de.md', "---\ntitle: Basis\n---\n");
        $entry = new Entry($this->testDir, 'news-item.md');

        $this->assertTrue($entry->deleteTranslationFile('de'));
        $this->assertFileDoesNotExist($this->testDir . '/news-item.de.md');
        $this->assertFileExists($this->testDir . '/news-item.md', 'the default file is untouched');

        $this->assertFalse($entry->deleteTranslationFile('fr'), 'a locale with no file reports false');
    }

    public function testSaveAsKeepsTheTranslationsReported(): void
    {
        // QUALITY-26, the path the scan comment always claimed and never had:
        // rename an entry that has translations. cloneToLocale() wrote the
        // translation's source_id as a BLOCK; after saveAs() renames the base
        // file, the translation is orphaned — the primary scan cannot see it
        // (different slug) and only the secondary scan can find it. Red
        // before the fix: the scan searched for the literal "source_id: {id}"
        // shape, which no CMS writer produces, so the set was empty.
        file_put_contents($this->testDir . '/news-item.md', "---\ntitle: Base\n---\n");
        $entry = new Entry($this->testDir, 'news-item.md');
        $entry->save(); // ensures ___id exists
        $entry->cloneToLocale('de'); // writes news-item.de.md with the source_id block

        $entry->saveAs('breaking-news.md');

        $this->assertFileExists($this->testDir . '/breaking-news.md', 'the renamed base file exists');
        $this->assertFileDoesNotExist($this->testDir . '/news-item.md', 'the old base file is gone');
        $this->assertFileExists($this->testDir . '/news-item.de.md', 'the translation is orphaned but on disk');

        $locales = $entry->getAvailableLocales();
        $this->assertEqualsCanonicalizing(
            ['en', 'de'],
            $locales,
            'the orphaned translation is reported — and the renamed base file now contributes its own locale (EXIT-10: the base file\'s presence is the contribution, dated or not)'
        );
    }

    public function testDeleteRemovesEveryLocaleVariant(): void
    {
        file_put_contents($this->testDir . '/news-item.md', "---\ntitle: Base\n---\n");
        file_put_contents($this->testDir . '/news-item.de.md', "---\ntitle: Basis\n---\n");
        $entry = new Entry($this->testDir, 'news-item.md');

        $this->assertTrue($entry->delete());

        $this->assertFileDoesNotExist($this->testDir . '/news-item.md');
        $this->assertFileDoesNotExist($this->testDir . '/news-item.de.md');
    }

    // ================================================================
    // QUALITY-08 split 8 — the fallback chain, characterised FIRST.
    //
    // Measured gap that made these necessary: Entry::get()'s fallback
    // (loadDefaultLocaleFields) had no direct Entry test — ContentI18nTest
    // drives Content (the standalone class with its own parallel copy), and
    // this file's split-4 tests cover the deletion/clone surface. The fallback
    // moves to EntryLocaleFallback in split 8; these pin the public behaviour
    // through Entry only and must stay green UNCHANGED across the move.
    // ================================================================

    public function testGetFallsBackToTheDefaultLocaleFileWhenTheFieldIsMissing(): void
    {
        file_put_contents(
            $this->testDir . '/2024-07-05.news-item.md',
            "---\ntitle: Base title\n---\nBase content\n"
        );
        file_put_contents($this->testDir . '/2024-07-05.news-item.de.md', "---\ntitle: Basis titel\n---\n");

        $entry = new Entry($this->testDir, '2024-07-05.news-item.de.md');

        $this->assertSame('Basis titel', $entry->get('title'), 'the locale file answers its own field');
        $this->assertSame('Base content', $entry->get('content'), 'the missing field falls back to the default-locale file');
    }

    public function testGetFallsBackWhenTheFieldIsEmptyInThisLocale(): void
    {
        file_put_contents($this->testDir . '/news-item.md', "---\ntitle: Base\n---\nBase content\n");
        file_put_contents($this->testDir . '/news-item.de.md', "---\ntitle: Basis\n---\n");

        $entry = new Entry($this->testDir, 'news-item.de.md');

        $this->assertSame(
            'Base content',
            $entry->get('content'),
            'an empty locale field is missing for the fallback chain'
        );
    }

    public function testGetReturnsTheProvidedDefaultWhenNoLocaleHasTheField(): void
    {
        file_put_contents($this->testDir . '/news-item.md', "---\ntitle: Base\n---\n");
        file_put_contents($this->testDir . '/news-item.de.md', "---\ntitle: Basis\n---\n");

        $entry = new Entry($this->testDir, 'news-item.de.md');

        $this->assertSame('fallback value', $entry->get('excerpt', 'fallback value'));
    }

    public function testTheFallbackPrefersTheSuffixlessBaseFile(): void
    {
        file_put_contents(
            $this->testDir . '/news-item.md',
            "---\ntitle: Base\n---\nFrom the base file\n"
        );
        file_put_contents(
            $this->testDir . '/news-item.en.md',
            "---\ntitle: Suffix\n---\nFrom the suffixed file\n"
        );
        file_put_contents($this->testDir . '/news-item.de.md', "---\ntitle: Basis\n---\n");

        $entry = new Entry($this->testDir, 'news-item.de.md');

        $this->assertSame(
            'From the base file',
            $entry->get('content'),
            'the suffix-less base file wins over the suffixed default-locale file'
        );
    }

    public function testNoFallbackWhenTheEntryIsInTheDefaultLocale(): void
    {
        file_put_contents($this->testDir . '/news-item.md', "---\ntitle: Base\n---\nBase content\n");
        file_put_contents($this->testDir . '/news-item.en.md', "---\ntitle: Suffix title\n---\n");

        $entry = new Entry($this->testDir, 'news-item.en.md');

        $this->assertSame(
            'provided',
            $entry->get('content', 'provided'),
            'the fallback chain is skipped when the entry already is the default locale'
        );
    }
}
