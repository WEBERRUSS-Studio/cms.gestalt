<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - extension settings validation (v1.3 TASK-13)
 *
 * A package that DECLARES `settings` in its manifest has stated the shape
 * of every value its panel form and its save endpoint may carry — this is
 * where that statement gates writes. Before the manifest key existed,
 * `ExtensionManager::updateSettings()` merged any JSON body into the state
 * file: every settings namespace open to any key, any type, with nothing
 * to check against.
 *
 * Rules, each pinned in ExtensionSettingsValidationTest:
 *   - a key the schema does not declare is refused BY NAME — the settings
 *     namespace belongs to the declaring package;
 *   - text/textarea accept strings, boolean accepts booleans (the panel
 *     sends typed JSON), select accepts a declared option key, number
 *     accepts numbers and — for form-shaped clients only — the numeric
 *     string spelling, coerced into the number space (never 'plenty');
 *   - a package without a declared schema keeps the shipped loose merge:
 *     extensions have always kept settings programmatically, and the
 *     schema is opt-in strictness, not a retroactive lock.
 */
class ExtensionSettingsValidator
{
    /**
     * Validate values against the declared schema and return the coerced
     * values plus the errors — never half-applies: a single error means
     * nothing is written (the caller keeps the stored settings).
     *
     * @param array<string, mixed> $schema manifest settings declarations — typed
     *        `mixed` on purpose: this is manifest data, and a hand-edited
     *        manifest can carry anything in the value slot
     * @param array<string, mixed> $values submitted key => value
     * @return array{errors: list<string>, values: array<string, mixed>}
     */
    public static function apply(array $schema, array $values): array
    {
        $errors = [];
        $out = [];

        foreach ($values as $key => $value) {
            $name = (string) $key;
            if (!isset($schema[$name]) || !is_array($schema[$name])) {
                $errors[] = "Unknown setting '{$name}' — this extension does not declare it.";
                continue;
            }

            $type = (string) ($schema[$name]['type'] ?? 'text');
            $accepted = self::accept($type, $value, $schema[$name]);
            if ($accepted === null) {
                $errors[] = "Setting '{$name}' does not accept the submitted value for its type ({$type}).";
                continue;
            }
            $out[$name] = $accepted;
        }

        return ['errors' => $errors, 'values' => $out];
    }

    /**
     * @return mixed the coerced value, or null when the type refuses it
     */
    private static function accept(string $type, mixed $value, array $declaration): mixed
    {
        return match ($type) {
            'text', 'textarea' => is_string($value) ? $value : null,
            'boolean' => is_bool($value) ? $value : null,
            'number' => is_int($value) || is_float($value)
                ? $value
                : (is_string($value) && is_numeric($value) ? $value + 0 : null),
            'select' => is_string($value)
                && isset($declaration['options'])
                && is_array($declaration['options'])
                && array_key_exists($value, $declaration['options'])
                ? $value
                : null,
            default => null,
        };
    }
}
