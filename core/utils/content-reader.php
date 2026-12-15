<?php

declare(strict_types=1);

namespace gestalt\utils;

/**
 * ContentReader — the one grammar that reads a content file (Decision 0050,
 * FORMAT-01).
 *
 * A content file is YAML frontmatter: the fields live in a `---` fence at byte
 * 0, the Markdown body follows the closing fence, and the body maps to the
 * `content` field when the fence carries none. FORMAT-04 made it the only
 * shape the runtime reads: the `===` fallback left the reader — a file without
 * the fence at byte 0 carries no fields. Un-migrated content between pull and
 * migrate is unreadable by design; the window is one command wide
 * (`content:migrate`, FORMAT-06). The frozen `===` grammar lives in
 * LegacyFormatReader, the migration converter's read — after this cut it is
 * the only copy left in the tree (the scanner pins that).
 *
 * The reader replaces the copies of the read grammar it collapses:
 * parseBlockFields() (the merge-read seam — deleted with the hard cut,
 * FORMAT-04), Entry::parseContentFile(), Content::parseContentFile() (whose
 * half-landed frontmatter path re-scanned the body and produced a garbage
 * field named after the body's first line), Content::loadDefaultLocaleFields(),
 * api/trash/show.php's preview and FileUsage::titleOf(). The scanner test
 * tests/core/ContentGrammarScannerTest.php pins that no second copy remains.
 *
 * Field values keep their wire shape (Decision 0050 sub-decision 2): every
 * value reads back as a string — YAML booleans as 'true'/'false' (their YAML
 * spelling, the form the field map has always carried as text), native lists as
 * the comma form or JSON encodeBlockFieldValue() writes, an empty value as ''
 * — so the field map stays array<string,string> across both shapes. Field
 * names are lowercased on read (sub-decision 4); internal fields (___id,
 * ___i18n_hashes) pass through unchanged (sub-decision 3).
 */
class ContentReader
{
    /**
     * The frontmatter fence: a `---` line at byte 0 only, the fence interior
     * lazy, a closing `---` line at any position. The \A anchor (not a /^/m
     * match) is acceptance criterion 4's pin — a `---` line later in the file
     * is body, never a fence start. A fence spans lines, so both edges carry
     * the newline escape; a `---` inside a value never sits on its own line.
     */
    private const FENCE = '/\A---[ \t]*\r?\n(.*?)^---[ \t]*(?:\r?\n|\z)/ms';

    /**
     * Read one content file into its field map.
     *
     * @param string $raw The file contents.
     * @param string|null $source File the content was read from, when known —
     *                            the name a skipped-YAML-line alarm carries
     *                            (QUALITY-75); the read itself is unchanged.
     * @return array<string,string> Field name (lowercased) => value.
     */
    public static function read(string $raw, ?string $source = null): array
    {
        $raw = self::stripBom($raw);
        if (preg_match(self::FENCE, $raw, $fence)) {
            return self::fromFence($fence[1], (string) substr($raw, strlen($fence[0])), $source);
        }

        // The hard cut (FORMAT-04): no fence at byte 0 means no fields. The
        // `===` fallback left the runtime; un-migrated content is unreadable
        // by design and the window is one command wide (content:migrate).
        return [];
    }

    /**
     * True when the file carries the frontmatter fence at byte 0.
     *
     * The detection door for the migration converter (FORMAT-03): "already
     * frontmatter" must mean exactly what this class reads as frontmatter —
     * the fence regex lives here, so the converter asks instead of keeping
     * its own copy.
     */
    public static function hasFence(string $raw): bool
    {
        return preg_match(self::FENCE, self::stripBom($raw)) === 1;
    }

    /**
     * A byte-order mark is a file-encoding artifact, never content: left at
     * byte 0 it blinds the fence (measured 2026-12-13, QUALITY-54 — the whole
     * frontmatter read as "no fence at byte 0").
     */
    private static function stripBom(string $raw): string
    {
        return str_starts_with($raw, "\xEF\xBB\xBF") ? substr($raw, 3) : $raw;
    }

    /**
     * The fence shape: fence fields first, then the body as `content` when the
     * fence carries no content key (acceptance criterion 1 — the fence is
     * authoritative; the body is the fallback, never a second grammar).
     */
    private static function fromFence(string $yaml, string $afterFence, ?string $source = null): array
    {
        $fields = [];
        foreach (YamlParser::parse($yaml, $source) as $name => $value) {
            $fields[strtolower((string) $name)] = self::normalize($value);
        }

        $body = trim($afterFence);
        if ($body !== '' && !array_key_exists('content', $fields)) {
            $fields['content'] = $body;
        }

        return $fields;
    }

    /**
     * One fence value as the field map stores it: the wire shape (Decision
     * 0050 sub-decision 2), mirroring encodeBlockFieldValue()'s rule so both
     * shapes read back the same strings the writer would have written.
     */
    private static function normalize(mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        if ($value === null) {
            return '';
        }
        if (is_array($value)) {
            foreach ($value as $item) {
                if (is_array($item) || is_object($item)) {
                    return (string) json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                }
            }

            return implode(', ', array_map(static fn($v) => is_scalar($v) ? (string) $v : '', $value));
        }

        return (string) $value;
    }
}
