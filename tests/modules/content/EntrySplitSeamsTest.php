<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use gestalt\Application;
use gestalt\Collection;
use gestalt\Entry;
use PHPUnit\Framework\TestCase;

/**
 * Characterization of the entry.php seams the GODFILE-05 split moves (the
 * net first): the locale lifecycle (cloneToLocale), the admin view
 * (toArray — well-known fields, the blueprint field map's raw read, the
 * translations panel), the write path (save's dirty-merge), the standalone
 * validation/sanitization rules. Every assertion is measured from the
 * behaviour as it stands — green before AND after the move; the public
 * surface never re-points.
 */
final class EntrySplitSeamsTest extends TestCase
{
    private string $dir;

    /** @var array<string,mixed> the app config as it was before the pin */
    private array $savedConfig = [];

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/gestalt-seams-' . uniqid();
        mkdir($this->dir, 0o777, true);

        // The locale config seam (FieldFallbackConfigTest's, same reason):
        // CI has no site/config.php, and without available_locales the
        // locale suffixes are not read at all.
        $this->savedConfig = $this->readAppConfig();
        $this->writeAppConfig(array_merge($this->savedConfig, [
            'locale' => ['available_locales' => ['en', 'de', 'fr'], 'default_locale' => 'en'],
        ]));

        cache()->flush();
    }

    protected function tearDown(): void
    {
        $this->writeAppConfig($this->savedConfig);
        $this->removeDirectory($this->dir);
        cache()->flush();
    }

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

    private function write(string $name, string $body): void
    {
        file_put_contents($this->dir . '/' . $name, $body);
    }

    private function collection(?array $blueprint = null): Collection
    {
        return Collection::fromConfig('seams', $blueprint === null ? [] : ['blueprint' => $blueprint]);
    }

    // ── The admin view (toArray) ────────────────────────────────────

    public function testToArrayCarriesIdentityAndWellKnownFields(): void
    {
        $this->write('2024-06-15.hello.md', "---\ntitle: Hello\nexcerpt: Short\nstatus: draft\n---\nBody.");

        $data = (new Entry($this->dir, '2024-06-15.hello.md'))->toArray();

        $this->assertSame('2024-06-15.hello', $data['id']);
        // base_id strips a LOCALE suffix from the raw id — the base file
        // carries none, so it equals the id here (measured).
        $this->assertSame('2024-06-15.hello', $data['base_id']);
        $this->assertSame('hello', $data['slug']);
        $this->assertSame('2024-06-15.hello.md', $data['filename']);
        $this->assertSame('en', $data['locale']);
        $this->assertSame('Hello', $data['title']);
        $this->assertSame('Short', $data['excerpt']);
        $this->assertSame('draft', $data['status']);
        $this->assertSame('2024-06-15', $data['date']);
        $this->assertArrayHasKey('fields', $data);
        $this->assertArrayHasKey('translations', $data);
        $this->assertArrayHasKey('available_locales', $data);
        // No collection: the raw field set rides along — including the body,
        // which the unified grammar stores as `content` (Decision 0050).
        $this->assertSame(
            ['title' => 'Hello', 'excerpt' => 'Short', 'status' => 'draft', 'content' => 'Body.'],
            $data['fields'],
        );
    }

    public function testTheViewAnswersThePathOfAFocusImageValue(): void
    {
        // EDT-03 (Decision 0077 rule 5): an image value may be the JSON
        // {"path", "focus"} shape — the top-level wire field stays the
        // path/URL string, the raw fields map carries what was stored.
        $this->write(
            '2024-06-15.focused.md',
            "---\ntitle: Focused\nimage: '{\"path\":\"/uploads/x.jpg\",\"focus\":[0.25,0.75]}'\n---\nBody."
        );

        $data = (new Entry($this->dir, '2024-06-15.focused.md'))->toArray();
        $this->assertSame('/uploads/x.jpg', $data['image']);
    }

    public function testToArrayBlueprintFieldMapReadsRawNotFallback(): void    {
        $collection = $this->collection([
            'fields' => [
                'title' => ['type' => 'text', 'required' => true],
                'teaser' => ['type' => 'text'],
            ],
        ]);
        $this->write('2024-06-15.hello.md', "---\ntitle: Hello\n---\nBody.");
        $this->write('2024-06-15.hello.de.md', "---\ntitel:Hallo\n---\nKörper.");

        $entry = new Entry($this->dir, '2024-06-15.hello.de.md', $collection, 'de');

        // The read path falls back; the edit-form view must NOT — a
        // genuinely untranslated field stays visibly empty there. The key
        // rides along with the raw value (measured: null, not absent).
        $this->assertSame('Hello', $entry->get('title'));
        $data = $entry->toArray();
        $this->assertNull($data['fields']['title']);
    }

    public function testToArrayTranslationsPanelReportsStatusAndCompletion(): void
    {
        $collection = $this->collection([
            'fields' => [
                'title' => ['type' => 'text', 'required' => true],
                'excerpt' => ['type' => 'textarea'],
            ],
        ]);
        $this->write('2024-06-15.hello.md', "---\ntitle: Hello\nexcerpt: Short\n---\nBody.");
        $this->write('2024-06-15.hello.de.md', "---\ntitle: Hallo\n---\nKörper.");

        $data = (new Entry($this->dir, '2024-06-15.hello.md', $collection))->toArray();
        $tr = $data['translations'];

        // The scan reports the locales that HAVE a file plus the default
        // (measured order: scan order, then the default-locale file).
        $this->assertSame(['de', 'en'], $data['available_locales']);
        // The default locale is the source; fr has no file.
        $this->assertSame('source', $tr['en']['status']);
        $this->assertTrue($tr['en']['exists']);
        $this->assertSame('untranslated', $tr['fr']['status']);
        $this->assertFalse($tr['fr']['exists']);
        // de exists: complete, and its completion reflects THIS file —
        // title filled (required, 1.0), excerpt empty (optional, 0.5):
        // 1.0 / 1.5 → 67%.
        $this->assertSame('complete', $tr['de']['status']);
        $this->assertTrue($tr['de']['exists']);
        $this->assertSame(67, $tr['de']['completion_percent']);
        // The current (en) locale's completion counts its own file.
        $this->assertSame(100, $tr['en']['completion_percent']);
        $this->assertFalse($tr['de']['is_outdated']);
    }

    // ── The write path (save's dirty-merge) ─────────────────────────

    public function testSaveAppliesOnlyDirtyFieldsAndKeepsTheRestOnDisk(): void
    {
        $this->write('2024-06-15.hello.md', "---\ntitle: Hello\nbody: Keep me\n---\nBody.");

        $entry = new Entry($this->dir, '2024-06-15.hello.md');

        // C55's actual shape: someone else writes the file BETWEEN this
        // instance's load and its save. The merge must start from what is
        // on disk NOW — the concurrent field survives, the dirty one wins.
        $this->write('2024-06-15.hello.md', "---\ntitle: Hello\nbody: Keep me\nexcerpt: External\n---\nBody.");

        $entry->set('title', 'Renamed');
        $this->assertTrue($entry->save());

        $raw = file_get_contents($this->dir . '/2024-06-15.hello.md');
        $this->assertStringContainsString('title: Renamed', $raw);
        $this->assertStringContainsString('excerpt: External', $raw);
        $this->assertStringContainsString('body: Keep me', $raw);
    }

    public function testSaveMintsIdentityAndDefaultsStatusOnce(): void
    {
        $this->write('2024-06-15.hello.md', "---\ntitle: Hello\n___id: stable-id\n---\nBody.");

        $entry = new Entry($this->dir, '2024-06-15.hello.md');
        $this->assertTrue($entry->save());

        $raw = file_get_contents($this->dir . '/2024-06-15.hello.md');
        // The identity belongs to the file, not to whichever writer is second.
        $this->assertStringContainsString('___id: stable-id', $raw);
        // A file without status gains the default on write.
        $this->assertStringContainsString('status: published', $raw);
    }

    // ── The locale lifecycle (cloneToLocale) ────────────────────────

    public function testCloneToLocaleCopiesMinusExcludesAndPropagatesTheId(): void
    {
        $this->write('2024-06-15.hello.md', "---\ntitle: Hello\ndate: 2024-06-15\n___id: abc123\n---\nBody.");

        $entry = new Entry($this->dir, '2024-06-15.hello.md');
        $clone = $entry->cloneToLocale('de');

        $this->assertTrue($clone->exists());
        $this->assertFileExists($this->dir . '/2024-06-15.hello.de.md');
        $this->assertSame('Hello', $clone->get('title'));
        // date and slug are excluded by the default cloneExcludes.
        $this->assertArrayNotHasKey('date', $clone->toArray()['fields']);
        // The stable ID propagates as source_id for i18n stability.
        $this->assertSame('abc123', $clone->get('source_id'));

        // A second clone of the same locale is refused.
        $this->expectException(\RuntimeException::class);
        $entry->cloneToLocale('de');
    }

    // ── The standalone rules (validateFields / sanitizeFields) ──────

    public function testValidateFieldsStandaloneRules(): void
    {
        $entry = new Entry($this->dir, '2024-06-15.hello.md');

        $bad = $entry->validateFields([
            'title' => '',
            'date' => '15-06-2024',
            'status' => 'nope',
            'slug' => '',
            'excerpt' => str_repeat('x', 501),
            'image' => 'not-a-url',
        ]);
        $this->assertFalse($bad['valid']);
        $this->assertArrayHasKey('title', $bad['errors']);
        $this->assertArrayHasKey('date', $bad['errors']);
        $this->assertArrayHasKey('status', $bad['errors']);
        $this->assertArrayHasKey('slug', $bad['errors']);
        $this->assertArrayHasKey('excerpt', $bad['errors']);
        $this->assertArrayHasKey('image', $bad['errors']);

        $this->assertSame(['valid' => true], $entry->validateFields(['title' => 'Hello', 'date' => '2024-06-15', 'status' => 'draft']));
    }

    public function testValidateFieldsDelegatesToTheBlueprintWithACollection(): void
    {
        $collection = $this->collection(['fields' => ['title' => ['type' => 'text', 'required' => true]]]);
        $entry = new Entry($this->dir, '2024-06-15.hello.md', $collection);

        $result = $entry->validateFields(['title' => '']);
        $this->assertFalse($result['valid']);
        // The blueprint validator's shape rides along (measured).
        $this->assertSame(
            ['valid' => true, 'errors' => [], 'fieldErrors' => []],
            $entry->validateFields(['title' => 'Hello']),
        );
    }

    public function testSanitizeFieldsStandaloneRules(): void
    {
        $sanitized = Entry::sanitizeFields([
            'title' => str_repeat('x', 300),
            'slug' => 'Hello World!',
            'date' => '15-06-2024',
            'status' => 'nope',
            'content' => '# Raw markdown',
            'excerpt' => str_repeat('y', 600),
            'tags' => 'a, b',
            'custom' => ['x', 'y'],
        ], null);

        $this->assertSame(255, strlen($sanitized['title']));
        $this->assertNotSame('Hello World!', $sanitized['slug']);
        // An invalid date falls back to today.
        $this->assertSame(date('Y-m-d'), $sanitized['date']);
        // An unknown status falls back to published.
        $this->assertSame('published', $sanitized['status']);
        // Decision 0035: content stays as typed.
        $this->assertSame('# Raw markdown', $sanitized['content']);
        $this->assertSame(500, strlen($sanitized['excerpt']));
        $this->assertSame('a, b', $sanitized['tags']);
        // The default branch sanitizes array values per element. (The
        // 'tags' case with an ARRAY input stringifies to 'Array' — a
        // measured quirk, named in the PR, pinned nowhere because the
        // probe would trip a PHP warning in the suite.)
        $this->assertSame(['x', 'y'], $sanitized['custom']);
    }

    public function testSanitizeFieldsDelegatesToTheBlueprint(): void
    {
        $blueprint = $this->collection(['fields' => ['title' => ['type' => 'text']]])->blueprint();

        $this->assertSame(
            $blueprint->sanitizeEntryData(['title' => 'Hello']),
            Entry::sanitizeFields(['title' => 'Hello'], $blueprint),
        );
    }
}
