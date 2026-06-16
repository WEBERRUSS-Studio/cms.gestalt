<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - Query Parser
 *
 * Parses query strings into structured filter arrays compatible with Search class.
 * Supports operators: =, !=, >, <, >=, <=, in, not_in, contains
 */
class QueryParser
{
    /**
     * Parse a query string into structured filters.
     *
     * @param string $queryString The query string (e.g., "status=published&date>2024-01-01")
     * @return array{filters: array, term: string} Structured filters and optional search term
     */
    public static function parse(string $queryString): array
    {
        $filters = [];
        $term = '';

        if ($queryString === '') {
            return ['filters' => [], 'term' => ''];
        }

        // Check if the query string only contains & and whitespace (malformed)
        if (preg_match('/^[&\s]+$/', $queryString)) {
            return ['filters' => [], 'term' => ''];
        }

        // Check if it's a simple search term (no operators)
        if (!self::containsOperator($queryString)) {
            $trimmed = trim($queryString);
            if ($trimmed === '') {
                return ['filters' => [], 'term' => ''];
            }
            return ['filters' => [], 'term' => $trimmed];
        }

        // Split by & but respect quoted values
        $parts = self::splitQuery($queryString);

        foreach ($parts as $part) {
            if ($part === '') {
                continue;
            }

            $filter = self::parseFilter($part);
            if ($filter !== null) {
                $filters[] = $filter;
            }
        }

        return ['filters' => $filters, 'term' => ''];
    }

    /**
     * Check if a query string contains any supported operators.
     */
    private static function containsOperator(string $query): bool
    {
        // Check for special operators first (in., not_in., contains.)
        if (preg_match('/\b(in|not_in|contains)\./', $query)) {
            return true;
        }

        // Check for comparison operators (=, !=, >=, <=, >, <)
        // We need to find these at valid positions (not inside values)
        $inQuotes = false;
        $length = strlen($query);

        for ($i = 0; $i < $length; $i++) {
            $char = $query[$i];

            if ($char === '"') {
                $inQuotes = !$inQuotes;
                continue;
            }

            if ($inQuotes) {
                continue;
            }

            // Check for 2-character operators first
            if ($i < $length - 1) {
                $twoChar = substr($query, $i, 2);
                if (in_array($twoChar, ['!=', '>=', '<='], true)) {
                    return true;
                }
            }

            // Check for single-character operators
            if (in_array($char, ['=', '>', '<'], true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Split query string by &, respecting quoted values.
     */
    private static function splitQuery(string $queryString): array
    {
        $parts = [];
        $current = '';
        $inQuotes = false;

        for ($i = 0; $i < strlen($queryString); $i++) {
            $char = $queryString[$i];

            if ($char === '"') {
                $inQuotes = !$inQuotes;
                $current .= $char;
            } elseif ($char === '&' && !$inQuotes) {
                $parts[] = $current;
                $current = '';
            } else {
                $current .= $char;
            }
        }

        if ($current !== '') {
            $parts[] = $current;
        }

        return $parts;
    }

    /**
     * Parse a single filter expression.
     *
     * @return array{field: string, operator: string, value: mixed}|null
     */
    private static function parseFilter(string $part): ?array
    {
        $field = '';
        $operator = '=';
        $value = '';

        // Check for special operators (.in, .not_in, .contains) in the field name
        // These are used as field.operator syntax (e.g., "tags.in=value")
        $specialOps = ['.not_in', '.in', '.contains'];
        foreach ($specialOps as $op) {
            $opPos = strpos($part, $op);
            if ($opPos !== false) {
                $fieldName = substr($part, 0, $opPos);
                $fieldName = self::sanitizeField($fieldName);
                $operator = ltrim($op, '.');
                // Extract value after the operator and the = sign
                $valueStart = $opPos + strlen($op);
                // Skip the = sign if present
                if (isset($part[$valueStart]) && $part[$valueStart] === '=') {
                    $valueStart++;
                }
                $value = self::sanitizeValue(substr($part, $valueStart));
                return ['field' => $fieldName, 'operator' => $operator, 'value' => $value];
            }
        }

        // Find the operator position
        $opPos = self::findOperator($part);

        if ($opPos === null) {
            // No operator found, treat as simple field=value
            $field = self::sanitizeField(trim($part));
            $value = self::sanitizeValue('');
            return ['field' => $field, 'operator' => '=', 'value' => $value];
        }

        $field = self::sanitizeField(substr($part, 0, $opPos));
        $opStr = substr($part, $opPos, 2);

        // Check for 2-character operators first
        if (in_array($opStr, ['!=', '>=', '<='], true)) {
            $operator = $opStr;
            $valueStart = $opPos + 2;
        } elseif (in_array($opStr[0], ['=', '>', '<'], true)) {
            // Single character operators: =, >, <
            $operator = $opStr[0];
            $valueStart = $opPos + 1;
        } else {
            // Fallback: treat as equals
            $operator = '=';
            $valueStart = $opPos + 1;
        }

        $value = self::sanitizeValue(substr($part, $valueStart));

        return ['field' => $field, 'operator' => $operator, 'value' => $value];
    }

    /**
     * Find the position of the first operator in the filter expression.
     */
    private static function findOperator(string $part): ?int
    {
        $inQuotes = false;
        $length = strlen($part);

        for ($i = 0; $i < $length; $i++) {
            $char = $part[$i];

            if ($char === '"') {
                $inQuotes = !$inQuotes;
                continue;
            }

            if ($inQuotes) {
                continue;
            }

            // Check for 2-character operators first
            if ($i < $length - 1) {
                $twoChar = substr($part, $i, 2);
                if (in_array($twoChar, ['!=', '>=', '<='], true)) {
                    return $i;
                }
            }

            // Check for single-character operators
            if (in_array($char, ['=', '>', '<'], true)) {
                return $i;
            }
        }

        return null;
    }

    /**
     * Find and extract value starting from a given position.
     */
    private static function findAndExtractValue(string $part, int $startPos): mixed
    {
        $value = substr($part, $startPos);
        return self::sanitizeValue($value);
    }

    /**
     * Sanitize a field name to prevent injection.
     */
    private static function sanitizeField(string $field): string
    {
        $field = trim($field);
        // Only allow alphanumeric, underscores, hyphens, and dots
        $field = preg_replace('/[^a-zA-Z0-9._-]/', '', $field);
        return strtolower($field);
    }

    /**
     * Sanitize a value and convert to appropriate type.
     */
    private static function sanitizeValue(string $value): mixed
    {
        $value = trim($value);

        // Remove surrounding quotes if present
        if ((str_starts_with($value, '"') && str_ends_with($value, '"')) ||
            (str_starts_with($value, "'") && str_ends_with($value, "'"))) {
            $value = substr($value, 1, -1);
        }

        // Handle comma-separated values (for in/not_in operators)
        if (strpos($value, ',') !== false) {
            return array_map([self::class, 'convertValue'], explode(',', $value));
        }

        return self::convertValue($value);
    }

    /**
     * Convert a single value to appropriate type.
     */
    private static function convertValue(string $value): mixed
    {
        if ($value === '') {
            return '';
        }

        // Boolean conversion
        if (strtolower($value) === 'true') {
            return true;
        }
        if (strtolower($value) === 'false') {
            return false;
        }

        // Null conversion
        if (strtolower($value) === 'null' || strtolower($value) === 'none') {
            return null;
        }

        // Numeric conversion
        if (is_numeric($value)) {
            return ctype_digit($value) ? (int) $value : (float) $value;
        }

        return $value;
    }
}
