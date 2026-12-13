<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use gestalt\Application;
use gestalt\Entry;
use gestalt\EntryFilename;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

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

    /** @var array<string,mixed> the app config as it was before the pin */
    private array $savedConfig = [];

    protected function setUp(): void
    {
        $this->testDir = sys_get_temp_dir() . '/gestalt-entry-filename-' . uniqid();
        mkdir($this->testDir, 0777, true);

        // The grammar reads the CONFIGURED locales from the app config:
        // parse() recognises a locale suffix only against
        // locale.available_locales, and scanByStableId() inherits that through
        // parse(). site/config.php is gitignored, so CI has none and the
        // ambient config says ['en'] — measured: this file's three
        // config-dependent tests passed locally and failed on CI (run 5415).
        // The locale world is pinned HERE, per test, and restored after:
        // the file owns its config instead of inheriting one.
        //
        // The seam is ClientIpTest's, inlined on purpose: a shared
        // tests/Support class cannot autoload from a worktree whose vendor is
        // the main checkout's (PSR-4 $baseDir resolves through the symlink;
        // measured 2026-12-09), and composer cannot be re-dumped from here
        // without overwriting the shared autoloader.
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
        // setUp pins the configured locales to en + de — the test's own world,
        // not the environment's config, which does not exist on CI.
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

    public function testAnUndatedBaseFileContributesTheDefaultLocale(): void
    {
        // EXIT-10: the default-file branch used to require a date — an undated
        // entry with no locale variants answered [], and the manifest's route
        // inventory dropped it while the router served it. The entry's own
        // file is the contribution, not the date.
        touch($this->testDir . '/slug-only.md');

        $locales = EntryFilename::availableLocales($this->testDir, 'slug-only.md', null);
        $this->assertSame(['en'], $locales, 'the undated base file contributes the configured default locale');
    }

    public function testAnUndatedEntryWithVariantsSeesBaseAndVariants(): void
    {
        touch($this->testDir . '/slug-only.md');
        touch($this->testDir . '/slug-only.de.md');

        $locales = EntryFilename::availableLocales($this->testDir, 'slug-only.md', null);
        $this->assertEqualsCanonicalizing(['en', 'de'], $locales, 'the base contributes the default, the variants ride alongside');
    }

    public function testAnUndatedEntryWithoutItsBaseFileSeesOnlyVariants(): void
    {
        // The contribution is the file's presence — a missing base contributes
        // nothing, the variants ride on their own.
        touch($this->testDir . '/slug-only.de.md');

        $locales = EntryFilename::availableLocales($this->testDir, 'slug-only.md', null);
        $this->assertSame(['de'], $locales, 'the variant rides; the missing base contributes nothing');
    }

    public function testAvailableLocalesFindsOrphanedTranslationsByStableId(): void
    {
        // QUALITY-26 FLIPPED this test: the secondary scan used to search for
        // the literal "source_id: {id}" — a shape no CMS writer ever produces
        // (cloneToLocale writes the fence field, the hash line writes JSON). It
        // now parses through ContentReader::read() — the reader Entry::load
        // itself uses — and compares source_id: one grammar, no string luck.
        // The hand-written literal file below is the measured casualty of that
        // choice: a file only a human wrote that way is no longer a reference.
        // The decision is stated where the scan lives.
        //
        // Red-first against the pre-fix scan: it found the literal file and
        // missed the block file, so the set was ['en'] (the literal file's
        // locale), not ['de'].
        file_put_contents(
            $this->testDir . '/renamed-away.de.md',
            "---\ntitle: Old name\nsource_id: abc-123\n---\n"
        );
        file_put_contents(
            $this->testDir . '/legacy-literal.en.md',
            "---\ntitle: Hand-written\n---\n<!-- history: source_id: abc-123 -->\n"
        );
        file_put_contents($this->testDir . '/unrelated.md', "---\ntitle: No id here\n---\n");

        // The secondary scan only runs when the entry has a stable id.
        $withId = EntryFilename::availableLocales($this->testDir, 'new-slug.md', 'abc-123');
        $this->assertSame(
            ['de'],
            $withId,
            'the fence shape — what cloneToLocale writes — is the reference; the literal shape alone is not'
        );

        $withoutId = EntryFilename::availableLocales($this->testDir, 'new-slug.md', null);
        $this->assertSame([], $withoutId, 'no stable id, no secondary scan');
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
