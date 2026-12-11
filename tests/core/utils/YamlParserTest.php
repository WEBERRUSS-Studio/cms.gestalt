<?php

declare(strict_types=1);

namespace gestalt\tests\core\utils;

use gestalt\utils\YamlParser;
use PHPUnit\Framework\TestCase;

/**
 * YamlParser-Tests.
 *
 * Testet die statischen Methoden parse(), parseBlock() und parseScalar()
 * des YAML-Parsers, der fuer Collection- und Page-Frontmatter verwendet wird.
 */
class YamlParserTest extends TestCase
{

    // ========================
    // parse() — Edge Cases
    // ========================

    public function testParseWithEmptyString(): void
    {
        $result = YamlParser::parse('');
        $this->assertIsArray($result);
        $this->assertEmpty($result, 'Leeres YAML sollte ein leeres Array liefern.');
    }

    public function testParseWithOnlyWhitespace(): void
    {
        $yaml = "   \n  \n   ";
        $result = YamlParser::parse($yaml);
        $this->assertIsArray($result);
        $this->assertEmpty($result, 'YAML mit nur Leerzeichen sollte ein leeres Array liefern.');
    }

    public function testParseWithOnlyComments(): void
    {
        $yaml = "# Dies ist ein Kommentar\n# Noch ein Kommentar";
        $result = YamlParser::parse($yaml);
        $this->assertIsArray($result);
        $this->assertEmpty($result, 'YAML mit nur Kommentaren sollte ein leeres Array liefern.');
    }

    public function testParseWithCommentsAndContent(): void
    {
        $yaml = "# Kommentar\nname: Test";
        $result = YamlParser::parse($yaml);
        $this->assertArrayHasKey('name', $result);
        $this->assertSame('Test', $result['name']);
    }

    // ========================
    // parse() — Simple Key-Value Pairs
    // ========================

    public function testParseSimpleKeyValuePairs(): void
    {
        $yaml = "title: Meine Seite\nslug: meine-seite";
        $result = YamlParser::parse($yaml);
        $this->assertArrayHasKey('title', $result);
        $this->assertArrayHasKey('slug', $result);
        $this->assertSame('Meine Seite', $result['title']);
        $this->assertSame('meine-seite', $result['slug']);
    }

    public function testParseKeyValueWithEmptyValue(): void
    {
        $yaml = "empty:\nfilled: Wert";
        $result = YamlParser::parse($yaml);
        $this->assertArrayHasKey('empty', $result);
        $this->assertSame([], $result['empty'], 'Leerwert sollte als leeres Array geparst werden.');
        $this->assertSame('Wert', $result['filled']);
    }

    // ========================
    // parse() — Scalars (Strings, Numbers, Booleans, Null)
    // ========================

    public function testParseScalarString(): void
    {
        $yaml = "text: Hallo Welt";
        $result = YamlParser::parse($yaml);
        $this->assertSame('Hallo Welt', $result['text']);
    }

    public function testParseScalarQuotedStrings(): void
    {
        // YamlParser entfernt umgebende Quotes und liefert den reinen String-Wert
        // Use double-quoted string so \n becomes an actual newline character
        $yaml = "single: 'ein Wert'\ndouble: \"noch ein Wert\"";
        $result = YamlParser::parse($yaml);
        $this->assertSame('ein Wert', $result['single'], 'Einfache Quotes sollten entfernt werden.');
        $this->assertSame('noch ein Wert', $result['double'], 'Doppelte Quotes sollten entfernt werden.');
    }

    public function testParseScalarIntegers(): void
    {
        $yaml = "count: 42\nnegative: -7";
        $result = YamlParser::parse($yaml);
        $this->assertSame(42, $result['count']);
        $this->assertIsInt($result['count'], 'Ganzzahl sollte als int geparst werden.');
        $this->assertSame(-7, $result['negative']);
    }

    public function testParseScalarFloats(): void
    {
        $yaml = "price: 19.99";
        $result = YamlParser::parse($yaml);
        $this->assertSame(19.99, $result['price']);
        $this->assertIsFloat($result['price'], 'Dezimalzahl sollte als float geparst werden.');
    }

    public function testParseScalarBooleans(): void
    {
        $yaml = "active: true\ndisabled: false";
        $result = YamlParser::parse($yaml);
        $this->assertTrue($result['active']);
        $this->assertFalse($result['disabled']);
    }

    public function testParseScalarNull(): void
    {
        $yaml = "empty_val: null\nwith_tilde: ~";
        $result = YamlParser::parse($yaml);
        $this->assertNull($result['empty_val']);
        $this->assertNull($result['with_tilde']);
    }

    // ========================
    // parse() — Nested Blocks
    // ========================

    public function testParseNestedMapping(): void
    {
        $yaml = "parent:\n  child: Wert\n  nested:\n    deep: Tief";
        $result = YamlParser::parse($yaml);
        $this->assertIsArray($result['parent']);
        $this->assertSame('Wert', $result['parent']['child']);
        $this->assertIsArray($result['parent']['nested']);
        $this->assertSame('Tief', $result['parent']['nested']['deep']);
    }

    public function testParseListItems(): void
    {
        $yaml = "- Item 1\n- Item 2\n- Item 3";
        $result = YamlParser::parse($yaml);
        $this->assertIsArray($result);
        $this->assertCount(3, $result);
        $this->assertSame('Item 1', $result[0]);
        $this->assertSame('Item 2', $result[1]);
        $this->assertSame('Item 3', $result[2]);
    }

    public function testParseMixedKeyValueAndList(): void
    {
        $yaml = "name: Liste\nitems:\n  - Erstes\n  - Zweites";
        $result = YamlParser::parse($yaml);
        $this->assertSame('Liste', $result['name']);
        $this->assertIsArray($result['items']);
        $this->assertCount(2, $result['items']);
        $this->assertSame('Erstes', $result['items'][0]);
    }

    // ========================
    // parse() — Special Characters in Values
    // ========================

    public function testParseValueWithColon(): void
    {
        $yaml = 'time: 12:30';
        $result = YamlParser::parse($yaml);
        // Der Parser splittet am ersten Doppelpunkt; Rest ist Wert
        $this->assertSame('12:30', $result['time']);
    }

    public function testParseValueWithHash(): void
    {
        $yaml = 'tag: #nicht-kommentar';
        $result = YamlParser::parse($yaml);
        // Wert nach dem Doppelpunkt wird als Scalar geparst
        $this->assertArrayHasKey('tag', $result);
    }

    public function testParseValueWithSpecialChars(): void
    {
        $yaml = "emoji: Hallo & Welt!";
        $result = YamlParser::parse($yaml);
        $this->assertSame('Hallo & Welt!', $result['emoji']);
    }

    // ========================
    // parse() — Blueprint-like Structures (Key-based, not list-based)
    // ========================
    // Note: YamlParser does not support multi-line list items with nested properties.
    // Blueprint fields should use key-value mapping format for reliable parsing.

    public function testParseBlueprintFieldsAsMapping(): void
    {
        // Fields defined as a mapping (key-value) are fully supported by YamlParser
        $yaml = "fields:\n  title:\n    type: text\n    label: Titel\n  body:\n    type: textarea";
        $result = YamlParser::parse($yaml);
        $this->assertArrayHasKey('fields', $result);
        $this->assertIsArray($result['fields']);
        $this->assertSame('text', $result['fields']['title']['type']);
        $this->assertSame('Titel', $result['fields']['title']['label']);
        $this->assertSame('textarea', $result['fields']['body']['type']);
    }

    public function testParseSectionFieldAsMapping(): void
    {
        // Section field type defined as a mapping entry
        $yaml = "fields:\n  _hero:\n    type: section\n    label: Hero-Bereich";
        $result = YamlParser::parse($yaml);
        $this->assertSame('section', $result['fields']['_hero']['type']);
        $this->assertSame('Hero-Bereich', $result['fields']['_hero']['label']);
    }

    public function testParseSectionFieldWithoutLabel(): void
    {
        // Section field without a label should have no 'label' key in parsed result
        $yaml = "fields:\n  _section1:\n    type: section";
        $result = YamlParser::parse($yaml);
        $this->assertSame('section', $result['fields']['_section1']['type']);
        $this->assertArrayNotHasKey('label', $result['fields']['_section1'], 'Section ohne Label sollte kein label-Feld haben.');
    }

    // ========================
    // parse() — Graceful Handling of Malformed YAML
    // ========================

    public function testParseWithInconsistentIndentation(): void
    {
        // Ungleichmaessige Einrueckung (3 statt 2 Spaces) wird als hoeheres Level behandelt
        $yaml = "parent:\n   child: Wert";
        $result = YamlParser::parse($yaml);
        $this->assertArrayHasKey('parent', $result);
    }

    public function testParseWithTrailingWhitespace(): void
    {
        $yaml = "key: value   \nanother: dat  ";
        $result = YamlParser::parse($yaml);
        $this->assertSame('value', $result['key']);
        $this->assertSame('dat', $result['another']);
    }

    // ========================
    // parse() — inline flow mappings
    // ========================

    public function testParseFlowMappingValue(): void
    {
        // The shape the shipped page blueprints use for structure sub-fields.
        $yaml = "fields:\n  nav_items:\n    label: { type: text, label: Titel }";
        $result = YamlParser::parse($yaml);
        $this->assertSame(
            ['type' => 'text', 'label' => 'Titel'],
            $result['fields']['nav_items']['label'],
            'A flow mapping value must parse into its entries, not stay a raw string.',
        );
    }

    public function testParseFlowMappingWithQuotedValueContainingSpecials(): void
    {
        // The real 02.about case: a quoted label holds a comma-free but
        // quote-heavy string; quoting must survive inside the flow.
        $yaml = "planned: { type: text, label: 'Status (leer oder \"geplant\")' }";
        $result = YamlParser::parse($yaml);
        $this->assertIsArray($result['planned']);
        $this->assertSame('text', $result['planned']['type']);
        $this->assertSame('Status (leer oder "geplant")', $result['planned']['label']);
    }

    public function testParseFlowMappingValueWithCommaInsideQuotes(): void
    {
        $yaml = "key: { type: text, label: 'a, b: c' }";
        $result = YamlParser::parse($yaml);
        $this->assertSame(['type' => 'text', 'label' => 'a, b: c'], $result['key']);
    }

    public function testParseNestedFlowMapping(): void
    {
        $yaml = "key: { outer: { inner: deep }, plain: true }";
        $result = YamlParser::parse($yaml);
        $this->assertSame(
            ['outer' => ['inner' => 'deep'], 'plain' => true],
            $result['key'],
            'Nested flow mappings must recurse; scalars keep the block-dialect rules.',
        );
    }

    public function testParseFlowMappingAsListItem(): void
    {
        $yaml = "items:\n  - { type: text }\n  - { type: number }";
        $result = YamlParser::parse($yaml);
        $this->assertSame([['type' => 'text'], ['type' => 'number']], $result['items']);
    }

    public function testParseEmptyFlowMapping(): void
    {
        $yaml = "key: {}";
        $result = YamlParser::parse($yaml);
        $this->assertSame([], $result['key'], 'An empty flow mapping is an empty array.');
    }

    public function testBraceLookalikesStayStrings(): void
    {
        // Graceful degradation: values that merely look like flow — or do not
        // balance — keep the raw-string behaviour the parser always had.
        $yaml = "url: http://x/{id}\nbroken: { type: text\ncode: '{ type: text }'";
        $result = YamlParser::parse($yaml);
        $this->assertSame('http://x/{id}', $result['url']);
        $this->assertSame('{ type: text', $result['broken']);
        $this->assertSame('{ type: text }', $result['code']);
    }

    public function testShippedLandingBlueprintStructureFieldsParse(): void
    {
        // The measured regression (QUALITY-52 sweep): the landing blueprint's
        // structure sub-fields lost their type and label to the raw-string
        // fallback, so the panel rendered placeholder-only text inputs.
        $file = BASE_PATH . '/content/00.landing/_fields.yml';
        $this->assertFileExists($file);
        $result = YamlParser::parse((string) file_get_contents($file));
        $nav = $result['fields']['nav_items'] ?? null;
        $this->assertIsArray($nav, 'nav_items must parse.');
        $this->assertSame('structure', $nav['type']);
        $this->assertSame(
            ['type' => 'text', 'label' => 'Label'],
            $nav['fields']['label'],
            'The flow-mapped sub-field must keep its declared type and label.',
        );
        $this->assertSame('URL', $nav['fields']['url']['label']);
    }

}
