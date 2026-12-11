<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - Condition Evaluator
 *
 * Evaluates YAML condition expressions for conditional field visibility.
 *
 * Supported syntax (key-value, matching existing blueprint format):
 *   if:
 *     and:
 *       - is-event === true
 *       - type !== "virtual"
 *     or:
 *       - show-badge === true
 *       - priority >= 5
 *
 * Supported operators: ===, !==, >, <, >=, <=, in, not_in
 * Supported logic: and: [...], or: [...]
 *
 * All comparisons are type-safe: strings vs numbers do not match.
 */
class ConditionEvaluator
{
    /**
     * Supported comparison operators.
     *
     * @var array<string, string>
     */
    private const OPERATORS = [
        '==='    => 'cmpEqStrict',
        '!=='    => 'cmpNeqStrict',
        '>'      => 'cmpGt',
        '<'      => 'cmpLt',
        '>='     => 'cmpGte',
        '<='     => 'cmpLte',
        'in'     => 'cmpIn',
        'not_in' => 'cmpNotIn',
    ];

    /**
     * Evaluate a condition array against entry data.
     *
     * @param mixed $condition The condition to evaluate.
     * @param array<string, mixed> $data Entry data array.
     * @return bool The evaluation result.
     */
    public static function evaluate(mixed $condition, array $data): bool
    {
        if (is_string($condition)) {
            return self::evaluateExpression($condition, $data);
        }

        if (is_array($condition)) {
            return self::evaluateArrayCondition($condition, $data);
        }

        return false;
    }

    /**
     * Evaluate an array condition (and/or logic).
     *
     * @param array $condition Condition array.
     * @param array<string, mixed> $data Entry data array.
     * @return bool The evaluation result.
     */
    private static function evaluateArrayCondition(array $condition, array $data): bool
    {
        if (isset($condition['and']) && is_array($condition['and'])) {
            return self::evaluateLogicalAnd($condition['and'], $data);
        }

        if (isset($condition['or']) && is_array($condition['or'])) {
            return self::evaluateLogicalOr($condition['or'], $data);
        }

        if (array_key_exists('not', $condition)) {
            return !self::evaluate($condition['not'], $data);
        }

        // Single condition as array value
        foreach ($condition as $value) {
            if (self::evaluate($value, $data)) {
                return true;
            }
        }

        return empty($condition);
    }

    /**
     * Evaluate AND logic: all conditions must be true.
     *
     * @param array $conditions Array of condition expressions.
     * @param array<string, mixed> $data Entry data array.
     * @return bool True if all conditions are true.
     */
    private static function evaluateLogicalAnd(array $conditions, array $data): bool
    {
        foreach ($conditions as $condition) {
            if (!self::evaluate($condition, $data)) {
                return false;
            }
        }
        return true;
    }

    /**
     * Evaluate OR logic: at least one condition must be true.
     *
     * @param array $conditions Array of condition expressions.
     * @param array<string, mixed> $data Entry data array.
     * @return bool True if at least one condition is true.
     */
    private static function evaluateLogicalOr(array $conditions, array $data): bool
    {
        foreach ($conditions as $condition) {
            if (self::evaluate($condition, $data)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Evaluate a string expression like "field === value".
     *
     * @param string $expression The expression to evaluate.
     * @param array<string, mixed> $data Entry data array.
     * @return bool The evaluation result.
     */
    private static function evaluateExpression(string $expression, array $data): bool
    {
        $parsed = self::parseExpression($expression);
        if ($parsed === null) {
            return false;
        }

        $field = $parsed['field'];
        $operator = $parsed['operator'];
        $expected = $parsed['value'];

        // Get actual value from data
        $actual = $data[$field] ?? null;

        // Evaluate the comparison
        return self::compare($actual, $operator, $expected);
    }

    /**
     * Parse a string expression into its components.
     *
     * @param string $expression Expression string.
     * @return array{field: string, operator: string, value: mixed}|null Parsed components or null.
     */
    private static function parseExpression(string $expression): ?array
    {
        // Try operators in order of length (longest first)
        $sortedOps = self::OPERATORS;
        uksort($sortedOps, fn($a, $b) => strlen($b) <=> strlen($a));

        foreach ($sortedOps as $op => $_) {
            $pos = 0;
            while (($pos = strpos($expression, $op, $pos)) !== false) {
                // Check that operator is surrounded by whitespace (word boundary)
                $beforeOk = $pos === 0 || $expression[$pos - 1] === ' ';
                $afterPos = $pos + strlen($op);
                $afterOk = $afterPos === strlen($expression) || $expression[$afterPos] === ' ';

                if ($beforeOk && $afterOk) {
                    $field = trim(substr($expression, 0, $pos));
                    $valueStr = trim(substr($expression, $afterPos));

                    if ($field === '' || $valueStr === '') {
                        break;
                    }

                    $value = self::parseValue($valueStr);

                    return [
                        'field'    => $field,
                        'operator' => $op,
                        'value'    => $value,
                    ];
                }

                $pos++;
            }
        }

        // Fallback: try without word boundary for legacy ===, !==, etc.
        foreach ($sortedOps as $op => $_) {
            $pos = strpos($expression, $op);
            if ($pos !== false) {
                $field = trim(substr($expression, 0, $pos));
                $valueStr = trim(substr($expression, $pos + strlen($op)));

                if ($field === '' || $valueStr === '') {
                    continue;
                }

                $value = self::parseValue($valueStr);

                return [
                    'field'    => $field,
                    'operator' => $op,
                    'value'    => $value,
                ];
            }
        }

        return null;
    }

    /**
     * Parse a value string into its typed value.
     *
     * @param string $valueStr The value string to parse.
     * @return mixed The parsed value.
     */
    private static function parseValue(string $valueStr): mixed
    {
        // Boolean literals
        if ($valueStr === 'true') {
            return true;
        }
        if ($valueStr === 'false') {
            return false;
        }

        // Null literal
        if ($valueStr === 'null' || $valueStr === '""' || $valueStr === "''") {
            return null;
        }

        // JSON array (for in/not_in operators)
        if (str_starts_with($valueStr, '[') && str_ends_with($valueStr, ']')) {
            $decoded = json_decode($valueStr, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        // Quoted string
        if (($valueStr[0] === '"' && $valueStr[strlen($valueStr) - 1] === '"') ||
            ($valueStr[0] === "'" && $valueStr[strlen($valueStr) - 1] === "'")) {
            return substr($valueStr, 1, -1);
        }

        // Integer
        if (preg_match('/^-?\d+$/', $valueStr)) {
            return (int) $valueStr;
        }

        // Float
        if (preg_match('/^-?\d+\.\d+$/', $valueStr)) {
            return (float) $valueStr;
        }

        // Unquoted string
        return $valueStr;
    }

    /**
     * Compare two values using the specified operator.
     *
     * @param mixed $actual The actual value.
     * @param string $operator The comparison operator.
     * @param mixed $expected The expected value.
     * @return bool The comparison result.
     */
    private static function compare(mixed $actual, string $operator, mixed $expected): bool
    {
        $method = self::OPERATORS[$operator] ?? null;
        if ($method === null) {
            return false;
        }

        return self::$method($actual, $expected);
    }

    /**
     * Strict equality comparison.
     *
     * @param mixed $actual Actual value.
     * @param mixed $expected Expected value.
     * @return bool True if strictly equal.
     */
    private static function cmpEqStrict(mixed $actual, mixed $expected): bool
    {
        return $actual === $expected;
    }

    /**
     * Strict inequality comparison.
     *
     * @param mixed $actual Actual value.
     * @param mixed $expected Expected value.
     * @return bool True if strictly not equal.
     */
    private static function cmpNeqStrict(mixed $actual, mixed $expected): bool
    {
        return $actual !== $expected;
    }

    /**
     * Greater than comparison.
     *
     * @param mixed $actual Actual value.
     * @param mixed $expected Expected value.
     * @return bool True if actual > expected.
     */
    private static function cmpGt(mixed $actual, mixed $expected): bool
    {
        if ($actual === null) {
            return false;
        }
        return $actual > $expected;
    }

    /**
     * Less than comparison.
     *
     * @param mixed $actual Actual value.
     * @param mixed $expected Expected value.
     * @return bool True if actual < expected.
     */
    private static function cmpLt(mixed $actual, mixed $expected): bool
    {
        if ($actual === null) {
            return false;
        }
        return $actual < $expected;
    }

    /**
     * Greater than or equal comparison.
     *
     * @param mixed $actual Actual value.
     * @param mixed $expected Expected value.
     * @return bool True if actual >= expected.
     */
    private static function cmpGte(mixed $actual, mixed $expected): bool
    {
        if ($actual === null) {
            return false;
        }
        return $actual >= $expected;
    }

    /**
     * Less than or equal comparison.
     *
     * @param mixed $actual Actual value.
     * @param mixed $expected Expected value.
     * @return bool True if actual <= expected.
     */
    private static function cmpLte(mixed $actual, mixed $expected): bool
    {
        if ($actual === null) {
            return false;
        }
        return $actual <= $expected;
    }

    /**
     * In-array comparison.
     *
     * @param mixed $actual Actual value.
     * @param mixed $expected Expected array.
     * @return bool True if actual is in expected array.
     */
    private static function cmpIn(mixed $actual, mixed $expected): bool
    {
        if (!is_array($expected)) {
            return false;
        }
        if ($actual === null) {
            return false;
        }
        return in_array($actual, $expected, true);
    }

    /**
     * Not-in-array comparison.
     *
     * @param mixed $actual Actual value.
     * @param mixed $expected Expected array.
     * @return bool True if actual is not in expected array.
     */
    private static function cmpNotIn(mixed $actual, mixed $expected): bool
    {
        return !self::cmpIn($actual, $expected);
    }

    /**
     * Normalize the authored forms of `if:` into this evaluator's form.
     *
     * Two shapes are written in blueprints: expression strings/lists
     * (`if: { and: ["status === published"] }`) and the map form the
     * visibility task documents (`if: { show_author: true }`). The map form
     * used to fall through to evaluateArrayCondition()'s list fallback and
     * evaluate false against every data shape (measured 2026-12-11); it is
     * now rewritten, at blueprint parse time, into an AND of strict
     * equalities this evaluator already understands. A list-valued map
     * clause becomes `field in [...]`.
     *
     * @param mixed $condition
     * @return mixed
     */
    public static function normalize(mixed $condition): mixed
    {
        if (
            !is_array($condition)
            || isset($condition['and'])
            || isset($condition['or'])
            || array_key_exists('not', $condition)
        ) {
            return $condition;
        }

        if (array_is_list($condition)) {
            return array_map(
                static fn ($clause) => is_array($clause) ? self::normalize($clause) : $clause,
                $condition
            );
        }

        $clauses = [];
        foreach ($condition as $field => $expected) {
            if (!is_string($field)) {
                return $condition; // not the map form — leave as authored
            }
            if (is_array($expected)) {
                $clauses[] = $field . ' in ' . json_encode(array_values($expected));
                continue;
            }
            $clauses[] = $field . ' === ' . self::renderLiteral($expected);
        }

        return ['and' => $clauses];
    }

    private static function renderLiteral(mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        if ($value === null) {
            return 'null';
        }
        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }
        return json_encode((string) $value);
    }

    /**
     * Cast a form-encoded value to its field type's value space.
     *
     * A saved entry carries YAML-typed values (true, 7); a panel save posts
     * FormData strings ("1", "on", "7"). Without the cast, `flag === true`
     * reads false against a checked checkbox and the save path strips the
     * dependent field's value on every write. Form encoding only: string
     * fields stay as strings. A number field whose string is not numeric
     * becomes null — the class promises type-safe comparison, and PHP's
     * fallback ('not-a-number' > 5 via string cast) breaks that promise;
     * null compares to nothing (all relational guards answer false).
     */
    public static function castValue(mixed $value, string $type): mixed
    {
        if (!is_string($value)) {
            return $value;
        }

        if ($type === 'checkbox' || $type === 'boolean') {
            return in_array($value, ['1', 'true', 'on', 'yes'], true);
        }

        if ($type === 'number') {
            return is_numeric($value) ? 0 + $value : null;
        }

        return $value;
    }

    /**
     * Get the list of supported operators.
     *
     * @return array<string, string> Operator name => internal method mapping.
     */
    public static function supportedOperators(): array
    {
        return self::OPERATORS;
    }
}
