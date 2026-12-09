<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use gestalt\Entry;
use gestalt\EntryFilename;
use PHPUnit\Framework\TestCase;

/**
 * QUALITY-08 split 4 — the entry filename grammar, characterised BEFORE it moves.
 *
 * The grammar was written six times inside entry.php: parseFilename(), the two
 * locale suffix regexes in getAvailableLocales(), the "{date}.{slug}.{locale}.md"
 * construction in cloneToLocale() and deleteTranslationFile(), the variant
 * pattern in deleteAllVariants() and the default-locale filenames in
 * defaultLocaleFilePath(). This file pins the behaviour of every copy through
 * the one class they move to, so the move is provably a move.
 *
 * The net for the ENTRY side is EntryLocaleBehaviourTest: it drives the public
 * API (getAvailableLocales, cloneToLocale, deleteTranslationFile) and must stay
 * green across the move. These tests are red-first: EntryFilename does not
 * exist until the implementation lands.
 */
final class EntryFilenameTest extends TestCase
{
    private string $testDir;

    protected function setUp(): void
    {
        $this->testDir = sys_get_temp_dir() . '/gestalt-entry-filename-' . uniqid();
        mkdir($this->testDir, 0777, true);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->testDir . '/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->testDir);
    }

    // ========================
    // parse() — moved verbatim from Entry::parseFilename()
    // ========================

    public function testParseSplitsDatedFilenames(): void
    {
        $this->assertSame(
            ['date' => '2024-07-05', 'slug' => 'my-entry', 'locale' => null],
            EntryFilename::parse('2024-07-05.my-entry.md')
        );
        // hyphen separator
        $this->assertSame(
            ['date' => '2024-07-05', 'slug' => 'my-entry', 'locale' => null],
            EntryFilename::parse('2024-07-05-my-entry.md')
        );
    }

    public function testParseRecognisesAConfiguredLocaleSuffix(): void
    {
        // The test site configures en + de (site/config.php).
        $this->assertSame(
            ['date' => '2024-07-05', 'slug' => 'my-entry', 'locale' => 'de'],
            EntryFilename::parse('2024-07-05.my-entry.de.md')
        );
        $this->assertSame(
            ['date' => '', 'slug' => 'my-entry', 'locale' => 'en'],
            EntryFilename::parse('my-entry.en.md')
        );
    }

    public function testAParseUnconfiguredLocaleSuffixStaysPartOfTheSlug(): void
    {
        // Pinned AS-IS (pure-move rule): "fr" is not a configured locale, so the
        // suffix is not a locale and stays in the slug. This is existing Entry
        // behaviour, recorded here so the move cannot quietly "fix" it.
        $this->assertSame(
            ['date' => '', 'slug' => 'my-entry.fr', 'locale' => null],
            EntryFilename::parse('my-entry.fr.md')
        );
    }

    public function testAParseHyphenatedRegionIsCapturedButDiscarded(): void
    {
        // Pinned AS-IS: the original regex captured the two-letter pair ONLY
        // ("([a-z]{2})(?:-[a-z]{2})?"), so "de-br" is checked as "de" — which
        // is configured — and the region is silently dropped. A single composed
        // LOCALE constant would have captured "de-br" and changed this. The two
        // constants in EntryFilename exist to keep this byte-identical.
        $this->assertSame(
            ['date' => '', 'slug' => 'my-entry', 'locale' => 'de'],
            EntryFilename::parse('my-entry.de-br.md')
        );
    }

    // ========================
    // Builders — the constructions cloneToLocale()/deleteTranslationFile()/
    // defaultLocaleFilePath() wrote inline
    // ========================

    public function testTheFilenameBuilders(): void
    {
        $this->assertSame('2024-07-05.my-entry.de.md', EntryFilename::withLocale('2024-07-05', 'my-entry', 'de'));
        $this->assertSame('my-entry.de.md', EntryFilename::withLocale('', 'my-entry', 'de'));
        $this->assertSame('2024-07-05.my-entry.md', EntryFilename::withoutLocale('2024-07-05', 'my-entry'));
        $this->assertSame('my-entry.md', EntryFilename::withoutLocale('', 'my-entry'));
    }

    // ========================
    // variantPattern() — moved from deleteAllVariants()
    // ========================

    public function testTheVariantPatternIsByteIdenticalToTheInlineOne(): void
    {
        // The exact strings deleteAllVariants() built, character for character —
        // including preg_quote's escaping of the hyphens, which the inline code
        // produced the same way (same preg_quote($x, '/') calls).
        $this->assertSame(
            '/^2024\-03\-15[.\-]my\-entry(?:\.([a-z]{2}(?:-[a-z]{2})?)?)?\.md$/',
            EntryFilename::variantPattern('2024-03-15', 'my-entry')
        );
        $this->assertSame(
            '/^my\-entry(?:\.([a-z]{2}(?:-[a-z]{2})?)?)?\.md$/',
            EntryFilename::variantPattern('', 'my-entry')
        );
    }

    public function testTheVariantPatternMatchesEverySpellingOfOneEntry(): void
    {
        $pattern = EntryFilename::variantPattern('2024-03-15', 'my-entry');
        $this->assertSame(1, preg_match($pattern, '2024-03-15.my-entry.md'));
        $this->assertSame(1, preg_match($pattern, '2024-03-15.my-entry.de.md'));
        $this->assertSame(1, preg_match($pattern, '2024-03-15.my-entry.pt-br.md'));
        $this->assertSame(1, preg_match($pattern, '2024-03-15-my-entry.en.md'));
        $this->assertSame(0, preg_match($pattern, '2024-03-15.other-entry.md'));
        $this->assertSame(0, preg_match($pattern, '2024-03-16.my-entry.md'));
    }

    // ========================
    // availableLocales() — moved from Entry::getAvailableLocales()
    // ========================

    public function testAvailableLocalesScansTheDirectory(): void
    {
        touch($this->testDir . '/2024-07-05.slug.md');
        touch($this->testDir . '/2024-07-05.slug.de.md');
        touch($this->testDir . '/2024-07-05.slug.fr.md'); // primary scan does NOT check the config — pinned as-is
        touch($this->testDir . '/notes.txt');

        $locales = EntryFilename::availableLocales($this->testDir, '2024-07-05.slug.md', null);
        $this->assertEqualsCanonicalizing(['de', 'fr', 'en'], $locales, 'the base file contributes the configured default locale');
    }

    public function testAvailableLocalesFindsOrphanedTranslationsByStableId(): void
    {
        // Pinned AS-IS, and this is a finding, not a typo (row QUALITY-26): the
        // secondary scan searches for the literal string "source_id: {id}" —
        // but the CMS never writes that shape. cloneToLocale() stores the field
        // as a BLOCK ("=== source_id\n{id}"), and the i18n hash line stores it
        // as JSON ("source_id":"{id}"). Measured across the tree: no writer
        // produces "source_id: " anywhere (grep), and the shipped
        // content/01.home/index.de.md contains neither shape. So the scan only
        // reacts to content that happens to carry the literal string — the test
        // pins exactly that, so the move cannot be accused of changing it.
        file_put_contents(
            $this->testDir . '/renamed-away.de.md',
            "=== title\nOld name\n\n<!-- history: source_id: abc-123 -->\n"
        );
        file_put_contents($this->testDir . '/block-style.de.md', "=== source_id\nabc-123\n=== title\nBlock style\n\n");
        file_put_contents($this->testDir . '/unrelated.md', "=== title\nNo id here\n\n");

        // The secondary scan only runs when the entry has a stable id.
        $withId = EntryFilename::availableLocales($this->testDir, 'new-slug.md', 'abc-123');
        $this->assertContains('de', $withId, 'the literal-string shape is what the scan answers to');

        $withoutId = EntryFilename::availableLocales($this->testDir, 'new-slug.md', null);
        $this->assertNotContains('de', $withoutId);
    }

    public function testAvailableLocalesOnAMissingDirectoryIsEmpty(): void
    {
        $this->assertSame([], EntryFilename::availableLocales($this->testDir . '/nope', 'x.md', null));
    }

    // ========================
    // The tripwire: the grammar lives in one file
    // ========================

    public function testEntryNoLongerWritesTheGrammarItself(): void
    {
        // Anti-dodge companion: a class that delegates AND keeps an inline copy
        // would pass every test above. The locale-suffix literals and the
        // "{date}.{slug}.{locale}.md" construction must be gone from entry.php —
        // that is how six copies came to exist in the first place.
        $entry = (string) file_get_contents(BASE_PATH . '/modules/content/src/entries/entry.php');

        $this->assertStringNotContainsString(
            '[a-z]{2}',
            $entry,
            'entry.php still spells the locale suffix inline — the grammar is back to six copies'
        );
        $this->assertStringNotContainsString(
            '{$date}.{$slug}.{$locale}.md',
            $entry,
            'entry.php still builds the locale filename inline'
        );
        $this->assertStringContainsString(
            'EntryFilename::',
            $entry,
            'entry.php does not use the grammar class at all'
        );
    }
}
