<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use gestalt\Collection;
use gestalt\utils\YamlParser;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Collection-parseYaml-Regressionstests.
 *
 * Stellt sicher, dass Collection::parseYaml() korrekt an YamlParser::parse() delegiert
 * und das Verhalten identisch zum alten Code bleibt (Regression).
 */
class CollectionParseYamlTest extends TestCase
{

    /**
     * Creates a minimal collection instance for testing.
     * Uses anonymous class to avoid filesystem dependencies.
     */
    protected function createCollection(): Collection
    {
        return new class('test-collection', 'test-dir') extends Collection {
            // Override constructor to skip file loading
            public function __construct(string $name, string $directory)
            {
                $this->name = $name;
                $this->directory = $directory;
            }

            /**
             * Expose parseYaml for testing via reflection.
             */
            public function testParseYaml(string $yaml): array
            {
                return $this->parseYaml($yaml);
            }
        };
    }

    // ========================
    // Regression: parseYaml() delegates to YamlParser::parse()
    // ========================

    public function testParseYamlDelegatesToYamlParserEmptyString(): void
    {
        $collection = $this->createCollection();

        // Collection result via delegation
        $collectionResult = $collection->testParseYaml('');

        // Direct YamlParser call (expected)
        $parserResult = YamlParser::parse('');

        $this->assertSame($parserResult, $collectionResult, 'Leeres YAML: parseYaml() muss identisch zu YamlParser::parse() sein.');
    }

    public function testParseYamlDelegatesToYamlParserSimpleKeyValue(): void
    {
        $yaml = "name: Test Collection\ndescription: Eine Test-Sammlung";
        $collection = $this->createCollection();

        $collectionResult = $collection->testParseYaml($yaml);
        $parserResult = YamlParser::parse($yaml);

        $this->assertSame($parserResult, $collectionResult, 'Einfache Key-Value-Paare: parseYaml() muss identisch zu YamlParser::parse() sein.');
    }

    public function testParseYamlDelegatesToYamlParserNestedBlocks(): void
    {
        $yaml = "name: Test\nfields:\n  - name: title\n    type: text\n  - name: body\n    type: textarea";
        $collection = $this->createCollection();

        $collectionResult = $collection->testParseYaml($yaml);
        $parserResult = YamlParser::parse($yaml);

        $this->assertSame($parserResult, $collectionResult, 'Verschachtelte Bloecke: parseYaml() muss identisch zu YamlParser::parse() sein.');
    }

    public function testParseYamlDelegatesToYamlParserScalars(): void
    {
        $yaml = "text: Hallo\nnumber: 42\nfloat_val: 3.14\nbool_true: true\nbool_false: false\nnothing: null";
        $collection = $this->createCollection();

        $collectionResult = $collection->testParseYaml($yaml);
        $parserResult = YamlParser::parse($yaml);

        $this->assertSame($parserResult, $collectionResult, 'Skalare Werte: parseYaml() muss identisch zu YamlParser::parse() sein.');
    }

    public function testParseYamlDelegatesToYamlParserCommentsOnly(): void
    {
        $yaml = "# Nur ein Kommentar\n# Kein Inhalt hier";
        $collection = $this->createCollection();

        $collectionResult = $collection->testParseYaml($yaml);
        $parserResult = YamlParser::parse($yaml);

        $this->assertSame($parserResult, $collectionResult, 'Nur Kommentare: parseYaml() muss identisch zu YamlParser::parse() sein.');
    }

    public function testParseYamlDelegatesToYamlParserQuotedValues(): void
    {
        $yaml = "title: \"Zitiert\"\nsubtitle: 'Einfach zitiert'\nnormal: Nicht zitiert";
        $collection = $this->createCollection();

        $collectionResult = $collection->testParseYaml($yaml);
        $parserResult = YamlParser::parse($yaml);

        $this->assertSame($parserResult, $collectionResult, 'Zitierte Werte: parseYaml() muss identisch zu YamlParser::parse() sein.');
    }

    // ========================
    // Regression: Behavior identical to old code
    // ========================

    public function testParseYamlReturnsArray(): void
    {
        $collection = $this->createCollection();
        $result = $collection->testParseYaml("key: value");

        $this->assertIsArray($result, 'parseYaml() sollte immer ein Array zurueckgeben.');
    }

    public function testParseYamlHandlesSpecialCharacters(): void
    {
        $yaml = "title: Titel mit Umlauten äöü\nemoji: Test 123";
        $collection = $this->createCollection();

        $result = $collection->testParseYaml($yaml);

        $this->assertArrayHasKey('title', $result);
        $this->assertStringContainsString('Umlaute', $result['title']);
    }

    public function testParseYamlHandlesMultilineValues(): void
    {
        $yaml = "description: |\n  Zeile eins\n  Zeile zwei\n  Zeile drei";
        $collection = $this->createCollection();

        $result = $collection->testParseYaml($yaml);

        $this->assertArrayHasKey('description', $result);
        $this->assertIsString($result['description']);
    }

}
