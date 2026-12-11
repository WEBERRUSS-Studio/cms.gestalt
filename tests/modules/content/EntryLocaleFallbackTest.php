<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use gestalt\Application;
use gestalt\EntryLocaleFallback;
use gestalt\utils\ContentReader;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * QUALITY-08 split 8 — the RED-FIRST seam test for EntryLocaleFallback.
 *
 * Written against the class before it existed (the EntryFilenameTest pattern):
 * every assertion below failed on "Class not found" before the implementation
 * landed. The class is the stateless half of the entry locale lifecycle —
 * which file the default-locale fallback reads and what it parses from it.
 *
 * The behaviour around it (Entry::get()'s fallback chain) is pinned by
 * EntryLocaleBehaviourTest's split-8 characterisation tests, which ran green
 * on the untouched tree before the move.
 */
final class EntryLocaleFallbackTest extends TestCase
{
    private string $testDir;

    /** @var array<string,mixed> the app config as it was before the pin */
    private array $savedConfig = [];

    protected function setUp(): void
    {
        $this->testDir = sys_get_temp_dir() . '/gestalt-entry-fallback-' . uniqid();
        mkdir($this->testDir, 0777, true);

        // The same pin as EntryLocaleBehaviourTest (the ambient config does not
        // exist on CI — site/config.php is gitignored), inlined for the same
        // reason: a shared tests/Support class cannot autoload from a worktree.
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

    public function testDefaultLocaleFilePathPrefersTheSuffixlessBase(): void
    {
        file_put_contents($this->testDir . '/news-item.md', "---\ntitle: Base\n---\n");
        file_put_contents($this->testDir . '/news-item.en.md', "---\ntitle: Suffix\n---\n");

        $this->assertSame(
            $this->testDir . '/news-item.md',
            EntryLocaleFallback::defaultLocaleFilePath($this->testDir, 'news-item.md'),
            'the suffix-less base file wins when both exist'
        );
    }

    public function testDefaultLocaleFilePathFallsBackToTheSuffixedDefault(): void
    {
        file_put_contents($this->testDir . '/news-item.en.md', "---\ntitle: Suffix\n---\n");

        $this->assertSame(
            $this->testDir . '/news-item.en.md',
            EntryLocaleFallback::defaultLocaleFilePath($this->testDir, 'news-item.md'),
            'the suffixed default-locale file is the second resolution step'
        );
    }

    public function testDefaultLocaleFilePathIsNullWithoutEitherFile(): void
    {
        file_put_contents($this->testDir . '/news-item.de.md', "---\ntitle: Basis\n---\n");

        $this->assertNull(
            EntryLocaleFallback::defaultLocaleFilePath($this->testDir, 'news-item.md'),
            'a locale file alone is not a default-locale file'
        );
    }

    public function testDefaultLocaleFilePathHandlesDatedFilenames(): void
    {
        file_put_contents($this->testDir . '/2024-07-05.news-item.md', "---\ntitle: Base\n---\n");

        $this->assertSame(
            $this->testDir . '/2024-07-05.news-item.md',
            EntryLocaleFallback::defaultLocaleFilePath($this->testDir, '2024-07-05.news-item.de.md'),
            'the date + slug grammar resolves the same for a dated entry'
        );
    }

    public function testLoadReturnsNullForTheDefaultLocale(): void
    {
        file_put_contents($this->testDir . '/news-item.md', "---\ntitle: Base\n---\n");

        $this->assertNull(
            EntryLocaleFallback::load($this->testDir, 'news-item.en.md', 'en'),
            'an entry that already is the default locale reads no fallback'
        );
    }

    public function testLoadReturnsNullWithoutADefaultLocaleFile(): void
    {
        file_put_contents($this->testDir . '/news-item.de.md', "---\ntitle: Basis\n---\n");

        $this->assertNull(
            EntryLocaleFallback::load($this->testDir, 'news-item.de.md', 'de'),
            'no default-locale file means nothing to fall back to'
        );
    }

    public function testLoadReturnsTheDefaultLocaleFields(): void
    {
        file_put_contents(
            $this->testDir . '/news-item.md',
            "---\ntitle: Base title\nupper: Mixed case\n---\nMulti\nline value"
        );

        $fields = EntryLocaleFallback::load($this->testDir, 'news-item.de.md', 'de');

        $this->assertIsArray($fields);
        $this->assertSame('Base title', $fields['title']);
        $this->assertSame("Multi\nline value", $fields['content'], 'multi-line values survive');
        $this->assertArrayHasKey('upper', $fields, 'field names are lowercased as on disk');
        $this->assertSame('Mixed case', $fields['upper']);
    }

    public function testLoadAgreesWithTheUnifiedReader(): void
    {
        // The dedup pin: Entry's private extractFields() was a character-identical
        // copy of the block-format reader (measured 2026-12-09). The loader reads
        // through the unified reader — this test pins the agreement on awkward
        // content, so the dedup can never silently drift.
        $raw = "---\ntitle: Plain\nempty: \"\"\nmulti: |-\n  A\n  B\n---\nBody line.\n";
        file_put_contents($this->testDir . '/news-item.md', $raw);

        $fields = EntryLocaleFallback::load($this->testDir, 'news-item.de.md', 'de');

        $this->assertSame(ContentReader::read($raw), $fields);
    }
}
