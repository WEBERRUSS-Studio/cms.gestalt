<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use gestalt\Collection;
use gestalt\Str;
use gestalt\utils\YamlParser;
use PHPUnit\Framework\TestCase;

/**
 * Collection-Tests.
 *
 * Testet grundlegende Collection-Methoden ohne Datei-System-Abhängigkeiten:
 * slug(), name(), url(), template(), entryTemplate(), fields().
 */
class CollectionTest extends TestCase
{
    /**
     * The prefix Collection::url() applies. BASE_URL is a process-wide constant
     * and tests/core/utils/StrTest.php leaves '/myapp' defined for every test
     * that runs after it, so expectations compute the prefix instead of
     * assuming a clean process (PILLAR-04 slice 1 moved these tests behind
     * StrTest). See .agents/memory/process-wide-constants-and-isolated-process-traps.md.
     */
    private function urlPrefix(): string
    {
        return defined('BASE_URL') ? BASE_URL : '';
    }

    // ========================
    // url() — nginx-Routing
    // ========================

    public function testCollectionUrl(): void
    {
        $collection = Collection::fromConfig('news', []);
        $this->assertSame($this->urlPrefix() . '/news', $collection->url());
    }

    public function testCollectionUrlWithDifferentName(): void
    {
        $collection = Collection::fromConfig('events', []);
        $this->assertSame($this->urlPrefix() . '/events', $collection->url());
    }

    public function testCollectionUrlWithHyphenatedName(): void
    {
        $collection = Collection::fromConfig('press-releases', []);
        $this->assertSame($this->urlPrefix() . '/press-releases', $collection->url());
    }

    public function testCollectionUrlWithUnderscoredName(): void
    {
        $collection = Collection::fromConfig('my_collection', []);
        $this->assertSame($this->urlPrefix() . '/my_collection', $collection->url());
    }

    // ========================
    // slug()
    // ========================

    public function testCollectionSlug(): void
    {
        $collection = Collection::fromConfig('news', []);
        $this->assertSame('news', $collection->slug());
    }

    public function testCollectionSlugPreservesHyphens(): void
    {
        $collection = Collection::fromConfig('press-releases', []);
        $this->assertSame('press-releases', $collection->slug());
    }

    // ========================
    // name()
    // ========================

    public function testCollectionNameDefaultsToUppercasedSlug(): void
    {
        // Absichtlich ein Slug ohne reales content/collections/-Verzeichnis:
        // bei existierenden Collections gewinnt deren _config.yml-Name.
        $collection = Collection::fromConfig('notes', []);
        $this->assertSame('Notes', $collection->name());
    }

    public function testCollectionNameFromConfig(): void
    {
        $collection = Collection::fromConfig('news', ['name' => 'Nachrichten']);
        $this->assertSame('Nachrichten', $collection->name());
    }

    // ========================
    // template()
    // ========================

    public function testCollectionTemplateDefaultsToSlug(): void
    {
        $collection = Collection::fromConfig('news', []);
        $this->assertSame('news', $collection->template());
    }

    public function testCollectionTemplateFromConfig(): void
    {
        $collection = Collection::fromConfig('news', ['template' => 'news-list']);
        $this->assertSame('news-list', $collection->template());
    }

    // ========================
    // entryTemplate()
    // ========================

    public function testCollectionEntryTemplateDefaultsToSingular(): void
    {
        // site/config.php definiert entryTemplate für bekannte Collections.
        // Teste mit einer zufälligen ID, die nicht in site/config.php existiert.
        $uid = uniqid('test-');
        $collection = Collection::fromConfig($uid, []);
        $expected = Str::singular($uid) . '.php';
        $this->assertSame($expected, $collection->entryTemplate());
    }

    public function testCollectionEntryTemplateFromConfig(): void
    {
        $collection = Collection::fromConfig('news', ['entryTemplate' => 'news-item.php']);
        $this->assertSame('news-item.php', $collection->entryTemplate());
    }

    // ========================
    // fields()
    // ========================

    public function testCollectionFieldsDefault(): void
    {
        $collection = Collection::fromConfig('news', []);
        $fields = $collection->fields();
        $this->assertIsArray($fields);
        $this->assertContains('title', $fields);
        $this->assertContains('date', $fields);
    }

    public function testCollectionFieldsFromBlueprint(): void
    {
        $collection = Collection::fromConfig('news', [
            'blueprint' => [
                'fields' => [
                    'title'    => ['type' => 'text'],
                    'excerpt'  => ['type' => 'textarea'],
                ],
            ],
        ]);
        $fields = $collection->fields();
        $this->assertContains('title', $fields);
        $this->assertContains('excerpt', $fields);
        $this->assertCount(2, $fields);
    }

    // ========================
    // toArray()
    // ========================

    public function testCollectionToArray(): void
    {
        // toArray() verwendet $this->name (den Konstruktor-Parameter), nicht config['name']
        $collection = Collection::fromConfig('news', ['name' => 'Nachrichten']);
        $data = $collection->toArray();

        $this->assertArrayHasKey('name', $data);
        $this->assertArrayHasKey('slug', $data);
        $this->assertArrayHasKey('template', $data);
        $this->assertArrayHasKey('entryTemplate', $data);
        $this->assertArrayHasKey('fields', $data);
        $this->assertSame('news', $data['slug']);
        // toArray() gibt $this->name zurück (Konstruktor-Parameter), nicht config['name']
        $this->assertSame('news', $data['name']);
    }

    // ========================
    // exists() & directory()
    // ========================

    public function testCollectionExistsReturnsFalseForNonExistent(): void
    {
        $collection = Collection::fromConfig('nonexistent-collection-' . uniqid(), []);
        $this->assertFalse($collection->exists());
    }

    public function testCollectionDirectory(): void
    {
        $collection = Collection::fromConfig('news', []);
        $this->assertStringContainsString('collections/news', $collection->directory());
    }

    // ========================
    // revisionsEnabled()
    // ========================

    public function testRevisionsEnabledByDefault(): void
    {
        $collection = Collection::fromConfig('revtest-' . uniqid(), []);
        $this->assertTrue($collection->revisionsEnabled());
    }

    public function testRevisionsCanBeDisabledViaConfig(): void
    {
        $collection = Collection::fromConfig('revtest-' . uniqid(), ['revisions' => false]);
        $this->assertFalse($collection->revisionsEnabled());
    }

    public function testRevisionsExplicitlyEnabledViaConfig(): void
    {
        $collection = Collection::fromConfig('revtest-' . uniqid(), ['revisions' => true]);
        $this->assertTrue($collection->revisionsEnabled());
    }

    // ========================
    // entryTemplate() — malformed config values
    // ========================

    /**
     * Regression: api/collections/create.php wrote "entryTemplate:" with an empty
     * value, and the YAML reader then returned the following lines as an array
     * for that key. entryTemplate() declares a string return type, so the type
     * error killed every caller — including Collection::all() behind the panel's
     * collections list. A collection created through the wizard therefore broke
     * the whole module until the directory was removed by hand.
     */
    public function testEntryTemplateCoercesANonStringConfigValue(): void
    {
        $collection = Collection::fromConfig('events', ['entryTemplate' => ['title' => 'text']]);

        $this->assertIsString($collection->entryTemplate());
        $this->assertStringEndsWith('.php', $collection->entryTemplate());
    }

    public function testEntryTemplateFallsBackWhenTheValueIsEmpty(): void
    {
        $collection = Collection::fromConfig('events', ['entryTemplate' => '']);

        $this->assertSame('event.php', $collection->entryTemplate());
    }

    /**
     * The shape createDirectory() writes must be the shape the reader expects:
     * a scalar entryTemplate and the field schema nested under
     * "blueprint: fields:". The old writer emitted an empty entryTemplate and
     * top-level "title: text" lines, which the reader swallowed as a nested
     * array for entryTemplate — see the regression above.
     */
    public function testNestedBlueprintConfigIsReadable(): void
    {
        $yaml = "name: Roundtrip\n"
            . "template: default\n"
            . "entryTemplate: roundtrip.php\n"
            . "blueprint:\n"
            . "  fields:\n"
            . "    title:\n"
            . "      type: text\n"
            . "    content:\n"
            . "      type: textarea\n";

        $collection = Collection::fromConfig('roundtrip', YamlParser::parse($yaml));

        $this->assertSame('roundtrip.php', $collection->entryTemplate());
        $this->assertSame(['title', 'content'], $collection->fields());
    }
}
