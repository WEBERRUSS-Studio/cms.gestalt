<?php

declare(strict_types=1);

namespace gestalt\tests\core\utils;

use gestalt\utils\ContentReader;
use PHPUnit\Framework\TestCase;

/**
 * FORMAT-01 / Decision 0050 — the one grammar that reads a content file.
 *
 * A content file is YAML frontmatter: fields in a `---` fence at byte 0, the
 * Markdown body after the closing fence, the body mapped to the `content`
 * field when the fence carries none. FORMAT-04 made it the only shape the
 * runtime reads: the `===` fallback left the reader, a file without the fence
 * at byte 0 carries no fields (un-migrated content between pull and migrate
 * is unreadable by design — the window is one command wide, FORMAT-06).
 *
 * The acceptance criteria map onto this file like so:
 * - criterion 1 (fence fields + body → content): the frontmatter tests;
 * - criterion 2 (`===` byte-identical during the stack): superseded by the
 *   hard-cut pins — the block format reads as no fields (the frozen reader
 *   keeps the grammar for the migration, LegacyFormatReaderTest);
 * - criterion 3 (no body garbage): the marker-in-body test (the Content-level
 *   pin lives in tests/modules/content/ContentFrontmatterBodyDefectTest.php);
 * - criterion 4 (hostile content): the fidelity tests — bodies with `---`,
 *   `===` at line start, quotes, unicode, CRLF; the fence at byte 0 only;
 * - criterion 5 (one grammar): tests/core/ContentGrammarScannerTest.php;
 * - criterion 6 (internal fields): the ___id / ___i18n_hashes test.
 */
final class ContentReaderTest extends TestCase
{
    // ========================
    // Criterion 1: frontmatter + body
    // ========================

    public function testFrontmatterFieldsAndBodyMapToTheFieldMap(): void
    {
        $fields = ContentReader::read("---\nTitle: My Title\npublished: true\nyear: 2026\n---\n\nBody text.\n");

        $this->assertSame('My Title', $fields['title'], 'names are lowercased on read (sub-decision 4)');
        $this->assertSame('true', $fields['published'], 'YAML booleans read back as their YAML spelling, not "1"');
        $this->assertSame('2026', $fields['year'], 'numbers read back as the wire string');
        $this->assertSame('Body text.', $fields['content'], 'the body is the content field when the fence carries none');
    }

    public function testFenceContentKeyWinsAndTheBodyIsDropped(): void
    {
        $fields = ContentReader::read("---\ntitle: T\ncontent: fenced\n---\n\nBody text.\n");

        $this->assertSame('fenced', $fields['content']);
    }

    public function testFenceOnlyFileCarriesNoContentField(): void
    {
        $fields = ContentReader::read("---\ntitle: T\n---\n");

        $this->assertSame(['title' => 'T'], $fields, 'an empty body is not an empty content field');
    }

    public function testEmptyFenceStillMapsTheBody(): void
    {
        $fields = ContentReader::read("---\n---\n\nBody.\n");

        $this->assertSame(['content' => 'Body.'], $fields);
    }

    // ========================
    // FORMAT-04: the hard cut — the `===` shape left the runtime
    // ========================

    public function testABlockFileReadsAsNoFieldsAfterTheCut(): void
    {
        // The fixture and the expected map are what the stack-phase fallback
        // used to read (pinned by FORMAT-01, FORMAT-04 supersedes): padded
        // values, an empty block, a multi-line value, a marker whose name
        // carries spaces — and a dash line inside a value. After the cut none
        // of it reads: no fence at byte 0 means no fields.
        $raw = "=== title\n  Padded  \n=== empty\n\n=== multi\nA\nB\n\n=== spaced name ignored\nx\n=== note\nsee --- below\n";

        $this->assertSame([], ContentReader::read($raw));
    }

    public function testTheMergeReadSeamIsGone(): void
    {
        // The seam was the format-era alias onto the reader. With the format
        // gone, the alias goes with it (Zero-Debt): the call sites read
        // through ContentReader::read() directly — no second name for the
        // grammar to hide behind.
        $this->assertFalse(function_exists('parseBlockFields'), 'the format-era alias is back');
    }

    // ========================
    // Criterion 3: no body garbage (reader level)
    // ========================

    public function testBodyStartingWithAMarkerIsContentNotAGrammar(): void
    {
        $fields = ContentReader::read("---\ntitle: T\n---\n\n=== not a field\nbody line\n");

        $this->assertSame('T', $fields['title']);
        $this->assertSame("=== not a field\nbody line", $fields['content']);
        $this->assertArrayNotHasKey('not a field', $fields, 'the body after the fence is never re-scanned');
    }

    // ========================
    // Criterion 4: hostile-content fidelity
    // ========================

    public function testHostileBodySurvivesIntact(): void
    {
        $body = "Line with --- horizontal rule.\n\n=== not a field\n\n\"quoted\" — Ünïcödé — 🚀\nfinal line";
        $fields = ContentReader::read("---\ntitle: T\n---\n\n" . $body . "\n");

        $this->assertSame(trim($body), $fields['content'], 'the body carries its bytes through, dashes, markers and all');
        $this->assertStringContainsString('--- horizontal rule', $fields['content']);
        $this->assertStringContainsString('=== not a field', $fields['content']);
        $this->assertStringContainsString('Ünïcödé — 🚀', $fields['content']);
    }

    public function testFenceIsMatchedAtByteZeroOnly(): void
    {
        // The pre-collapse path carried the /m flag, so a `---` line anywhere
        // in the file could start a "fence". Acceptance criterion 4 pins the
        // anchor: a fence exists only at byte 0.
        $fields = ContentReader::read("Plain start.\n\n---\ntitle: not a fence\n---\n");

        $this->assertSame([], $fields, 'no fence at byte 0: no fields');
    }

    public function testDashRunInsideAFenceValueDoesNotCloseTheFence(): void
    {
        $fields = ContentReader::read("---\nnote: a --- b\ntitle: T\n---\n\nBody.\n");

        $this->assertSame('a --- b', $fields['note'], 'only a `---` line on its own closes the fence');
        $this->assertSame('T', $fields['title']);
        $this->assertSame('Body.', $fields['content']);
    }

    public function testCrlfFileParsesWithoutCorruption(): void
    {
        $fields = ContentReader::read("---\r\ntitle: T\r\n---\r\n\r\nBody line.\r\n");

        $this->assertSame('T', $fields['title']);
        $this->assertSame('Body line.', $fields['content'], 'the trim semantics the block format always carried');
    }

    // ========================
    // Criterion 6: internal fields
    // ========================

    public function testInternalFieldsSurviveTheFence(): void
    {
        $fence = ContentReader::read("---\ntitle: T\n___id: 1196407ada\n___i18n_hashes: '{\"en\":\"abc\"}'\n---\n");
        $this->assertSame('1196407ada', $fence['___id']);
        $this->assertSame('{"en":"abc"}', $fence['___i18n_hashes'], 'the JSON wire shape reads back as the string it was written as');

        $this->assertSame(
            [],
            ContentReader::read("=== ___id\n1196407ada\n\n=== ___i18n_hashes\n{\"en\":\"abc\"}\n"),
            'the === shape left the runtime (FORMAT-04)'
        );
    }

    // ========================
    // Wire shape of fence values (Decision 0050 sub-decision 2)
    // ========================

    public function testFenceValuesKeepTheWireShape(): void
    {
        $fields = ContentReader::read(
            "---\nflat:\n  - a\n  - b\nempty:\nnothing: null\nquoted: \"Hallo Welt\"\nratio: 1.5\n---\n"
        );

        $this->assertSame('a, b', $fields['flat'], 'a native list reads back as the comma form the writer emits');
        $this->assertSame('', $fields['empty'], 'a key without a value is the empty string');
        $this->assertSame('', $fields['nothing']);
        $this->assertSame('Hallo Welt', $fields['quoted']);
        $this->assertSame('1.5', $fields['ratio']);
    }
}
