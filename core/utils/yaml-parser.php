<?php

declare(strict_types=1);

namespace gestalt\utils;

/**
 * YamlParser — lightweight YAML parser for gestalt.
 *
 * Provides recursive YAML parsing for configuration files and frontmatter.
 * Handles mappings, sequences, scalars (booleans, numbers, quoted strings, null)
 * and nested structures based on indentation levels.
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
     *
     * @param string $yaml Raw YAML content to parse.
     * @return array Parsed data as a PHP array.
     */
    public static function parse(string $yaml): array
    {
        $lines = [];
        foreach (explode("\n", $yaml) as $rawLine) {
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
                } else {
                    $lines[] = ['type' => 'keyvalue', 'level' => $level, 'key' => $key, 'value' => self::parseScalar($rest)];
                }
            }
        }

        $pos = [0];
        return self::parseBlock($lines, $pos, 0, 0);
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
     * null (~ or "null"), and falls back to the raw string value.
     *
     * @param string $value Raw scalar value from a YAML line.
     * @return mixed Parsed PHP value (string, int, float, bool, null).
     */
    protected static function parseScalar(string $value): mixed
    {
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
}
