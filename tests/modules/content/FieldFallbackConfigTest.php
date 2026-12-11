<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use gestalt\Application;
use gestalt\Blueprint;
use gestalt\Collection;
use gestalt\Entry;
use PHPUnit\Framework\TestCase;

/**
 * Field-level i18n fallback opt-out (v1.3 TASK-10, AC 10.2).
 *
 * The fallback chain in Entry::get() (locale file → default-locale file →
 * default) was always on for every field — measured 2026-12-11, and the
 * 2026-09-10 row verification named exactly this as the open half. A
 * blueprint field can now carry `fallback: false`; the read path then
 * treats the field as missing in this locale instead of borrowing the
 * default-locale value (the case the AC names: a locale-specific field
 * whose English text must NOT masquerade as the German one).
 *
 * Shipped behavior stays the default: an absent key means fallback on
 * (the sketch's default-off would silently strip fallback text from every
 * existing multilingual site — deviation recorded in the row file).
 */
final class FieldFallbackConfigTest extends TestCase
{
    /** @var string scratch dir */
    private string $dir;

    /** @var list<string> collections to drop */
    private array $collections = [];

    /** @var array<string,mixed> the app config as it was before the pin */
    private array $savedConfig = [];

    protected function setUp(): void
    {
        $this->dir = BASE_PATH . '/tests/tmp/field-fallback-' . uniqid();
        mkdir($this->dir, 0o777, true);

        // Locale config seam (EntryLocaleBehaviourTest's, same reason): the
        // ambient config does not exist on CI — site/config.php is gitignored
        // and a worktree has none — and without available_locales the `.de`
        // suffix is not read as a locale at all, so the fallback chain never
        // arms and every pin here would pass vacuously.
        $this->savedConfig = $this->readAppConfig();
        $this->writeAppConfig(array_merge($this->savedConfig, [
            'locale' => ['available_locales' => ['en', 'de'], 'default_locale' => 'en'],
        ]));
    }

    /** Application caches the config in a property — ClientIpTest's seam. */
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

    protected function tearDown(): void
    {
        $this->writeAppConfig($this->savedConfig);
        foreach ($this->collections as $name) {
            $collDir = CONTENT_DIR . '/collections/' . $name;
            if (is_dir($collDir)) {
                array_map('unlink', glob($collDir . '/*') ?: []);
                rmdir($collDir);
            }
        }
        array_map('unlink', glob($this->dir . '/*') ?: []);
        if (is_dir($this->dir)) {
            rmdir($this->dir);
        }
    }

    /**
     * A collection whose blueprint configures fallback per field.
     */
    private function collection(string $blueprintYaml): Collection
    {
        $name = 'ff-' . substr(md5($blueprintYaml . uniqid('', true)), 0, 8);
        $this->collections[] = $name;
        $dir = CONTENT_DIR . '/collections/' . $name;
        mkdir($dir, 0o777, true);
        file_put_contents($dir . '/_config.yml', $blueprintYaml);

        return new Collection($name);
    }

    public function testAFallbackFalseFieldDoesNotBorrowTheDefaultLocaleValue(): void
    {
        $collection = $this->collection(
            "name: FF\nblueprint:\n  fields:\n    phone:\n      type: text\n      fallback: false\n"
        );

        file_put_contents($this->dir . '/entry.md', "---\ntitle: Base\nphone: +1 555 0100\n---\n");
        file_put_contents($this->dir . '/entry.de.md', "---\ntitle: Basis\n---\n");

        $entry = new Entry($this->dir, 'entry.de.md', $collection, 'de');

        $this->assertSame('Basis', $entry->get('title'), 'an unconfigured field keeps falling back');
        $this->assertNull($entry->get('phone'), 'a fallback:false field is missing, not borrowed');
        $this->assertSame('n/a', $entry->get('phone', 'n/a'), 'the provided default still answers');
    }

    public function testAnAbsentFallbackKeyKeepsTheShippedBehavior(): void
    {
        $collection = $this->collection(
            "name: FF\nblueprint:\n  fields:\n    excerpt:\n      type: text\n"
        );

        file_put_contents($this->dir . '/entry.md', "---\nexcerpt: Base excerpt\n---\n");
        file_put_contents($this->dir . '/entry.de.md', "---\ntitle: Basis\n---\n");

        $entry = new Entry($this->dir, 'entry.de.md', $collection, 'de');

        $this->assertSame(
            'Base excerpt',
            $entry->get('excerpt'),
            'fallback stays on when the blueprint says nothing — default-off would break every existing site'
        );
    }

    public function testAnExplicitFallbackTrueFallsBack(): void
    {
        $collection = $this->collection(
            "name: FF\nblueprint:\n  fields:\n    excerpt:\n      type: text\n      fallback: true\n"
        );

        file_put_contents($this->dir . '/entry.md', "---\nexcerpt: Base excerpt\n---\n");
        file_put_contents($this->dir . '/entry.de.md', "---\ntitle: Basis\n---\n");

        $entry = new Entry($this->dir, 'entry.de.md', $collection, 'de');

        $this->assertSame('Base excerpt', $entry->get('excerpt'));
    }

    public function testAnEntryWithoutACollectionStillFallsBack(): void
    {
        file_put_contents($this->dir . '/entry.md', "---\nexcerpt: Base excerpt\n---\n");
        file_put_contents($this->dir . '/entry.de.md', "---\ntitle: Basis\n---\n");

        $entry = new Entry($this->dir, 'entry.de.md');

        $this->assertSame('Base excerpt', $entry->get('excerpt'), 'no blueprint, no opt-out — the chain is unchanged');
    }

    public function testTheBlueprintAnswersFieldFallbackPerField(): void
    {
        $blueprint = new \gestalt\Blueprint([
            'fields' => [
                'phone' => ['type' => 'text', 'fallback' => false],
                'title' => ['type' => 'text'],
            ],
        ]);

        $this->assertFalse($blueprint->fieldFallback('phone'));
        $this->assertTrue($blueprint->fieldFallback('title'), 'unknown key means the shipped default: on');
        $this->assertTrue($blueprint->fieldFallback('never-declared'), 'a field not in the blueprint falls back');
    }

    public function testTheEditFormNeverBorrowsAFallbackValue(): void
    {
        // The complement pin: toArray() feeds the admin edit form and must
        // show THIS translation's own values — the opt-out must not flip the
        // other way and leak borrowed values into the form (saving would then
        // copy the default-locale text into the locale file).
        $collection = $this->collection(
            "name: FF\nblueprint:\n  fields:\n    phone:\n      type: text\n"
        );

        file_put_contents($this->dir . '/entry.md', "---\nphone: +1 555 0100\n---\n");
        file_put_contents($this->dir . '/entry.de.md', "---\ntitle: Basis\n---\n");

        $entry = new Entry($this->dir, 'entry.de.md', $collection, 'de');
        $data = $entry->toArray();

        $this->assertArrayHasKey('fields', $data);
        $borrowed = array_filter($data['fields'], fn ($v): bool => is_string($v) && str_contains($v, '+1 555'));
        $this->assertSame([], $borrowed, 'the edit form shows the file\'s own values only');
    }
}
