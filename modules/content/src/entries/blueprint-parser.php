<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - blueprint parser
 *
 * GODFILE-04 split: the normalization side of `Blueprint` — how a
 * `_config.yml` blueprint is parsed and turned into field definitions.
 * Chosen by the reason BlueprintValidator's own docblock names: this side
 * changes for FORMAT reasons, the class keeps the blueprint's identity.
 *
 * Bodies moved VERBATIM. parse() takes the four pieces of state it writes
 * by reference — the body keeps its line-for-line shape, and the
 * preservation semantics are the ones measured: fields reset on every
 * parse, searchFields/cloneExcludes/fieldConditions keep what an earlier
 * parse held unless the config carries new values.
 */
class BlueprintParser
{
    /**
     * Parse blueprint configuration and build field definitions.
     *
     * Handles both full blueprint arrays and simple field name lists
     * for backward compatibility. The four state arrays are the caller's
     * (Blueprint's own properties, by reference) — see the class docblock.
     *
     * @param array $config Raw blueprint configuration
     * @param array $fields Normalized field definitions (reset here)
     * @param array $searchFields Search-field names (kept unless re-declared)
     * @param array|null $cloneExcludes Clone exclusions (kept unless re-declared)
     * @param array $fieldConditions Field conditions (accumulated, never reset)
     */
    public static function parse(
        array $config,
        array &$fields,
        array &$searchFields,
        ?array &$cloneExcludes,
        array &$fieldConditions,
    ): void {
        $fields = [];

        // Parse searchFields configuration if present
        if (isset($config['searchFields']) && is_array($config['searchFields'])) {
            $searchFields = $config['searchFields'];
        }

        // Parse cloneExcludes configuration if present
        if (isset($config['cloneExcludes']) && is_array($config['cloneExcludes'])) {
            $cloneExcludes = $config['cloneExcludes'];
        }

        // Expand field group extends (top-level key, sibling of fields:)
        $config = FieldGroupRegistry::instance()->expand($config);

        // Extract fields from config - support both 'fields' key and direct array
        $rawFields = $config['fields'] ?? $config;

        if (empty($rawFields)) {
            return;
        }

        // Check if this is a simple field names array (backward compat)
        $isSimple = self::isSimpleFieldsArray($rawFields);

        if ($isSimple) {
            foreach ($rawFields as $fieldName) {
                if (is_string($fieldName)) {
                    $fields[$fieldName] = self::makeFieldDefinition($fieldName, ['type' => 'text']);
                }
            }
        } else {
            foreach ($rawFields as $name => $definition) {
                // If value is a string, treat as simple field name
                if (is_string($name) && is_string($definition)) {
                    $fields[$definition] = self::makeFieldDefinition($definition, ['type' => 'text']);
                    continue;
                }

                // Full blueprint definition
                if (is_array($definition)) {
                    // Extract 'if' condition before building field definition
                    if (isset($definition['if'])) {
                        $fieldConditions[$name] = ConditionEvaluator::normalize($definition['if']);
                    }
                    $fields[$name] = self::makeFieldDefinition($name, $definition);
                }
            }
        }
    }

    /**
     * Check if the config array is a simple list of field names.
     *
     * @param array $fields Configuration array
     * @return bool True if all values are strings (simple field names)
     */
    public static function isSimpleFieldsArray(array $fields): bool
    {
        foreach ($fields as $value) {
            if (!is_string($value)) {
                return false;
            }
        }
        return true;
    }

    /**
     * Build a normalized field definition from name and config.
     *
     * @param string $name field name
     * @param array $config field configuration
     * @return array Normalized field definition
     */
    public static function makeFieldDefinition(string $name, array $config): array
    {
        $type = strtolower($config['type'] ?? 'text');

        // Fallback to text if type is not supported
        if (!Blueprint::hasFieldType($type)) {
            $type = 'text';
        }

        $typeDefaults = Blueprint::fieldTypeConfig($type);

        return [
            'name'        => $name,
            'type'        => $type,
            'label'       => $config['label'] ?? self::humanize($name),
            'required'    => (bool) ($config['required'] ?? false),
            'default'     => $config['default'] ?? $typeDefaults['default'],
            'placeholder' => $config['placeholder'] ?? '',
            'options'     => $config['options'] ?? [],
            'help'        => $config['help'] ?? '',
            'width'       => $config['width'] ?? '100%',
            'pattern'     => $config['pattern'] ?? '',
            'min'         => $config['min'] ?? null,
            'max'         => $config['max'] ?? null,
            'maxlength'   => $config['maxlength'] ?? null,
            'readonly'    => (bool) ($config['readonly'] ?? false),
            'hidden'      => (bool) ($config['hidden'] ?? false),
            // i18n field-level fallback opt-out (v1.3 TASK-10 AC 10.2).
            // Default TRUE — the shipped read path has always fallen back to
            // the default-locale file, and default-off here would silently
            // strip that text from every existing multilingual site.
            'fallback'    => (bool) ($config['fallback'] ?? true),
            // Accept is a blueprint declaration ("image/*", "image/png,.pdf").
            // It used to be dropped here, so only the type-derived default ever
            // reached the form (task E29).
            'accept'      => trim((string) ($config['accept'] ?? '')),
            'input'       => $typeDefaults['input'],
            // Sub-fields of a container type (structure). They used to be
            // dropped here entirely, so no form ever saw them - the blueprint
            // declared them, the API never delivered them.
            'fields'      => is_array($config['fields'] ?? null) ? $config['fields'] : [],
        ];
    }

    /**
     * Convert a snake_case or kebab-case field name to a human-readable label.
     *
     * @param string $name Raw field name
     * @return string Human-readable label
     */
    public static function humanize(string $name): string
    {
        $name = str_replace(['-', '_'], ' ', $name);
        return ucfirst(trim($name));
    }
}
