<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use gestalt\Blueprint;
use gestalt\Page;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Page-Blueprint-Tests.
 *
 * Testet Page::blueprint() und Page::formSchema() Methoden.
 * Verwendet temporare Verzeichnisse mit echten _fields.yml Dateien fuer Integrationstests.
 */
class PageBlueprintTest extends TestCase
{
    protected ?string $tempBase = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tempBase = sys_get_temp_dir() . '/gestalt-page-test-' . uniqid();
        mkdir($this->tempBase, 0777, true);
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->tempBase);
        parent::tearDown();
    }

    /**
     * Removes a directory recursively.
     */
    protected function removeDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $files = array_diff(scandir($dir), ['.', '..']);
        foreach ($files as $file) {
            $path = $dir . '/' . $file;
            is_dir($path) ? $this->removeDirectory($path) : unlink($path);
        }
        rmdir($dir);
    }

    /**
     * Creates a page instance with an injected blueprint array via Reflection.
     *
     * This bypasses the YAML file parsing to test Page::blueprint() and Page::formSchema() directly.
     * The blueprint array structure matches what YamlParser would produce from _fields.yml.
     *
     * @param array|null $blueprint Raw blueprint data (as parsed from _fields.yml).
     * @return Page A page instance with the specified blueprint injected.
     */
    protected function createPageWithBlueprint(?array $blueprint = null): Page
    {
        // Create a minimal directory with an index.md to satisfy loadContent()
        $dir = $this->tempBase . '/page-' . uniqid();
        mkdir($dir, 0777, true);
        file_put_contents($dir . '/index.md', "---\ntitle: Test Page\n---\n\nTest content.");

        // Create the page instance (it will load content and try to load blueprint from disk)
        $page = new Page($dir, 'test-page');

        // Use Reflection to inject the blueprint data directly into the protected property
        if ($blueprint !== null) {
            $reflection = new ReflectionClass($page);
            $property = $reflection->getProperty('blueprint');
            $property->setValue($page, $blueprint);
        }

        return $page;
    }

    // ========================
    // Page::blueprint() — Basic Behavior
    // ========================

    public function testBlueprintReturnsEmptyBlueprintWhenNoFieldsYml(): void
    {
        // Create page without injecting blueprint (simulates no _fields.yml)
        $page = $this->createPageWithBlueprint(null);
        $bp = $page->blueprint();

        $this->assertInstanceOf(Blueprint::class, $bp);
        $schema = $bp->formSchema();
        $this->assertEmpty($schema, 'Ohne Blueprint-Daten sollte ein leeres Schema geliefert werden.');
    }

    public function testBlueprintReturnsPopulatedBlueprintWithFields(): void
    {
        // Inject blueprint data as YamlParser would produce it (key-based mapping)
        $page = $this->createPageWithBlueprint([
            'fields' => [
                'title' => ['type' => 'text', 'label' => 'Titel'],
                'body'  => ['type' => 'textarea', 'label' => 'Text'],
            ],
        ]);

        $bp = $page->blueprint();
        $this->assertInstanceOf(Blueprint::class, $bp);

        $schema = $bp->formSchema();
        $this->assertArrayHasKey('title', $schema);
        $this->assertArrayHasKey('body', $schema);
    }

    public function testBlueprintRecognizesSectionFieldType(): void
    {
        // Section field type was added to Blueprint FIELD_TYPES
        $page = $this->createPageWithBlueprint([
            'fields' => [
                'hero'       => ['type' => 'section', 'label' => 'Hero-Bereich'],
                'hero_title' => ['type' => 'text'],
            ],
        ]);

        $bp = $page->blueprint();
        $schema = $bp->formSchema();

        $this->assertArrayHasKey('hero', $schema);
        $this->assertSame('section', $schema['hero']['type']);
    }

    // ========================
    // Page::formSchema() — Schema Generation
    // ========================

    public function testFormSchemaReturnsCorrectSchema(): void
    {
        $page = $this->createPageWithBlueprint([
            'fields' => [
                'title'    => ['type' => 'text'],
                'subtitle' => ['type' => 'textarea'],
                'active'   => ['type' => 'checkbox'],
            ],
        ]);

        $schema = $page->formSchema();

        $this->assertIsArray($schema);
        $this->assertCount(3, $schema);
        $this->assertSame('text', $schema['title']['type']);
        $this->assertSame('textarea', $schema['subtitle']['type']);
        $this->assertSame('checkbox', $schema['active']['type']);
    }

    public function testFormSchemaIsEmptyWhenNoBlueprint(): void
    {
        $page = $this->createPageWithBlueprint(null);
        $schema = $page->formSchema();

        $this->assertIsArray($schema);
        $this->assertEmpty($schema, 'Ohne Blueprint sollte formSchema() ein leeres Array liefern.');
    }

    public function testFormSchemaContainsAllDefinedFields(): void
    {
        // Key-based field mapping (as YamlParser produces for key-value YAML)
        $fields = [
            'hero'        => ['type' => 'section'],
            'hero_title'  => ['type' => 'text'],
            'hero_subtitle' => ['type' => 'textarea'],
            'content'     => ['type' => 'section'],
            'body'        => ['type' => 'textarea'],
            'cta'         => ['type' => 'section'],
            'cta_text'    => ['type' => 'text'],
        ];

        $page = $this->createPageWithBlueprint(['fields' => $fields]);
        $schema = $page->formSchema();

        // All 7 fields should be present (sections included)
        $this->assertCount(7, $schema);
        foreach (array_keys($fields) as $name) {
            $this->assertArrayHasKey($name, $schema, "Feld '{$name}' fehlt im Schema.");
        }
    }

    public function testFormSchemaWithZeroFields(): void
    {
        // Blueprint exists but has no fields defined
        $page = $this->createPageWithBlueprint(['fields' => []]);
        $schema = $page->formSchema();

        $this->assertIsArray($schema);
        $this->assertEmpty($schema, 'Blueprint mit 0 Feldern sollte leeres Schema liefern.');
    }

    // ========================
    // Page::formSchema() — Edge Cases
    // ========================

    public function testFormSchemaSkipsHiddenFields(): void
    {
        $page = $this->createPageWithBlueprint([
            'fields' => [
                'visible'      => ['type' => 'text'],
                'hidden_field' => ['type' => 'text', 'hidden' => true],
            ],
        ]);

        $schema = $page->formSchema();

        $this->assertArrayHasKey('visible', $schema);
        $this->assertArrayNotHasKey('hidden_field', $schema, 'Versteckte Felder sollten im formSchema fehlen.');
    }

    public function testFormSchemaPreservesFieldProperties(): void
    {
        $page = $this->createPageWithBlueprint([
            'fields' => [
                'title' => [
                    'type'        => 'text',
                    'label'       => 'Seitentitel',
                    'required'    => true,
                    'placeholder' => 'Titel eingeben...',
                    'help'        => 'Dies ist der Haupttitel der Seite.',
                ],
            ],
        ]);

        $schema = $page->formSchema();

        $this->assertArrayHasKey('label', $schema['title']);
        $this->assertSame('Seitentitel', $schema['title']['label']);
        $this->assertTrue($schema['title']['required']);
        $this->assertArrayHasKey('placeholder', $schema['title']);
        $this->assertArrayHasKey('help', $schema['title']);
    }

    // ========================
    // Section field auto-label from humanized name
    // ========================

    public function testSectionFieldWithoutLabelGetsHumanizedName(): void
    {
        // When no label is provided, makeFieldDefinition() uses $this->humanize($name)
        // as fallback, so 'hero' becomes 'Hero'.
        $page = $this->createPageWithBlueprint([
            'fields' => [
                'hero' => ['type' => 'section'], // No label specified
            ],
        ]);

        $schema = $page->formSchema();

        $this->assertArrayHasKey('hero', $schema);
        // formSchema() returns 'type' => $field['input'], so we check 'type'
        $this->assertSame('section', $schema['hero']['type']);
        // Label is auto-generated via humanize() when not explicitly set
        $this->assertSame('Hero', $schema['hero']['label']);
    }
}
