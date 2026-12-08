<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use gestalt\Blueprint;
use gestalt\Str;
use PHPUnit\Framework\TestCase;

/**
 * Blueprint-Tests.
 *
 * Testet die FIELD_TYPES-Definition (insbesondere 'section'), parse(), formSchema()
 * und validate()/sanitizeEntryData() der Blueprint-Klasse.
 */
class BlueprintTest extends TestCase
{

    // ========================
    // Constructor and Empty Blueprint
    // ========================

    public function testConstructorWithEmptyConfig(): void
    {
        $bp = new Blueprint();
        $schema = $bp->formSchema();
        $this->assertIsArray($schema);
        $this->assertEmpty($schema, 'Leeres Blueprint sollte kein Formularschema haben.');
    }

    public function testConstructorWithFieldsConfig(): void
    {
        $config = [
            'fields' => [
                'title' => ['type' => 'text'],
                'body'  => ['type' => 'textarea'],
            ],
        ];
        $bp = new Blueprint($config);
        $schema = $bp->formSchema();
        $this->assertArrayHasKey('title', $schema);
        $this->assertArrayHasKey('body', $schema);
    }

    // ========================
    // parse() — Field Parsing
    // ========================

    public function testParseTextFields(): void
    {
        $config = [
            'fields' => [
                'title'    => ['type' => 'text', 'label' => 'Titel'],
                'subtitle' => ['type' => 'textarea', 'label' => 'Untertitel'],
            ],
        ];
        $bp = new Blueprint();
        $bp->parse($config);
        $schema = $bp->formSchema();

        $this->assertSame('text', $schema['title']['type']);
        $this->assertSame('Titel', $schema['title']['label']);
        $this->assertSame('textarea', $schema['subtitle']['type']);
    }

    public function testParseNumberField(): void
    {
        $config = [
            'fields' => [
                'count' => ['type' => 'number', 'min' => 0, 'max' => 100],
            ],
        ];
        $bp = new Blueprint();
        $bp->parse($config);
        $schema = $bp->formSchema();

        $this->assertSame('number', $schema['count']['type']);
        $this->assertSame(0, $schema['count']['min']);
        $this->assertSame(100, $schema['count']['max']);
    }

    public function testParseSelectFieldWithOptions(): void
    {
        $config = [
            'fields' => [
                'status' => [
                    'type'    => 'select',
                    'options' => ['draft' => 'Entwurf', 'published' => 'Veroffentlicht'],
                ],
            ],
        ];
        $bp = new Blueprint();
        $bp->parse($config);
        $schema = $bp->formSchema();

        $this->assertSame('select', $schema['status']['type']);
        $this->assertArrayHasKey('options', $schema['status']);
    }

    public function testParseCheckboxField(): void
    {
        $config = [
            'fields' => [
                'active' => ['type' => 'checkbox'],
            ],
        ];
        $bp = new Blueprint();
        $bp->parse($config);
        $schema = $bp->formSchema();

        $this->assertSame('checkbox', $schema['active']['type']);
    }

    // ========================
    // Section Field Type
    // ========================

    public function testSectionFieldTypeExists(): void
    {
        $config = [
            'fields' => [
                '_hero' => ['type' => 'section', 'label' => 'Hero-Bereich'],
            ],
        ];
        $bp = new Blueprint();
        $bp->parse($config);

        // Section-Felder werden im Formularschema nicht gerendert (Gruppierung nur)
        $schema = $bp->formSchema();
        // Das section-Feld sollte existieren, aber input 'section' haben
        $this->assertArrayHasKey('_hero', $schema);
        $this->assertSame('section', $schema['_hero']['type']);
    }

    public function testSectionFieldWithoutLabel(): void
    {
        $config = [
            'fields' => [
                '_section1' => ['type' => 'section'],
            ],
        ];
        $bp = new Blueprint();
        $bp->parse($config);
        $schema = $bp->formSchema();

        // Section ohne Label sollte default null haben
        $this->assertArrayHasKey('_section1', $schema);
        $this->assertSame(null, $schema['_section1']['default']);
    }

    public function testBlueprintWithMixedFieldTypesIncludingSection(): void
    {
        $config = [
            'fields' => [
                '_hero'      => ['type' => 'section', 'label' => 'Hero'],
                'hero_title' => ['type' => 'text', 'label' => 'Hero-Titel'],
                '_content'   => ['type' => 'section', 'label' => 'Inhalt'],
                'body'       => ['type' => 'textarea', 'label' => 'Text'],
            ],
        ];
        $bp = new Blueprint();
        $bp->parse($config);
        $schema = $bp->formSchema();

        $this->assertCount(4, $schema);
        $this->assertSame('section', $schema['_hero']['type']);
        $this->assertSame('text', $schema['hero_title']['type']);
        $this->assertSame('section', $schema['_content']['type']);
        $this->assertSame('textarea', $schema['body']['type']);
    }

    // ========================
    // formSchema() — Edge Cases
    // ========================

    public function testFormSchemaSkipsHiddenFields(): void
    {
        $config = [
            'fields' => [
                'visible'      => ['type' => 'text'],
                'hidden_field' => ['type' => 'text', 'hidden' => true],
            ],
        ];
        $bp = new Blueprint();
        $bp->parse($config);
        $schema = $bp->formSchema();

        $this->assertArrayHasKey('visible', $schema);
        $this->assertArrayNotHasKey('hidden_field', $schema, 'Versteckte Felder sollten im Formularschema fehlen.');
    }

    public function testFormSchemaWithZeroFields(): void
    {
        $config = ['fields' => []];
        $bp = new Blueprint();
        $bp->parse($config);
        $schema = $bp->formSchema();

        $this->assertIsArray($schema);
        $this->assertEmpty($schema, 'Blueprint mit 0 Feldern sollte leeres Schema liefern.');
    }

    public function testFormSchemaContainsAllDefinedProperties(): void
    {
        $config = [
            'fields' => [
                'title' => [
                    'type'        => 'text',
                    'label'       => 'Titel',
                    'required'    => true,
                    'placeholder' => 'Gib einen Titel ein',
                    'help'        => 'Dies ist der Seitentitel.',
                ],
            ],
        ];
        $bp = new Blueprint();
        $bp->parse($config);
        $schema = $bp->formSchema();

        $this->assertArrayHasKey('type', $schema['title']);
        $this->assertArrayHasKey('label', $schema['title']);
        $this->assertArrayHasKey('name', $schema['title']);
        $this->assertArrayHasKey('required', $schema['title']);
        $this->assertArrayHasKey('placeholder', $schema['title']);
        $this->assertArrayHasKey('help', $schema['title']);
    }

    // ========================
    // validate() — Basic Validation
    // ========================

    public function testValidateWithValidData(): void
    {
        // validate() returns ['valid' => bool, 'errors' => array]
        $config = [
            'fields' => [
                'title' => ['type' => 'text'],
            ],
        ];
        $bp = new Blueprint();
        $bp->parse($config);

        $result = $bp->validate(['title' => 'Ein gueltiger Titel']);
        $this->assertIsArray($result);
        $this->assertArrayHasKey('valid', $result);
        $this->assertArrayHasKey('errors', $result);
        $this->assertTrue($result['valid'], 'Gueltige Daten sollten als valide markiert sein.');
        $this->assertEmpty($result['errors'], 'Gueltige Daten sollten keine Validierungsfehler liefern.');
    }

    public function testValidateRequiredFieldMissing(): void
    {
        // validate() returns ['valid' => bool, 'errors' => array]
        $config = [
            'fields' => [
                'title' => ['type' => 'text', 'required' => true],
            ],
        ];
        $bp = new Blueprint();
        $bp->parse($config);

        $result = $bp->validate([]);
        $this->assertIsArray($result);
        $this->assertFalse($result['valid'], 'Fehlendes Pflichtfeld sollte als nicht-valide markiert sein.');
        $this->assertNotEmpty($result['errors'], 'Fehlendes Pflichtfeld sollte einen Validierungsfehler liefern.');
    }

    public function testValidateMaxLengthExceeded(): void
    {
        // validate() returns ['valid' => bool, 'errors' => array]
        $config = [
            'fields' => [
                'title' => ['type' => 'text', 'maxlength' => 10],
            ],
        ];
        $bp = new Blueprint();
        $bp->parse($config);

        $result = $bp->validate(['title' => 'Dieser Text ist viel zu lang']);
        $this->assertIsArray($result);
        $this->assertFalse($result['valid'], 'Maximale Laenge ueberschritten sollte als nicht-valide markiert sein.');
        $this->assertNotEmpty($result['errors'], 'Maximale Laenge ueberschritten sollte einen Validierungsfehler liefern.');
    }

    // ========================
    // sanitizeEntryData() — Basic Sanitization
    // ========================

    public function testSanitizeEntryDataStoresMarkdownAsTyped(): void
    {
        // Decision 0035: a markdown field is Markdown — stored as typed, and
        // the renderer (Str::markdown) is the single place that decides what
        // becomes markup, by escaping. The former contract (Sanitizer::html()
        // strips dangerous tags on write) is gone: this test used to assert
        // the rewrite, which was a lossy pass-through for markup the renderer
        // escapes anyway. ContentFieldIsMarkdownTest pins the full round trip.
        $config = [
            'fields' => [
                'body' => ['type' => 'markdown'],
            ],
        ];
        $bp = new Blueprint();
        $bp->parse($config);

        $data = $bp->sanitizeEntryData(['body' => '<script>alert("xss")</script>Test']);
        $this->assertSame('<script>alert("xss")</script>Test', $data['body']);
        // Inert at render: the probe never becomes live markup.
        $this->assertStringNotContainsString('<script>', Str::markdown($data['body']));
    }

    public function testSanitizeEntryDataKeepsDefinedFields(): void
    {
        // sanitizeEntryData() keeps all fields, sanitizing unknown ones generically
        $config = [
            'fields' => [
                'title' => ['type' => 'text'],
                'body'  => ['type' => 'textarea'],
            ],
        ];
        $bp = new Blueprint();
        $bp->parse($config);

        $data = $bp->sanitizeEntryData([
            'title' => 'Titel',
            'body'  => 'Korper',
            'extra' => 'Generisch saniert',
        ]);
        $this->assertArrayHasKey('title', $data);
        $this->assertArrayHasKey('body', $data);
        // Extra fields are kept and generically sanitized, not stripped
        $this->assertArrayHasKey('extra', $data);
        $this->assertSame('Generisch saniert', $data['extra']);
    }

    // ========================
    // Simple Field Name Lists (Backward Compat)
    // ========================

    public function testParseSimpleFieldNames(): void
    {
        $config = [
            'fields' => ['title', 'body', 'slug'],
        ];
        $bp = new Blueprint();
        $bp->parse($config);
        $schema = $bp->formSchema();

        $this->assertArrayHasKey('title', $schema);
        $this->assertArrayHasKey('body', $schema);
        $this->assertArrayHasKey('slug', $schema);
        $this->assertSame('text', $schema['title']['type'], 'Einfache Feldnamen sollten default text-Typ haben.');
    }

}
