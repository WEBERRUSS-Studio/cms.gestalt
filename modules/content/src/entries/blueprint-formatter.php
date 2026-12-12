<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - blueprint formatter
 *
 * GODFILE-04 split: the schema/format side of `Blueprint` — how normalized
 * field definitions become the form payload the panel and the API render.
 * Bodies moved VERBATIM; the two pieces of state formSchema reads (the
 * fields and their conditions) arrive as parameters, exactly the shape
 * BlueprintValidator took its state in.
 */
class BlueprintFormatter
{
    /**
     * The form schema of a blueprint's fields.
     *
     * @param array $fields Normalized field definitions, as Blueprint::fields() hands them over
     * @param array $fieldConditions Field conditions, as Blueprint::fieldCondition() reads them
     */
    public static function formSchema(array $fields, array $fieldConditions): array
    {
        $schema = [];

        foreach ($fields as $name => $field) {
            // Skip hidden fields in form output
            if ($field['hidden']) {
                continue;
            }

            $schema[$name] = [
                'type'        => $field['input'],
                // Semantic blueprint type ('image', 'markdown', …) — 'type' above
                // is the input widget ('file', 'textarea') and loses this info.
                'fieldType'   => $field['type'],
                'label'       => $field['label'],
                'name'        => $name,
                'required'    => $field['required'],
                'placeholder' => $field['placeholder'],
                'help'        => $field['help'],
                'width'       => $field['width'],
                'readonly'    => $field['readonly'],
                'default'     => $field['default'],
            ];

            // Include visibility condition if defined
            if (isset($fieldConditions[$name])) {
                $schema[$name]['if'] = $fieldConditions[$name];
            }

            // Add type-specific properties
            match ($field['type']) {
                'select', 'multiselect' => $schema[$name]['options'] = self::formatOptions($field['options']),
                'number' => $schema[$name] = array_merge($schema[$name], [
                    'min' => $field['min'],
                    'max' => $field['max'],
                ]),
                'email' => $schema[$name]['inputmode'] = 'email',
                'url'   => $schema[$name]['inputmode'] = 'url',
                'markdown' => $schema[$name]['editor'] = 'markdown',
                // A declared accept wins over the type default.
                'image' => $schema[$name]['accept'] = $field['accept'] !== '' ? $field['accept'] : 'image/*',
                'file' => $schema[$name]['accept'] = $field['accept'] !== '' ? $field['accept'] : '*/*',
                'blocks' => $schema[$name]['type'] = 'blocks',
                // A structure field is a container: without its sub-fields the
                // form renders an empty block list and the data behind it is
                // uneditable (measured in E31: both footer structure fields
                // arrived as data-structure-fields="[]", 0 blocks).
                'structure' => $schema[$name]['fields'] = self::structureSubSchema($field),
                default   => null,
            };

            if ($field['pattern']) {
                $schema[$name]['pattern'] = $field['pattern'];
            }

            if ($field['maxlength']) {
                $schema[$name]['maxlength'] = $field['maxlength'];
            }
        }

        return $schema;
    }

    /**
     * Sub-field schema of a structure field, as a JSON list.
     *
     * The panel iterates structureFields.forEach(), so the payload must be a
     * list and every entry must carry name/type/label - an associative array
     * would encode as a JSON object and the loop would not run.
     *
     * @param array $field Field definition (already normalized)
     * @return array List of sub-field schemas
     */
    private static function structureSubSchema(array $field): array
    {
        $out = [];
        foreach ($field['fields'] ?? [] as $subName => $subConfig) {
            if (!is_array($subConfig)) {
                // `sub: text` shorthand - a bare type name.
                $subConfig = ['type' => (string) $subConfig];
            }
            $def = BlueprintParser::makeFieldDefinition((string) $subName, $subConfig);
            $entry = [
                'name'        => (string) $subName,
                'type'        => $def['input'],
                'fieldType'   => $def['type'],
                'label'       => $def['label'],
                'required'    => $def['required'],
                'placeholder' => $def['placeholder'],
                'help'        => $def['help'],
                'default'     => $def['default'],
            ];
            if ($def['type'] === 'select' || $def['type'] === 'multiselect') {
                $entry['options'] = self::formatOptions($def['options']);
            }
            $out[] = $entry;
        }
        return $out;
    }

    /**
     * Format options for select fields into label-value pairs.
     *
     * @param array $options Raw options array
     * @return array Formatted options for the frontend
     */
    public static function formatOptions(array $options): array
    {
        $formatted = [];

        foreach ($options as $value => $label) {
            // If label is a string key (simple list), humanize it
            if (is_int($value)) {
                $value = (string) $label;
                $label = BlueprintParser::humanize($value);
            }

            $formatted[] = [
                'value' => (string) $value,
                'label' => is_string($label) ? $label : BlueprintParser::humanize((string) $value),
            ];
        }

        return $formatted;
    }
}
