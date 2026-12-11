<?php

declare(strict_types=1);

namespace gestalt\utils;

/**
 * FrontmatterWriter — the write half of the one content-file grammar
 * (Decision 0050, FORMAT-02).
 *
 * write() takes a field map and returns the file shape: every field except
 * `content` into the `---` fence, the `content` value as the Markdown body
 * (sub-decision 5 — the body mapping lives in exactly two places: this writer
 * and ContentReader). Values keep their wire shape: complex fields arrive as
 * the JSON/comma strings encodeBlockFieldValue() produces and are emitted as
 * YAML — multi-line and structurally risky values as literal block scalars
 * (strip chomping; YamlParser reads them back byte-faithful), safe scalars
 * plain. The === writer is deleted with this task, not kept in parallel
 * (Zero-Debt); the frozen old reader for the migration lives in FORMAT-03's
 * converter.
 *
 * Trim semantics: the === grammar trimmed every value on read; write() trims
 * on emit, so the round trip is the one it always was (Decision 0050
 * sub-decision 5: chomping preserves the current trim semantics).
 */
class FrontmatterWriter
{
    /**
     * Render the field map as a frontmatter file.
     *
     * @param array<string,mixed> $fields Field name => value (wire strings).
     * @return string The file shape: fence, then body. No trailing newline added.
     */
    public static function write(array $fields): string
    {
        $body = '';
        $fence = '';

        foreach ($fields as $key => $value) {
            if ($key === 'content') {
                $body = trim((string) $value);
                continue;
            }
            $fence .= self::fieldLine((string) $key, (string) $value);
        }

        return "---\n" . $fence . "---\n" . $body;
    }

    /**
     * One fence field: a plain scalar when it is safe to be one, a literal
     * block scalar (strip chomping) when the value is multi-line or carries
     * anything YAML could re-read differently. The empty value is the quoted
     * empty string — a bare `key:` reads back as an empty list.
     */
    public static function fieldLine(string $key, string $value): string
    {
        $value = trim($value);

        if ($value === '') {
            return $key . ": \"\"\n";
        }

        if (self::needsBlockScalar($value)) {
            $out = $key . ": |-\n";
            foreach (explode("\n", $value) as $line) {
                $out .= '  ' . $line . "\n";
            }

            return $out;
        }

        return $key . ': ' . $value . "\n";
    }

    /**
     * True when a plain emission would not read back as this exact value:
     * multi-line content, or anything a YAML reader could re-interpret —
     * null/bool/number lookalikes, structural characters, comment or colon
     * ambiguity. Block content is raw text on the read side, so everything
     * risky goes there and parseScalar() stays untouched.
     */
    private static function needsBlockScalar(string $value): bool
    {
        if (str_contains($value, "\n") || str_contains($value, "\r")) {
            return true;
        }
        if (str_contains($value, '"') || str_contains($value, '\\') || str_starts_with($value, "'")) {
            return true;
        }

        $lower = strtolower($value);
        if (in_array($lower, ['true', 'false', 'null', '~'], true)) {
            return true;
        }
        if (is_numeric($value)) {
            return true;
        }
        if (str_contains($value, ': ') || str_ends_with($value, ':') || str_contains($value, ' #')) {
            return true;
        }

        return preg_match('/^[&*!|>%@`{\[?~-]/', $value) === 1 || str_starts_with($value, '- ');
    }
}
