<?php

declare(strict_types=1);

namespace gestalt\tests\core\utils;

use gestalt\utils\YamlParser;
use PHPUnit\Framework\TestCase;

/**
 * FORMAT-02 / Decision 0050 sub-decision 5 — the read half of the fence's
 * value grammar: YAML literal block scalars.
 *
 * Multi-line field values are written as literal block scalars with strip
 * chomping (|- — the format's values carry no trailing newline), so parse()
 * must read them back byte-faithful or the round trip the writer is pinned
 * by (FrontmatterWriterTest) cannot hold. Chomping: |- strips trailing
 * newlines, | clips to exactly one, |+ keeps every trailing blank. Block
 * content is raw text — never tokenized as YAML keys or lists.
 */
final class YamlParserBlockScalarTest extends TestCase
{
    public function testStripChompingReadsTheBlockVerbatim(): void
    {
        $data = YamlParser::parse("title: |-\n  Line one\n  Line two");

        $this->assertSame(['title' => "Line one\nLine two"], $data);
    }

    public function testClipChompingEndsTheBlockWithOneNewline(): void
    {
        $data = YamlParser::parse("title: |\n  Line one\n  Line two");

        $this->assertSame("Line one\nLine two\n", $data['title']);
    }

    public function testKeepChompingRetainsTrailingBlanks(): void
    {
        $data = YamlParser::parse("title: |+\n  Line one\n  Line two\n\n");

        $this->assertSame("Line one\nLine two\n\n", $data['title']);
    }

    public function testInteriorBlankLinesSurvive(): void
    {
        $data = YamlParser::parse("title: |-\n  A\n\n  B");

        $this->assertSame("A\n\nB", $data['title']);
    }

    public function testTrailingBlanksAreStrippedUnderStripChomping(): void
    {
        $data = YamlParser::parse("title: |-\n  A\n\n\nother: v");

        $this->assertSame('A', $data['title']);
        $this->assertSame('v', $data['other'], 'the line after the block resumes tokenizing');
    }

    public function testBlockIndentFollowsTheFirstContentLine(): void
    {
        $data = YamlParser::parse("title: |-\n    A\n      B\nother: v");

        $this->assertSame(
            "A\n  B",
            $data['title'],
            'the block indent strips from every line — a deeper line keeps its relative indent'
        );
        $this->assertSame('v', $data['other']);
    }

    public function testAnEmptyBlockReadsAsTheEmptyString(): void
    {
        $data = YamlParser::parse("title: |-\nother: v");

        $this->assertSame('', $data['title']);
        $this->assertSame('v', $data['other']);
    }

    public function testBlockContentIsRawTextNotRescannedYaml(): void
    {
        // The hostile round trip: content that looks like keys, lists or
        // fence lines stays content — it is never tokenized.
        $yaml = "desc: |-\n  key: not a key\n  - not a list\n  ---\n  === not a field\nother: v";
        $data = YamlParser::parse($yaml);

        $this->assertSame("key: not a key\n- not a list\n---\n=== not a field", $data['desc']);
        $this->assertSame('v', $data['other']);
    }

    public function testPlainParsingIsUnchangedByTheBlockSupport(): void
    {
        $data = YamlParser::parse("title: Plain\npublished: true\nyear: 2026\ntags:\n  - a\n  - b");

        $this->assertSame(
            ['title' => 'Plain', 'published' => true, 'year' => 2026, 'tags' => ['a', 'b']],
            $data,
            'the tokenizer change must not touch what the blueprint and config files read'
        );
    }
}
