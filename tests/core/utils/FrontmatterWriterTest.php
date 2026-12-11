<?php

declare(strict_types=1);

namespace gestalt\tests\core\utils;

use gestalt\utils\ContentReader;
use gestalt\utils\FrontmatterWriter;
use PHPUnit\Framework\TestCase;

/**
 * FORMAT-02 / Decision 0050 — the write half of the one grammar.
 *
 * `renderBlockFields()` emits classic YAML frontmatter from this task on:
 * every field except `content` into the `---` fence, the `content` value as
 * the Markdown body (sub-decision 5 — the body mapping lives in exactly two
 * places: this writer and ContentReader). The `===` writer is deleted here,
 * not kept in parallel (Zero-Debt); the frozen old reader for the migration
 * lives in FORMAT-03's converter.
 *
 * Acceptance criteria: 1 (shape), 2 (round-trip stability over the hostile
 * value set — property-pinned below), 3 (internal fields as underscore keys,
 * fence order stable and byte-pinned).
 */
final class FrontmatterWriterTest extends TestCase
{
    // ========================
    // Criterion 1 + 3: the shape, byte-pinned
    // ========================

    public function testTheFenceAndBodyShapeIsPinnedByteForByte(): void
    {
        $out = FrontmatterWriter::write([
            'title' => 'Proof',
            'tags' => 'a, b',
            '___id' => 'abc123',
            'content' => 'Body text.',
        ]);

        $this->assertSame(
            "---\ntitle: Proof\ntags: a, b\n___id: abc123\n---\nBody text.",
            $out,
            'fence order is the map order; internal fields emit as underscore keys; the content field is the body'
        );
    }

    public function testContentIsExtractedWhereverItSitsInTheMap(): void
    {
        $out = FrontmatterWriter::write(['content' => 'Body.', 'title' => 'T']);

        $this->assertSame("---\ntitle: T\n---\nBody.", $out, 'the content key leaves the fence — its position does not matter');
    }

    public function testAnEmptyFieldMapWritesAnEmptyFence(): void
    {
        $this->assertSame("---\n---\n", FrontmatterWriter::write([]));
    }

    public function testValuesAreWrittenTrimmedTheSemanticsTheReadAlwaysEnforced(): void
    {
        // The === grammar trimmed every value on read; the writer trims on
        // emit so the round trip is the same one it always was (criterion 2:
        // chomping preserves the current trim semantics).
        $out = FrontmatterWriter::write(['title' => '  padded  ']);

        $this->assertSame("---\ntitle: padded\n---\n", $out);
    }

    // ========================
    // Criterion 2: the hostile round trip
    // ========================

    /** @return array<string,string> values that must survive render → read unchanged */
    private function hostileValues(): array
    {
        return [
            'plain' => 'Hello World',
            'multi-line' => "Line one\nLine two",
            'interior blank' => "A\n\nB",
            'dash rule' => "Title\n---\nBody",
            'marker line' => "=== not a field\nbody",
            'double quotes' => 'He said "hi"',
            'backslash' => 'C:\\path\\to',
            'leading single quote' => "'Twas",
            'apostrophe inside' => "it's here",
            'numeric lookalike' => '007',
            'float lookalike' => '1.50',
            'exponent lookalike' => '1e3',
            'signed lookalike' => '+5',
            'bool lookalike' => 'true',
            'mixed-case bool' => 'True',
            'null lookalike' => 'null',
            'tilde lookalike' => '~',
            'colon space' => 'Foo: Bar',
            'comment lookalike' => 'Tag #1',
            'flow start' => '[{"id":"hero"}]',
            'dash start' => '- not a list',
            'anchor start' => '&anchor',
            'tag start' => '!tag',
            'empty' => '',
            'unicode' => 'Ünïcödé — 🚀',
            'crlf' => "A\r\nB",
            'json wire' => '[{"id":"hero"},{"id":"cta"}]',
            'comma list' => 'a, b',
        ];
    }

    public function testHostileFieldValuesRoundTrip(): void
    {
        foreach (self::hostileValues() as $label => $value) {
            $read = ContentReader::read(renderBlockFields(['title' => $value]));

            $this->assertSame($value, $read['title'] ?? null, "the round trip lost the value: {$label}");
        }
    }

    public function testHostileBodiesRoundTripAsTheContentField(): void
    {
        $bodies = [
            'rule and marker' => "Paragraph.\n\nSecond.\n---\nRule.\n=== marker\nQuote \"here\".",
            'unicode' => 'Ünïcödé — 🚀',
            'crlf' => "A\r\nB",
            'fence lookalike' => "Body.\n---\nnot a fence — it is after the closing one",
        ];

        foreach ($bodies as $label => $body) {
            $read = ContentReader::read(renderBlockFields(['title' => 'T', 'content' => $body]));

            $this->assertSame($body, $read['content'] ?? null, "the body did not survive the round trip: {$label}");
        }
    }

    public function testTheRenderedFileIsReadByTheUnifiedReader(): void
    {
        // The two halves of the grammar are one contract: what the writer
        // emits, the reader that replaced the three copies must read back.
        $fields = ['title' => 'Proof', 'description' => "Multi\nline", 'content' => 'Body.'];

        $this->assertSame($fields, ContentReader::read(renderBlockFields($fields)));
    }
}
