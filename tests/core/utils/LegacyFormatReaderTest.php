<?php

declare(strict_types=1);

namespace gestalt\tests\core\utils;

use gestalt\utils\ContentReader;
use gestalt\utils\LegacyFormatReader;
use PHPUnit\Framework\TestCase;

/**
 * FORMAT-03 — the frozen `===` reader (Decision 0050, plan § 4).
 *
 * The migration converter carries the frozen old-format reader. FORMAT-04
 * made this class the `===` grammar's only home: the runtime reader's
 * fallback branch is gone (a `===` file reads as no fields — pinned in
 * ContentReaderTest), so this read is no longer a mirror of anything and
 * carries the grammar verbatim on its own. It is migration debt by design,
 * deleted once no installation can hold old content; the scanner test
 * tests/core/ContentGrammarScannerTest.php pins that no second copy exists.
 *
 * The claim pinned here: the frozen read answers the fixture set exactly —
 * trimmed values, multi-line values, the no-fields shapes.
 */
final class LegacyFormatReaderTest extends TestCase
{
    /** @return array<string,string> the fixture set and what the frozen grammar answers */
    private function fixtures(): array
    {
        return [
            'basic' => [
                "=== title\nHello World\n\n=== content\nBody text.\n\n",
                ['title' => 'Hello World', 'content' => 'Body text.'],
            ],
            'multi-line value' => [
                "=== notes\nFirst line\nSecond line\n\n=== title\nT\n\n",
                ['notes' => "First line\nSecond line", 'title' => 'T'],
            ],
            'empty value' => [
                "=== title\n\n=== content\nBody.\n\n",
                ['title' => '', 'content' => 'Body.'],
            ],
            'padded value' => [
                "=== title\n   Padded   \n\n",
                ['title' => 'Padded'],
            ],
            'marker inside' => [
                "=== title\nHostile\n\n=== content\nBody.\n\n=== marker\nQuote.\n\n",
                ['title' => 'Hostile', 'content' => 'Body.', 'marker' => 'Quote.'],
            ],
            'pure markdown' => [
                "Just a paragraph, no fields at all.\n",
                [],
            ],
            'empty file' => [
                '',
                [],
            ],
            'multi-word header' => [
                "=== my field\nNot a field by the grammar\n\n=== title\nT\n\n",
                ['title' => 'T'],
            ],
        ];
    }

    public function testTheFrozenReadAnswersTheFixtureSet(): void
    {
        foreach ($this->fixtures() as $label => [$raw, $expected]) {
            $this->assertSame(
                $expected,
                LegacyFormatReader::read($raw),
                "the frozen grammar's answer changed: {$label}"
            );
        }
    }

    public function testTheRuntimeReaderNoLongerMirrorsTheFrozenRead(): void
    {
        // The other side of the hard cut: the frozen read still answers, the
        // runtime reader does not. Both halves are pins — if the fallback
        // branch ever returns, the ContentReaderTest side turns red first.
        foreach ($this->fixtures() as $label => [$raw, $expected]) {
            $this->assertSame(
                [],
                ContentReader::read($raw),
                "the runtime reader answers the frozen grammar again: {$label}"
            );
        }
    }

    public function testBlockFieldsReadAsTrimmedWireStrings(): void
    {
        $fields = LegacyFormatReader::read("=== title\nHello World\n\n=== content\nBody text.\n\n");

        $this->assertSame(['title' => 'Hello World', 'content' => 'Body text.'], $fields);
    }

    public function testAnEmptyFileReadsAsNoFields(): void
    {
        $this->assertSame([], LegacyFormatReader::read(''));
    }

    public function testAPureMarkdownFileReadsAsNoFields(): void
    {
        // The old grammar required `=== field` headers — a file without them
        // carried no fields (the removed last-resort branch is FORMAT-01's,
        // gone for good). The frozen read keeps exactly that.
        $this->assertSame([], LegacyFormatReader::read("Just prose.\n\nMore prose.\n"));
    }

    public function testAMultiWordFieldHeaderIsNotAField(): void
    {
        // `(\w+)` — the grammar never matched multi-word names; the frozen
        // reader carries the same limitation (pinned, not discovered).
        $fields = LegacyFormatReader::read("=== my field\nvalue\n\n=== title\nT\n\n");

        $this->assertSame(['title' => 'T'], $fields);
    }
}
