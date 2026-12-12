<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use gestalt\Application;
use gestalt\Collection;
use gestalt\utils\YamlParser;
use PHPUnit\Framework\TestCase;

/**
 * Characterization of the collection.php seams the GODFILE-06 split moves
 * (the net first): config assembly (_config.yml → _fields.yml → site merge →
 * defaults), the entry-list cache (round-trip + clearCache), the create/write
 * path (locale suffix, collision counter, singleton, directory YAML), the
 * static discovery (directoryFor/all/findByName) and the locale grouping +
 * coverage. Every assertion is measured from the behaviour as it stands —
 * green before AND after the move; the public surface never re-points.
 */
final class CollectionSplitSeamsTest extends TestCase
{
    /** @var array<string,mixed> the app config as it was before the pin */
    private array $savedConfig = [];

    /** @var list<string> fixture collection names to remove after the test */
    private array $fixtures = [];

    protected function setUp(): void
    {
        // The locale config seam (EntrySplitSeamsTest's, same reason): CI has
        // no site/config.php, and without available_locales the locale suffixes
        // are not read at all.
        $this->savedConfig = $this->readAppConfig();
        $this->writeAppConfig(array_merge($this->savedConfig, [
            'locale' => ['available_locales' => ['en', 'de', 'fr'], 'default_locale' => 'en'],
        ]));

        cache()->flush();
    }

    protected function tearDown(): void
    {
        $this->writeAppConfig($this->savedConfig);
        foreach ($this->fixtures as $dir) {
            $this->removeDirectory($dir);
        }
        cache()->flush();
    }

    // ── fixtures ────────────────────────────────────────────────────

    /** @return array<string,mixed> */
    private function readAppConfig(): array
    {
        $property = new \ReflectionProperty(Application::class, 'config');
        return (array) $property->getValue(Application::instance());
    }

    /** @param array<string,mixed> $config */
    private function writeAppConfig(array $config): void
    {
        $property = new \ReflectionProperty(Application::class, 'config');
        $property->setValue(Application::instance(), $config);
    }

    private function removeDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $files = array_diff(scandir($dir), ['.', '..']);
        foreach ($files as $file) {
            $path = $dir . '/' . $file;
            is_dir($path) ? $this->removeDirectory($path) : @unlink($path);
        }
        @rmdir($dir);
    }

    /**
     * A collection directory under CONTENT_COLLECTIONS_DIR (the bootstrap's
     * scratch tree), unique per test so cache keys cannot collide.
     */
    private function fixtureDir(string $suffix = ''): string
    {
        $name = 'splitnet-' . substr(md5(uniqid('', true)), 0, 8) . $suffix;
        $dir = CONTENT_COLLECTIONS_DIR . '/' . $name;
        mkdir($dir, 0o777, true);
        $this->fixtures[] = $dir;
        // The name lives in the directory path; remember it for the lookups.
        $this->fixtureNames[$dir] = $name;
        return $dir;
    }

    /** @var array<string,string> fixture directory => collection name */
    private array $fixtureNames = [];

    private function fixtureName(string $dir): string
    {
        return $this->fixtureNames[$dir];
    }

    private function write(string $dir, string $name, string $body): void
    {
        file_put_contents($dir . '/' . $name, $body);
    }

    // ── Config assembly (CollectionConfigLoad) ─────────────────────

    public function testConfigFileFeedsNameAndTemplate(): void
    {
        $dir = $this->fixtureDir();
        $this->write($dir, '_config.yml', "name: File Name\ntemplate: ft\n");

        $collection = new Collection($this->fixtureName($dir));

        $this->assertSame('File Name', $collection->name());
        $this->assertSame('ft', $collection->template());
        // entryTemplate was not declared: the singular default applies.
        $this->assertSame(\gestalt\Str::singular($this->fixtureName($dir)) . '.php', $collection->entryTemplate());
    }

    public function testFieldsFileOverridesTheInlineBlueprint(): void
    {
        $dir = $this->fixtureDir();
        $this->write($dir, '_config.yml', "name: Inline\nblueprint:\n  fields:\n    title:\n      type: text\n");
        $this->write($dir, '_fields.yml', "fields:\n  headline:\n    type: text\n  teaser:\n    type: textarea\n");

        $collection = new Collection($this->fixtureName($dir));

        // _fields.yml takes precedence — editor changes always win (the
        // documented contract, pinned here because the load seam moves).
        $this->assertSame(['headline', 'teaser'], $collection->fields());
        $this->assertSame('text', $collection->blueprint()->fields()['headline']['type']);
    }

    public function testDefaultsAreInjectedWithoutAnyConfigFile(): void
    {
        $dir = $this->fixtureDir();
        $name = $this->fixtureName($dir);

        $collection = new Collection($name);

        $this->assertSame(ucfirst($name), $collection->name());
        $this->assertSame($name, $collection->template());
        $this->assertSame(['title', 'date', 'excerpt', 'content'], $collection->fields());
        // Measured: the directory exists without a _config.yml — the C45
        // state. The injected defaults above do NOT hide it.
        $this->assertTrue($collection->hasMissingConfig());
    }

    public function testHasMissingConfigNamesTheHalfInstalledCollection(): void
    {
        $dir = $this->fixtureDir();
        $this->write($dir, 'one.md', "---\ntitle: One\n---\nBody.");
        $name = $this->fixtureName($dir);

        $this->assertTrue((new Collection($name))->hasMissingConfig());

        $this->write($dir, '_config.yml', "name: Configured\n");
        $this->assertFalse((new Collection($name))->hasMissingConfig());
    }

    // ── Entry-list cache (CollectionCache) ──────────────────────────

    public function testEntryListCacheRoundTripAndClearCache(): void
    {
        $dir = $this->fixtureDir();
        $name = $this->fixtureName($dir);
        $this->write($dir, '2024-06-15.hello.md', "---\ntitle: Hello\n---\nBody.");
        $this->write($dir, '2024-06-16.world.md', "---\ntitle: World\n---\nBody.");

        $this->assertCount(2, (new Collection($name))->entries());

        // The cache round-trip: someone removes a file from disk AFTER the
        // scan; the cached list still serves it — that only happens when the
        // serialize/reconstruct path ran (the scan would see 1).
        unlink($dir . '/2024-06-16.world.md');
        $this->assertCount(2, (new Collection($name))->entries());

        // clearCache forgets every locale's keys: the next scan sees the disk.
        Collection::clearCache($name);
        $this->assertCount(1, (new Collection($name))->entries());
    }

    // ── Create / write path (CollectionCreate) ──────────────────────

    public function testCreateRequiresATitle(): void
    {
        $dir = $this->fixtureDir();
        $collection = new Collection($this->fixtureName($dir));

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Title is required');
        try {
            $collection->create([]);
        } finally {
            // The failed create must not have left a file behind.
            $this->assertSame([], glob($dir . '/*.md'));
        }
    }

    public function testCreateSuffixesNonDefaultLocaleFilenames(): void
    {
        $dir = $this->fixtureDir();
        $collection = new Collection($this->fixtureName($dir));

        $entry = $collection->create(['title' => 'Hallo', 'locale' => 'de']);

        $this->assertStringEndsWith('.hallo.de.md', $entry->filename());
        $this->assertSame('de', $entry->locale());
    }

    public function testCreateResolvesFilenameCollisionsWithACounter(): void
    {
        $dir = $this->fixtureDir();
        $collection = new Collection($this->fixtureName($dir));

        $first = $collection->create(['title' => 'Same']);
        $second = $collection->create(['title' => 'Same']);

        $this->assertStringEndsWith('.same.md', $first->filename());
        $this->assertStringEndsWith('.same-1.md', $second->filename());
        $this->assertNotSame($first->filename(), $second->filename());

        // The counter LOOP matters from the third create on: without it the
        // counter stays 1 and the third entry would overwrite -1.md (the
        // mutation this assertion exists for).
        $third = $collection->create(['title' => 'Same']);
        $this->assertStringEndsWith('.same-2.md', $third->filename());
        $this->assertFileExists($dir . '/' . $second->filename());
        $this->assertCount(3, glob($dir . '/*.md'));
    }

    public function testEnsureSingletonIsGlobalsOnly(): void
    {
        $dir = $this->fixtureDir();
        $collection = new Collection($this->fixtureName($dir));

        $this->expectException(\LogicException::class);
        $collection->ensureSingleton();
    }

    public function testEnsureSingletonCreatesTheShellOnce(): void
    {
        $dir = $this->fixtureDir();
        $globals = Collection::fromConfig($this->fixtureName($dir), ['type' => 'globals']);

        $first = $globals->ensureSingleton();
        $this->assertSame('globals.md', $first->filename());

        // A second call finds the singleton — no second file, no throw.
        $second = $globals->ensureSingleton();
        $this->assertSame('globals.md', $second->filename());
        $this->assertCount(1, $globals->entries());
    }

    public function testCreateDirectoryWritesTheConfigContract(): void
    {
        $dir = $this->fixtureDir();
        $name = $this->fixtureName($dir);
        $collection = Collection::fromConfig($name, ['softDeletes' => true]);
        rmdir($dir);

        $this->assertTrue($collection->createDirectory());

        $parsed = YamlParser::parse((string) file_get_contents($dir . '/_config.yml'));
        // Measured: the written name is the DISPLAY name (name() = ucfirst of
        // the slug when none is declared), not the raw slug.
        $this->assertSame(ucfirst($name), $parsed['name']);
        $this->assertTrue($parsed['softDeletes'] ?? false, 'the declared trash behavior must survive the write');
        // Field schemas live under blueprint: fields: — the hand-authored shape.
        $fields = $parsed['blueprint']['fields'] ?? [];
        $this->assertSame('date', $fields['date']['type'] ?? null);
        $this->assertSame('textarea', $fields['excerpt']['type'] ?? null);
        $this->assertSame('text', $fields['title']['type'] ?? null);

        // Idempotent: a second call must not clobber an edited file.
        $this->write($dir, '_config.yml', "name: Edited\n");
        $this->assertTrue($collection->createDirectory());
        $this->assertSame('Edited', YamlParser::parse((string) file_get_contents($dir . '/_config.yml'))['name']);
    }

    // ── Discovery (CollectionDiscovery) ─────────────────────────────

    public function testDirectoryForFallsBackToTheContentPath(): void
    {
        $missing = 'splitnet-void-' . substr(md5(uniqid('', true)), 0, 6);

        $this->assertSame(
            CONTENT_COLLECTIONS_DIR . '/' . $missing,
            Collection::directoryFor($missing)
        );
    }

    public function testAllAndFindByNameListTheContentDirectory(): void
    {
        $dir = $this->fixtureDir();
        $name = $this->fixtureName($dir);

        $slugs = array_map(fn ($c) => $c->slug(), Collection::all());
        $this->assertContains($name, $slugs);

        $this->assertSame($name, Collection::findByName($name)?->slug());
        $this->assertNull(Collection::findByName('splitnet-void-' . uniqid()));
    }

    // ── Locale grouping / coverage (CollectionLocaleView) ───────────

    public function testGetEntriesGroupsByBaseSlugAndFallsBackToTheDefaultLocale(): void
    {
        $dir = $this->fixtureDir();
        $name = $this->fixtureName($dir);
        $this->write($dir, '2024-06-15.hello.md', "---\ntitle: Hello\n---\nBody.");
        $this->write($dir, '2024-06-15.hello.de.md', "---\ntitle: Hallo\n---\nKörper.");

        $collection = new Collection($name);

        // The scan skips locale variants, so every locale resolves to the
        // base entry — the requested locale matches directly ('en'), and a
        // non-default locale falls back to the default variant. This is the
        // behaviour as it stands; the grouping seam moves it verbatim.
        $english = $collection->getEntries('en');
        $this->assertCount(1, $english);
        $this->assertSame('en', $english->first()->locale());

        $german = $collection->getEntries('de');
        $this->assertCount(1, $german);
        $this->assertSame('en', $german->first()->locale());
    }

    public function testTranslationCoverageCountsPerLocale(): void
    {
        $dir = $this->fixtureDir();
        $name = $this->fixtureName($dir);
        $this->write($dir, '2024-06-15.hello.md', "---\ntitle: Hello\n---\nBody.");
        $this->write($dir, '2024-06-15.hello.de.md', "---\ntitle: Hallo\n---\nKörper.");

        $coverage = (new Collection($name))->getTranslationCoverage();

        $this->assertSame(1, $coverage['en']['count']);
        $this->assertSame(1, $coverage['de']['count']);
        $this->assertSame(0, $coverage['fr']['count']);
    }

    public function testTranslationMapStubReturnsEmpty(): void
    {
        $dir = $this->fixtureDir();
        $collection = new Collection($this->fixtureName($dir));

        $this->assertSame([], $collection->getEntryTranslationMap('anything'));
    }
}
