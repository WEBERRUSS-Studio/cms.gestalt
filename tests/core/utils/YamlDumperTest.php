<?php

declare(strict_types=1);

namespace gestalt\tests\core\utils;

use gestalt\utils\YamlParser;
use gestalt\tests\TestCase;

/**
 * YamlParser::dumpFields() — Serialisierung von Blueprint-Feldern.
 *
 * Kerninvariante: dump → parse muss die Eingabe identisch reproduzieren
 * (Roundtrip), sonst korrumpiert der Page-Blueprint-Editor _fields.yml.
 */
class YamlDumperTest extends TestCase
{
    private function assertRoundtrip(array $fields, string $message = ''): void
    {
        $yaml = YamlParser::dumpFields($fields);
        $parsed = YamlParser::parse($yaml);
        $this->assertSame($fields, $parsed['fields'] ?? null, $message ?: $yaml);
    }

    public function testSimpleFieldRoundtrip(): void
    {
        $this->assertRoundtrip([
            'title' => ['type' => 'text', 'required' => true],
            'body'  => ['type' => 'markdown', 'label' => 'Inhalt'],
        ]);
    }

    public function testLabelWithColonIsQuoted(): void
    {
        $fields = ['note' => ['type' => 'text', 'label' => 'Hinweis: wichtig']];
        $yaml = YamlParser::dumpFields($fields);
        $this->assertStringContainsString("'Hinweis: wichtig'", $yaml);
        $this->assertRoundtrip($fields);
    }

    public function testLabelWithSingleQuoteRoundtrips(): void
    {
        $this->assertRoundtrip([
            'q' => ['type' => 'text', 'label' => "it's a label"],
        ]);
    }

    public function testTypeLookalikeStringsStayStrings(): void
    {
        $this->assertRoundtrip([
            'flag' => ['type' => 'text', 'default' => 'true', 'placeholder' => '42'],
        ]);
    }

    public function testBooleansAndNumbers(): void
    {
        $this->assertRoundtrip([
            'count' => ['type' => 'number', 'required' => false, 'min' => 0, 'max' => 100],
        ]);
    }

    public function testSelectOptionsMapRoundtrip(): void
    {
        $this->assertRoundtrip([
            'status' => [
                'type' => 'select',
                'default' => 'draft',
                'options' => ['draft' => 'Entwurf', 'published' => 'Veröffentlicht'],
            ],
        ]);
    }

    public function testSequenceOptionsRoundtrip(): void
    {
        $this->assertRoundtrip([
            'tags' => ['type' => 'multiselect', 'options' => ['a', 'b', 'c']],
        ]);
    }

    public function testGermanUmlautsAndTypographicQuotes(): void
    {
        $this->assertRoundtrip([
            'headline' => ['type' => 'text', 'label' => 'Überschrift (englisch, z. B. „Depth requires space.“)'],
        ]);
    }

    public function testNewlinesAreFlattened(): void
    {
        $yaml = YamlParser::dumpFields([
            'x' => ['type' => 'text', 'label' => "zwei\nZeilen"],
        ]);
        $parsed = YamlParser::parse($yaml);
        $this->assertSame('zwei Zeilen', $parsed['fields']['x']['label']);
    }

    /**
     * A blueprint written through api/collections/update.php must nest under a
     * "blueprint:" key and keep both the field names and the option maps. The
     * endpoint used to emit the field properties without ever writing the field
     * name line, so eleven fields collapsed into three on the next read.
     */
    public function testDumpBlueprintNestsAndKeepsOptionMaps(): void
    {
        $fields = [
            'title' => ['type' => 'text', 'label' => 'Titel', 'required' => true],
            'status' => [
                'type' => 'select',
                'label' => 'Status',
                'options' => ['published' => 'Veröffentlicht', 'draft' => 'Entwurf'],
                'default' => 'published',
            ],
            'tags' => ['type' => 'tags', 'label' => 'Tags'],
        ];

        $yaml = YamlParser::dumpBlueprint($fields);
        $this->assertStringStartsWith("blueprint:\n", $yaml);

        $parsed = YamlParser::parse($yaml);
        $this->assertSame(['title', 'status', 'tags'], array_keys($parsed['blueprint']['fields']));
        $this->assertSame(
            ['published' => 'Veröffentlicht', 'draft' => 'Entwurf'],
            $parsed['blueprint']['fields']['status']['options'],
        );
        $this->assertTrue($parsed['blueprint']['fields']['title']['required']);
    }

    public function testRealLandingBlueprintRoundtrip(): void
    {
        $file = BASE_PATH . '/content/00.landing/_fields.yml';
        if (!is_file($file)) {
            $this->markTestSkipped('landing _fields.yml not present');
        }
        $original = YamlParser::parse((string) file_get_contents($file));
        $this->assertRoundtrip($original['fields']);
    }
}
