<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use gestalt\Blueprint;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the sub-field schema of a structure field (task E31).
 *
 * Measured in the running panel: both structure fields of the globals
 * collection `contact` (social_items, legal_items) arrived at the form as
 * data-structure-fields="[]" with zero blocks - the blueprint declared
 * `fields: {label: …, url: …}`, makeFieldDefinition() dropped the key, and
 * formSchema() had no structure branch. The panel iterates
 * structureFields.forEach(), so the payload must be a JSON LIST of objects
 * carrying name/type/label; an associative array would encode as an object
 * and the loop would never run.
 */
class BlueprintStructureSchemaTest extends TestCase
{
    private function blueprintWith(array $fields): Blueprint
    {
        $bp = new Blueprint();
        $bp->parse(['fields' => $fields]);
        return $bp;
    }

    /**
     * @return array<string,array>
     */
    private function schemaFor(array $fields, string $name): array
    {
        $schema = $this->blueprintWith($fields)->formSchema();
        $this->assertArrayHasKey($name, $schema);
        return $schema[$name];
    }

    // ========================
    // sub-fields survive the field definition
    // ========================

    public function testDeclaredSubFieldsSurviveFieldDefinition(): void
    {
        $bp = $this->blueprintWith([
            'social_items' => [
                'type' => 'structure',
                'label' => 'Social Media',
                'fields' => [
                    'label' => ['type' => 'text', 'label' => 'Label'],
                    'url' => ['type' => 'url', 'label' => 'Link'],
                ],
            ],
        ]);

        $field = $bp->fields()['social_items'];
        $this->assertArrayHasKey('fields', $field, 'sub-fields must survive makeFieldDefinition()');
        $this->assertSame(['label', 'url'], array_keys($field['fields']));
    }

    // ========================
    // formSchema delivers them, as a list
    // ========================

    public function testFormSchemaCarriesSubFieldsForStructure(): void
    {
        $schema = $this->schemaFor([
            'social_items' => [
                'type' => 'structure',
                'fields' => [
                    'label' => ['type' => 'text', 'label' => 'Label'],
                    'url' => ['type' => 'url', 'label' => 'Link'],
                ],
            ],
        ], 'social_items');

        $this->assertArrayHasKey('fields', $schema, 'formSchema must deliver the sub-fields');
        $this->assertIsArray($schema['fields']);
        $this->assertCount(2, $schema['fields']);
    }

    public function testSubFieldSchemaIsAListAndNotAnObject(): void
    {
        $schema = $this->schemaFor([
            'social_items' => [
                'type' => 'structure',
                'fields' => [
                    'label' => ['type' => 'text'],
                    'url' => ['type' => 'url'],
                ],
            ],
        ], 'social_items');

        // json_encode turns an associative array into an object; the panel's
        // forEach would then never run. A list encodes as an array.
        $json = json_encode($schema['fields']);
        $this->assertStringStartsWith('[', $json, 'sub-fields must encode as a JSON list');
        $decoded = json_decode($json, true);
        $this->assertSame([0, 1], array_keys($decoded));
    }

    public function testEverySubFieldCarriesNameTypeAndLabel(): void
    {
        $schema = $this->schemaFor([
            'social_items' => [
                'type' => 'structure',
                'fields' => [
                    'label' => ['type' => 'text', 'label' => 'Label'],
                    'url' => ['type' => 'url', 'label' => 'Link'],
                ],
            ],
        ], 'social_items');

        foreach ($schema['fields'] as $entry) {
            foreach (['name', 'type', 'label', 'fieldType', 'required', 'default'] as $key) {
                $this->assertArrayHasKey($key, $entry);
            }
        }
        $this->assertSame('label', $schema['fields'][0]['name']);
        $this->assertSame('url', $schema['fields'][1]['name']);
        $this->assertSame('url', $schema['fields'][1]['type']);
        $this->assertSame('Link', $schema['fields'][1]['label']);
    }

    // ========================
    // non-structure fields are untouched
    // ========================

    public function testPlainFieldsGetNoFieldsKey(): void
    {
        $schema = $this->schemaFor([
            'phone' => ['type' => 'text', 'label' => 'Phone'],
        ], 'phone');

        $this->assertArrayNotHasKey('fields', $schema, 'a text field must not grow a sub-field key');
    }

    public function testStructureWithoutDeclaredSubFieldsYieldsEmptyList(): void
    {
        $schema = $this->schemaFor([
            'legal_items' => ['type' => 'structure'],
        ], 'legal_items');

        $this->assertSame([], $schema['fields']);
        $this->assertSame('[]', json_encode($schema['fields']));
    }

    // ========================
    // shorthand and select sub-fields
    // ========================

    public function testBareTypeShorthandIsNormalised(): void
    {
        $schema = $this->schemaFor([
            'items' => [
                'type' => 'structure',
                'fields' => [
                    'title' => 'text',
                ],
            ],
        ], 'items');

        $this->assertCount(1, $schema['fields']);
        $this->assertSame('title', $schema['fields'][0]['name']);
        $this->assertSame('text', $schema['fields'][0]['type']);
        // A label is derived from the name when none is declared.
        $this->assertSame('Title', $schema['fields'][0]['label']);
    }

    public function testSelectSubFieldsCarryOptions(): void
    {
        $schema = $this->schemaFor([
            'items' => [
                'type' => 'structure',
                'fields' => [
                    'kind' => [
                        'type' => 'select',
                        'label' => 'Kind',
                        'options' => ['a' => 'Alpha', 'b' => 'Beta'],
                    ],
                ],
            ],
        ], 'items');

        $this->assertArrayHasKey('options', $schema['fields'][0]);
        $this->assertCount(2, $schema['fields'][0]['options']);
    }
}
