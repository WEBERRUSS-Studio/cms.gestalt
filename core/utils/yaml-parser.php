<?php

declare(strict_types=1);

namespace gestalt\utils;

use gestalt\Log;

/**
 * YamlParser — lightweight YAML parser for gestalt.
 *
 * Provides recursive YAML parsing for configuration files and frontmatter.
 * Handles mappings, sequences, scalars (booleans, numbers, quoted strings, null)
 * and nested structures based on indentation levels. Single-line inline flow
 * mappings (`{ key: value, ... }`) parse into arrays — the shape the shipped
 * page blueprints use for structure sub-fields; flow sequences are not
 * supported (no shipped content uses them).
 */
class YamlParser
{
    /** Maximum nesting depth to prevent stack overflow on malformed YAML */
    private const MAX_DEPTH = 64;

    /**
     * Parse a YAML string into an associative or indexed array.
     *
     * This is the main entry point for YAML parsing. It tokenizes the input
     * into lines and delegates recursive block parsing to parseBlock().
     * Literal block scalars (|- / | / |+) are read as raw text — the value
     * shape the frontmatter writer emits for multi-line field values
     * (Decision 0050, FORMAT-02); folded scalars (>) are not supported.
     *
     * @param string $yaml Raw YAML content to parse.
     * @param string|null $source File the content was read from, when known —
     *                            the name the alarm line carries (QUALITY-75).
     * @return array Parsed data as a PHP array.
     */
    public static function parse(string $yaml, ?string $source = null): array
    {
        // A byte-order mark is a file-encoding artifact, never content: left
        // in, it pollutes the first key (measured 2026-12-13, QUALITY-54).
        if (str_starts_with($yaml, "\xEF\xBB\xBF")) {
            $yaml = substr($yaml, 3);
        }

        $lines = [];
        $skipped = [];
        $rawLines = explode("\n", $yaml);
        $count = count($rawLines);

        for ($i = 0; $i < $count; $i++) {
            $rawLine = $rawLines[$i];
            $trimmed = trim($rawLine);
            if ($trimmed === '' || str_starts_with($trimmed, '#')) continue;

            preg_match('/^(\s*)/', $rawLine, $match);
            $indent = strlen($match[1]);
            $level = $indent > 0 ? intdiv($indent, 2) : 0;

            if (str_starts_with($trimmed, '- ')) {
                $value = trim(substr($trimmed, 2));
                $lines[] = ['type' => 'list', 'level' => $level, 'value' => self::parseScalar($value)];
            } elseif (str_contains($trimmed, ':')) {
                $colonPos = strpos($trimmed, ':');
                $key = trim(substr($trimmed, 0, $colonPos));
                $rest = trim(substr($trimmed, $colonPos + 1));
                if ($rest === '') {
                    $lines[] = ['type' => 'key', 'level' => $level, 'key' => $key];
                } elseif (preg_match('/^\|([+-]?)$/', $rest, $blockMatch)) {
                    [$value, $next] = self::readBlockScalar($rawLines, $i, $indent, $blockMatch[1]);
                    $lines[] = ['type' => 'keyvalue', 'level' => $level, 'key' => $key, 'value' => $value];
                    $i = $next - 1; // the loop's increment lands on the first line after the block
                } else {
                    $lines[] = ['type' => 'keyvalue', 'level' => $level, 'key' => $key, 'value' => self::parseScalar($rest)];
                }
            } else {
                // A line this grammar cannot place. Tolerant read keeps
                // skipping it — that stays the decision — but it stops
                // being silent (QUALITY-75): count, then alarm once/read.
                $skipped[] = $i + 1;
            }
        }

        self::alarmSkipped($skipped, $source);

        $pos = [0];
        return self::parseBlock($lines, $pos, 0, 0);
    }

    /**
     * One alarm line per read when the tokenizer skipped lines it could
     * not place (QUALITY-75 — the half-written frontmatter must not
     * degrade into a plausible partial entry in silence). Bounded: first
     * eight line numbers, then the total.
     *
     * @param list<int> $skipped 1-based line numbers of the skipped lines.
     */
    private static function alarmSkipped(array $skipped, ?string $source): void
    {
        if ($skipped === []) {
            return;
        }

        Log::warning(sprintf(
            'YAML: skipped %d unplaceable line(s) in %s: line%s %s%s',
            count($skipped),
            $source ?? 'inline yaml',
            count($skipped) > 1 ? 's' : '',
            implode(', ', array_slice($skipped, 0, 8)),
            count($skipped) > 8 ? ' (+more)' : ''
        ));
    }

    /**
     * Consume a literal block scalar and advance past it.
     *
     * Consumes the lines indented deeper than the key line; the block indent
     * comes from the first content line and strips from every line. The
     * content is raw text — it is never tokenized as keys or lists. Chomping
     * decides the trailing newlines: '-' strips them, '' (clip) keeps exactly
     * one for a non-empty block, '+' keeps every trailing blank.
     *
     * @param list<string> $rawLines Every line of the document.
     * @param int $from Index of the key line carrying the indicator.
     * @param int $keyIndent Indent of the key line.
     * @param string $chomp '' clip, '-' strip, '+' keep.
     * @return array{0:string,1:int} The block's value and the next line index.
     */
    protected static function readBlockScalar(array $rawLines, int $from, int $keyIndent, string $chomp): array
    {
        $blockLines = [];
        $blockIndent = null;
        $i = $from + 1;
        $count = count($rawLines);

        while ($i < $count) {
            $line = $rawLines[$i];
            if (trim($line) === '') {
                $blockLines[] = '';
                $i++;
                continue;
            }
            $lineIndent = strlen($line) - strlen(ltrim($line, " \t"));
            if ($lineIndent <= $keyIndent) {
                break;
            }
            $blockIndent ??= $lineIndent;
            $blockLines[] = substr($line, min($blockIndent, $lineIndent));
            $i++;
        }

        $trailing = 0;
        while ($blockLines !== [] && end($blockLines) === '') {
            array_pop($blockLines);
            $trailing++;
        }
        $content = implode("\n", $blockLines);

        if ($chomp === '-') {
            return [$content, $i];
        }
        if ($chomp === '+') {
            return [$content . str_repeat("\n", $trailing), $i];
        }

        return [$content === '' ? '' : $content . "\n", $i];
    }

    /**
     * Recursively parse a block of YAML lines at a given indentation level.
     *
     * Handles both mappings (key-value) and sequences (lists). The position
     * pointer is passed by reference so recursive calls can advance it.
     *
     * @param array[] $lines Tokenized YAML lines with type, level, key/value fields.
     * @param int[]   $pos   Current position in the line array (passed by reference).
     * @param int     $level Target indentation level for this block.
     * @param int     $depth Current recursion depth (for overflow protection).
     * @return array Parsed block as a PHP array.
     */
    protected static function parseBlock(array $lines, array &$pos, int $level, int $depth = 0): array
    {
        // Prevent stack overflow on deeply nested/malformed YAML
        if ($depth > self::MAX_DEPTH) {
            return ['_truncation_error' => 'YAML nesting depth exceeded maximum (' . self::MAX_DEPTH . ')'];
        }

        $result = [];

        if ($pos[0] >= count($lines)) {
            return $result;
        }

        // Determine if this block is a list or a mapping by peeking at the first line.
        $isList = $lines[$pos[0]]['type'] === 'list' && $lines[$pos[0]]['level'] === $level;

        while ($pos[0] < count($lines)) {
            $line = $lines[$pos[0]];

            if ($line['level'] < $level) {
                break;
            }
            if ($line['level'] > $level) {
                break;
            }

            if ($isList && $line['type'] === 'list') {
                $result[] = $line['value'];
                $pos[0]++;
            } elseif (!$isList && $line['type'] === 'keyvalue') {
                $result[$line['key']] = $line['value'];
                $pos[0]++;
            } elseif (!$isList && $line['type'] === 'key') {
                $pos[0]++;
                $result[$line['key']] = self::parseBlock($lines, $pos, $level + 1, $depth + 1);
            } else {
                break;
            }
        }

        return $result;
    }

    /**
     * Parse a scalar YAML value into its PHP equivalent.
     *
     * Handles booleans (true/false), numbers (int/float), quoted strings,
     * null (~ or "null"), single-line flow mappings (balanced `{ ... }`),
     * and falls back to the raw string value.
     *
     * @param string $value Raw scalar value from a YAML line.
     * @return mixed Parsed PHP value (string, int, float, bool, null, array).
     */
    protected static function parseScalar(string $value): mixed
    {
        // Inline flow mapping: a value that is one balanced { ... } parses
        // into its entries; a lookalike or unbalanced value falls through to
        // the raw-string behaviour below (the parser's graceful degradation).
        if (str_starts_with($value, '{')) {
            $flow = self::parseFlowMapping($value);
            if ($flow !== null) {
                return $flow;
            }
        }

        // Remove surrounding quotes.
        if ((str_starts_with($value, '"') && str_ends_with($value, '"')) ||
            (str_starts_with($value, '\'') && str_ends_with($value, '\''))) {
            return substr($value, 1, -1);
        }

        $lower = strtolower($value);
        if ($lower === 'true') return true;
        if ($lower === 'false') return false;
        if ($lower === 'null' || $value === '~') return null;

        if (is_numeric($value)) {
            return filter_var($value, FILTER_VALIDATE_INT) !== false
                ? (int) $value
                : (float) $value;
        }

        return $value;
    }

    /**
     * Parse a single-line inline flow mapping `{ key: value, ... }`.
     *
     * The shape the shipped page blueprints use for structure sub-fields
     * (`label: { type: text, label: Titel }`): without this, the entries
     * degraded to a raw string and the declared type and label were lost.
     * Quoted values are respected — a quoted string may contain commas and
     * colons — nested flow mappings recurse, scalars go through parseScalar,
     * and `{}` is an empty array.
     *
     * @param string $value The whole raw value, including the braces.
     * @param int    $depth Current nesting depth (stack-overflow guard).
     * @return array|null The parsed entries, or null when the value is not a
     *                    balanced, well-formed flow mapping — the caller then
     *                    keeps the raw string.
     */
    protected static function parseFlowMapping(string $value, int $depth = 0): ?array
    {
        if ($depth > self::MAX_DEPTH) {
            return null;
        }
        $value = trim($value);
        if (!str_starts_with($value, '{') || !str_ends_with($value, '}')) {
            return null;
        }

        $entries = self::splitFlowEntries(substr($value, 1, -1));
        if ($entries === null) {
            return null;
        }

        $result = [];
        foreach ($entries as $entry) {
            if (trim($entry) === '') {
                continue; // trailing comma
            }
            $colon = self::findFlowKeySeparator($entry);
            if ($colon === null) {
                return null; // an entry without a key/value separator
            }
            $key = trim(substr($entry, 0, $colon));
            $raw = trim(substr($entry, $colon + 1));
            if ($raw === '') {
                return null; // a key without a value
            }
            // Keys are strings in this dialect: one surrounding quote pair is
            // stripped, no scalar re-interpretation (a `true` key stays text).
            if ((str_starts_with($key, '"') && str_ends_with($key, '"')) ||
                (str_starts_with($key, "'") && str_ends_with($key, "'"))) {
                $key = substr($key, 1, -1);
            }
            // A nested flow the guard refuses (depth past MAX_DEPTH) or that
            // is malformed stays the raw string — the dialect's degradation.
            // The refusal must be terminal: a `?? parseScalar()` fallback
            // would re-enter from depth 0 and re-split the remainder at every
            // refusal, an amplification that exhausted memory at flow depth
            // 20000 (measured 2026-12-13, QUALITY-54).
            $result[$key] = str_starts_with($raw, '{')
                ? self::parseFlowMapping($raw, $depth + 1) ?? $raw
                : self::parseScalar($raw);
        }

        return $result;
    }

    /**
     * Split a flow mapping's inner text at its top-level commas, respecting
     * quoted strings and nested braces.
     *
     * @return list<string>|null The entries, or null when the text is not
     *                           balanced (stray or unterminated brace, an
     *                           unterminated quote) — not a flow mapping.
     */
    protected static function splitFlowEntries(string $inner): ?array
    {
        $entries = [];
        $buf = '';
        $depth = 0;
        $quote = null;
        $len = strlen($inner);

        for ($i = 0; $i < $len; $i++) {
            $ch = $inner[$i];

            if ($quote !== null) {
                $buf .= $ch;
                if ($ch === $quote) {
                    // A quote inside a quoted string is escaped by doubling
                    // it ('' inside '...'); a doubled quote keeps it open.
                    if ($i + 1 < $len && $inner[$i + 1] === $quote) {
                        $buf .= $inner[++$i];
                        continue;
                    }
                    $quote = null;
                }
                continue;
            }

            if ($ch === '"' || $ch === "'") {
                $quote = $ch;
            } elseif ($ch === '{') {
                $depth++;
            } elseif ($ch === '}') {
                $depth--;
                if ($depth < 0) {
                    return null; // stray closing brace
                }
            }

            if ($ch === ',' && $depth === 0) {
                $entries[] = $buf;
                $buf = '';
                continue;
            }
            $buf .= $ch;
        }

        if ($quote !== null || $depth !== 0) {
            return null; // unterminated quote or brace
        }
        $entries[] = $buf;
        return $entries;
    }

    /**
     * Position of the first top-level `:` separating a flow entry's key from
     * its value, skipping quoted strings. Null when the entry has none.
     */
    protected static function findFlowKeySeparator(string $entry): ?int
    {
        $quote = null;
        $len = strlen($entry);

        for ($i = 0; $i < $len; $i++) {
            $ch = $entry[$i];
            if ($quote !== null) {
                if ($ch === $quote) {
                    if ($i + 1 < $len && $entry[$i + 1] === $quote) {
                        $i++;
                        continue;
                    }
                    $quote = null;
                }
                continue;
            }
            if ($ch === '"' || $ch === "'") {
                $quote = $ch;
            } elseif ($ch === ':') {
                return $i;
            }
        }
        return null;
    }

    /**
     * Serialize a blueprint fields map back to YAML (inverse of parse() for
     * the `fields:` structure used in _fields.yml / _config.yml).
     *
     * Supports the shapes the blueprint system produces: a map of field
     * configs whose values are scalars, booleans, or one level of nested
     * arrays (e.g. select options). Strings are quoted whenever they could
     * be misread by the parser.
     *
     * @param array $fields Map of fieldName => config array.
     * @return string YAML document starting with "fields:".
     */
    /**
     * Serialize a field schema as the nested "blueprint:" section of a
     * collection config.
     *
     * The section is emitted by the same dumper the reader parses with: the
     * hand-rolled writer in api/collections/update.php skipped the field name
     * line and wrote option maps as lists, so a saved blueprint collapsed from
     * eleven fields to three.
     *
     * @param array<string, array<string, mixed>> $fields Field name => config.
     * @return string YAML block starting with "blueprint:".
     */
    public static function dumpBlueprint(array $fields): string
    {
        return self::dumpConfig(['blueprint' => ['fields' => $fields]]);
    }

    public static function dumpFields(array $fields): string
    {
        // Only field maps have a representation in this dialect; a scalar under
        // a field name has never had one and stays skipped.
        return self::dumpConfig(['fields' => array_filter($fields, 'is_array')]);
    }

    /**
     * Serialize a whole config array (a collection's `_config.yml`, a site
     * config section) as YAML.
     *
     * This is the writer that pairs with parse(): a config read from a file and
     * written again must come back identical, keys and all. api/collections/
     * update.php hand-rolled its own writer instead and only ever emitted the
     * keys it knew, so saving collection settings dropped everything the
     * collection declared beyond them — `softDeletes` among them, which turns
     * every later delete into an unrecoverable one (C44).
     *
     * Limit: comments are not in the parsed config (parse() skips them), so a
     * dump of a parsed file does not carry them. Values and keys survive; the
     * file's own annotations do not.
     */
    public static function dumpConfig(array $config): string
    {
        return self::dumpNode($config, 0);
    }

    /**
     * Emit one node of the dialect parse() reads: mappings, lists, scalars.
     * $level is the nesting level parse() derives from the indent (2 spaces).
     */
    private static function dumpNode(array $node, int $level): string
    {
        $pad = str_repeat('  ', $level);
        $yaml = '';

        if (array_is_list($node)) {
            foreach ($node as $item) {
                // parse() reads a list block as scalars only; a map inside a
                // list item is emitted structurally, but only this dialect's
                // shapes survive the round trip.
                $yaml .= is_array($item)
                    ? $pad . "-\n" . self::dumpNode($item, $level + 1)
                    : $pad . '- ' . self::dumpScalar($item) . "\n";
            }
            return $yaml;
        }

        foreach ($node as $key => $value) {
            $yaml .= is_array($value)
                ? $pad . $key . ":\n" . self::dumpNode($value, $level + 1)
                : $pad . $key . ': ' . self::dumpScalar($value) . "\n";
        }

        return $yaml;
    }

    /**
     * Render a scalar as a YAML value, quoting when necessary.
     */
    private static function dumpScalar(mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }
        $str = (string) $value;
        // Newlines cannot be represented in this line-based dialect
        $str = str_replace(["\r", "\n"], ' ', $str);
        // Quote strings the parser would otherwise reinterpret: empty,
        // leading/trailing spaces, YAML specials, or type-lookalikes.
        // parseScalar() strips exactly one surrounding quote pair without
        // unescaping, so we wrap without escaping inner quotes.
        $needsQuoting = $str === ''
            || trim($str) !== $str
            || preg_match('/[:#\-\[\]{}&*!|>%@`"\']/', $str)
            || preg_match('/^(true|false|null|~|yes|no|on|off)$/i', $str)
            || is_numeric($str);
        if ($needsQuoting) {
            return "'" . $str . "'";
        }
        return $str;
    }
}
