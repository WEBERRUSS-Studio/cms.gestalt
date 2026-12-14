<?php

declare(strict_types=1);

namespace gestalt\tests\core\utils;

use gestalt\utils\ContentReader;
use gestalt\utils\FrontmatterWriter;
use gestalt\utils\YamlParser;
use PHPUnit\Framework\TestCase;

/**
 * Parser hardening — round-trip properties (QUALITY-54, H2.1–H2.3).
 *
 * The property belongs to the writer↔reader pair (Decision 0050): what
 * FrontmatterWriter emits, ContentReader reads back field-for-field, and what
 * the config dumper emits, YamlParser reads back byte-faithfully. Markdown has
 * NO round-trip property — HTML is lossy — its property ("bounded and
 * defined") is carried by ParserAdversarialTest, not here.
 *
 * The generator is own, seeded code (the plan's rule: no fuzz package, no new
 * dependency). A seed is mandatory and printed on failure: a property test
 * that cannot say which draw broke it is a flake, not a signal.
 *
 * The value pool is the writer's own risk list read from the other side —
 * Unicode, newlines, CRLF, `:`, `#`, `---`, quotes, backslashes, bool-/
 * number-lookalikes, empty, whitespace-padded, leading YAML specials, `- `
 * prefixes, block-scalar indicators, a very long value — because those are the
 * shapes needsBlockScalar()/dumpScalar() quote, block or plain and the parser
 * must read back identically.
 */
final class ParserRoundTripPropertyTest extends TestCase
{
    /** The mandatory seed — printed with every failure. */
    private const SEED = 20261213;

    /** @var list<string> sane field names — keys are blueprint identifiers. */
    private const KEYS = [
        'title', 'slug', 'excerpt', 'author', 'tags', 'status', 'date',
        'custom_1', 'custom_field', '___id',
    ];

    /**
     * The adversarial value pool — the shapes the writers must survive and the
     * parser must read back. Every value is asserted post-trim: the writer's
     * documented trim semantics (Decision 0050 sub-decision 5).
     *
     * @var list<string>
     */
    private const VALUES = [
        'plain value',
        'Über Größe — 日本語 🎉',
        "line1\nline2\nline3",
        "a\r\nb",
        "trailing newline\n\n",
        'key: value with : colons',
        'a: b',
        'trailing:',
        '# heading',
        '#tag',
        'text # comment',
        'mid #text',
        '---',
        '---- not three',
        'she said "hi"',
        "it's",
        'both \'single\' and "double"',
        'back\\slash',
        'trailing backslash \\',
        'true',
        'false',
        'True',
        'FALSE',
        'null',
        '~',
        'yes',
        'no',
        'on',
        'off',
        '123',
        '007',
        '3.14',
        '-5',
        '+2',
        '1e5',
        '',
        '   ',
        '  padded  ',
        '&anchor',
        '*star',
        '!tag',
        '|pipe',
        '>gt',
        '%pct',
        '@at',
        '`tick',
        '{brace',
        '[bracket',
        '?question',
        '-dash',
        '~tilde',
        '- not a list',
        '|',
        '|-',
        '|+',
        '>',
        '>-',
        '**bold**',
        '[link](https://example.com)',
        '# comment line',
        'a value with a # hash mid-word',
    ];

    public function testFrontmatterRoundTripsThroughTheSeededGenerator(): void
    {
        mt_srand(self::SEED);
        $longValue = str_repeat('x', 10240);

        for ($draw = 0; $draw < 300; $draw++) {
            $fields = [];
            $fieldCount = 1 + mt_rand(0, 7);
            for ($i = 0; $i < $fieldCount; $i++) {
                $key = self::KEYS[mt_rand(0, count(self::KEYS) - 1)];
                $value = self::VALUES[mt_rand(0, count(self::VALUES) - 1)];
                if (mt_rand(0, 9) === 0) {
                    $value = $longValue; // a very long value rides along
                }
                // The writer trims on emit (Decision 0050 sub-decision 5) —
                // the property is over the trimmed value.
                $fields[$key] = trim($value);
            }
            $fields['content'] = trim(self::VALUES[mt_rand(0, count(self::VALUES) - 1)]
                . "\n\nbody paragraph " . mt_rand(1, 999));

            $seedMsg = 'seed ' . self::SEED . ', draw ' . $draw;
            $written = FrontmatterWriter::write($fields);
            $read = ContentReader::read($written);

            $this->assertSame($fields, $read, "the frontmatter round trip broke — $seedMsg\n"
                . "fields: " . json_encode($fields, JSON_UNESCAPED_UNICODE) . "\n"
                . "written:\n" . $written);
        }
    }

    public function testStableIdsSurviveSaveCycles(): void
    {
        mt_srand(self::SEED);

        for ($cycle = 0; $cycle < 5; $cycle++) {
            $fields = [
                '___id' => '7a1c9e2f4b8d4f6a9c3e5b7d1f2a4c6e',
                'title' => self::VALUES[mt_rand(0, count(self::VALUES) - 1)],
                'excerpt' => 'An excerpt with : colons and # hashes',
                'content' => "Body of cycle $cycle\nwith a second line",
            ];
            $fields = $this->normalizeForWrite($fields);

            $read = ContentReader::read(FrontmatterWriter::write($fields));
            $this->assertSame($fields['___id'], $read['___id'] ?? null,
                'the stable id did not survive cycle ' . $cycle);
            $this->assertSame($fields, $read, 'a save cycle drifted — cycle ' . $cycle);

            // The next cycle writes from what was read — the map is the file.
            $fields = $read;
        }
    }

    public function testConfigShapesRoundTripByteFaithfully(): void
    {
        mt_srand(self::SEED);

        $configs = [
            ['name' => 'journal', 'softDeletes' => true, 'revisions' => false],
            [
                'name' => 'workshop',
                'blueprint' => ['fields' => [
                    'title' => ['type' => 'text', 'label' => 'Title', 'required' => true],
                    'status' => ['type' => 'select', 'options' => [
                        'published' => 'Published', 'draft' => 'Draft',
                    ]],
                ]],
            ],
            ['tags' => ['alpha', 'beta', 'gamma'], 'nested' => ['deep' => ['deeper' => ['x' => 1]]]],
            ['empty_map' => [], 'empty_list' => [], 'empty_str' => ''],
            ['num' => 42, 'float' => 3.5, 'quoted' => 'a: b # c', 'unicode' => 'Über — 日本語'],
            ['long' => str_repeat('L', 5000), 'list_of_numbers' => [1, 2, 3]],
        ];

        foreach ($configs as $i => $config) {
            $dumped = YamlParser::dumpConfig($config);
            $read = YamlParser::parse($dumped);
            $this->assertSame($config, $read,
                'the config round trip broke — draw ' . $i . "\ndumped:\n" . $dumped);
        }
    }

    public function testConfigValuesWithNewlinesCarryTheDocumentedSubstitution(): void
    {
        // The documented limit: newlines cannot be represented in this
        // line-based dialect — each becomes a space. Pinned so the limit stays
        // a limit, not a surprise (the rule, not a hand-computed string).
        $config = ['bio' => "line1\nline2\r\nline3"];
        $read = YamlParser::parse(YamlParser::dumpConfig($config));
        $this->assertSame(
            str_replace(["\r", "\n"], ' ', $config['bio']),
            $read['bio'] ?? null,
            'the newline substitution drifted from the documented limit'
        );
    }

    /**
     * The writer's contract: every value a string, `content` the body. The
     * generator draws from the same pool, so a draw is normalized the way the
     * product's field maps arrive (Decision 0050 sub-decision 2).
     *
     * @param array<string, string> $fields
     * @return array<string, string>
     */
    private function normalizeForWrite(array $fields): array
    {
        $out = [];
        foreach ($fields as $key => $value) {
            $out[$key] = (string) $value;
        }
        return $out;
    }
}
