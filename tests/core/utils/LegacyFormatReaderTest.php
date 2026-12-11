<?php

declare(strict_types=1);

namespace gestalt\tests\core\utils;

use gestalt\utils\ContentReader;
use gestalt\utils\LegacyFormatReader;
use PHPUnit\Framework\TestCase;

/**
 * FORMAT-03 — the frozen `===` reader (Decision 0050, plan § 4).
 *
 * The migration converter carries the frozen old-format reader: during the
 * stack phase ContentReader::read() falls back to the `===` grammar, and the
 * converter reads the same grammar — one copy, the reader's fallback
 * delegating to this class. After FORMAT-04 removes the fallback branch this
 * reader is the only copy of the `===` grammar left in the tree (the tripwire
 * pins that); it is migration debt by design, deleted once no installation
 * can hold old content.
 *
 * The claim pinned here: the frozen read IS the stack-phase fallback read —
 * byte-identical results on the fixture set, grammar and semantics verbatim.
 */
final class LegacyFormatReaderTest extends TestCase
{
    /** @return array<string,string> shapes the fallback has to agree on */
    private function fixtures(): array
    {
        return [
            'basic' => "=== title\nHello World\n\n=== content\nBody text.\n\n",
            'multi-line value' => "=== notes\nFirst line\nSecond line\n\n=== title\nT\n\n",
            'empty value' => "=== title\n\n=== content\nBody.\n\n",
            'padded value' => "=== title\n   Padded   \n\n",
            'marker inside' => "=== title\nHostile\n\n=== content\nBody.\n\n=== marker\nQuote.\n\n",
            'pure markdown' => "Just a paragraph, no fields at all.\n",
            'empty file' => '',
            'multi-word header' => "=== my field\nNot a field by the grammar\n\n=== title\nT\n\n",
        ];
    }

    public function testTheFrozenReadAgreesWithTheStackPhaseFallback(): void
    {
        foreach ($this->fixtures() as $label => $raw) {
            $this->assertSame(
                ContentReader::read($raw),
                LegacyFormatReader::read($raw),
                "the frozen read diverged from the stack-phase fallback: {$label}"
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
