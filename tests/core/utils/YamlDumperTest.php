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

    public function testRealHomeBlueprintRoundtrip(): void
    {
        $file = BASE_PATH . '/content/01.home/_fields.yml';
        if (!is_file($file)) {
            $this->markTestSkipped('home _fields.yml not present');
        }
        $original = YamlParser::parse((string) file_get_contents($file));
        $this->assertRoundtrip($original['fields']);
    }
}
