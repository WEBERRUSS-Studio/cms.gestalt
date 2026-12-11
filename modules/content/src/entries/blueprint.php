<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - blueprint
 *
 * Defines field schemas for collections. Parses blueprint definitions,
 * validates entry data, and generates form schemas for the admin panel.
 */

class Blueprint
{
    /**
     * Get the field type registry instance.
     * Extensions can add custom types via FieldRegistry::instance()->register().
     *
     * @return FieldRegistry
     */
    public static function registry(): FieldRegistry
    {
        FieldTypes::register(); // the module arms its own types at its point of need (ARCH-03)
        return FieldRegistry::instance();
    }

    /**
     * Check if a field type is registered.
     *
     * @param string $type Field type name.
     * @return bool True if registered.
     */
    public static function hasFieldType(string $type): bool
    {
        FieldTypes::register();
        return FieldRegistry::instance()->has($type);
    }

    /**
     * Get the default configuration for a field type.
     *
     * @param string $type Field type name.
     * @return array|null Type config or null if not registered.
     */
    public static function fieldTypeConfig(string $type): ?array
    {
        FieldTypes::register();
        return FieldRegistry::instance()->get($type);
    }

    /**
     * Parsed field definitions.
     */
    protected array $fields = [];

    /**
     * Field visibility conditions (field_name => condition array).
     * Populated during parse() from 'if' keys in field definitions.
     */
    protected array $fieldConditions = [];

    /**
     * Fields to include in full-text search.
     * If empty, all text-based fields are searchable.
     */
    protected array $searchFields = [];

    /**
     * Fields to exclude when cloning entries to a new locale.
     * When null, defaults to ['date', 'slug'] in Entry::cloneToLocale().
     */
    protected ?array $cloneExcludes = null;

    /**
     * Constructor.
     *
     * @param array $config blueprint configuration array
     */
    public function __construct(array $config = [])
    {
        if (!empty($config)) {
            $this->parse($config);
        }
    }

    /**
     * Parse blueprint configuration and build field definitions.
     *
     * Handles both full blueprint arrays and simple field name lists
     * for backward compatibility.
     *
     * @param array $config Raw blueprint configuration
     * @return self
     */
    public function parse(array $config): self
    {
        $this->fields = [];

        // Parse searchFields configuration if present
        if (isset($config['searchFields']) && is_array($config['searchFields'])) {
            $this->searchFields = $config['searchFields'];
        }

        // Parse cloneExcludes configuration if present
        if (isset($config['cloneExcludes']) && is_array($config['cloneExcludes'])) {
            $this->cloneExcludes = $config['cloneExcludes'];
        }

        // Expand field group extends (top-level key, sibling of fields:)
        $config = FieldGroupRegistry::instance()->expand($config);

        // Extract fields from config - support both 'fields' key and direct array
        $rawFields = $config['fields'] ?? $config;

        if (empty($rawFields)) {
            return $this;
        }

        // Check if this is a simple field names array (backward compat)
        $isSimple = $this->isSimpleFieldsArray($rawFields);

        if ($isSimple) {
            foreach ($rawFields as $fieldName) {
                if (is_string($fieldName)) {
                    $this->fields[$fieldName] = $this->makeFieldDefinition($fieldName, ['type' => 'text']);
                }
            }
        } else {
            foreach ($rawFields as $name => $definition) {
                // If value is a string, treat as simple field name
                if (is_string($name) && is_string($definition)) {
                    $this->fields[$definition] = $this->makeFieldDefinition($definition, ['type' => 'text']);
                    continue;
                }

                // Full blueprint definition
                if (is_array($definition)) {
                    // Extract 'if' condition before building field definition
                    if (isset($definition['if'])) {
                        $this->fieldConditions[$name] = ConditionEvaluator::normalize($definition['if']);
                    }
                    $this->fields[$name] = $this->makeFieldDefinition($name, $definition);
                }
            }
        }

        return $this;
    }

    /**
     * Check if the config array is a simple list of field names.
     *
     * @param array $fields Configuration array
     * @return bool True if all values are strings (simple field names)
     */
    protected function isSimpleFieldsArray(array $fields): bool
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
    protected function makeFieldDefinition(string $name, array $config): array
    {
        $type = strtolower($config['type'] ?? 'text');

        // Fallback to text if type is not supported
        if (!self::hasFieldType($type)) {
            $type = 'text';
        }

        $typeDefaults = self::fieldTypeConfig($type);

        return [
            'name'        => $name,
            'type'        => $type,
            'label'       => $config['label'] ?? $this->humanize($name),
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
    protected function humanize(string $name): string
    {
        $name = str_replace(['-', '_'], ' ', $name);
        return ucfirst(trim($name));
    }

    /**
     * Get all field definitions.
     *
     * @return array Array of field definition arrays
     */
    public function fields(): array
    {
        return $this->fields;
    }

    /**
     * Get a single field definition by name.
     *
     * @param string $name field name
     * @return array|null field definition or null if not found
     */
    public function field(string $name): ?array
    {
        return $this->fields[$name] ?? null;
    }

    /**
     * Get the type for a field.
     *
     * @param string $name field name
     * @return string field type, defaults to 'text' if field not found
     */
    public function fieldType(string $name): string
    {
        $field = $this->field($name);
        return $field ? $field['type'] : 'text';
    }

    /**
     * Get the human-readable label for a field.
     *
     * @param string $name field name
     * @return string field label, humanized name if not found
     */
    public function fieldLabel(string $name): string
    {
        $field = $this->field($name);
        return $field ? $field['label'] : $this->humanize($name);
    }

    /**
     * Check if a field is required.
     *
     * @param string $name field name
     * @return bool True if the field is required
     */
    public function isRequired(string $name): bool
    {
        $field = $this->field($name);
        return $field ? (bool) $field['required'] : false;
    }

    /**
     * Whether this field may borrow the default-locale value when this
     * locale's file does not carry it (v1.3 TASK-10).
     *
     * True unless the blueprint declares `fallback: false` for the field —
     * a field not in the blueprint falls back, matching the pre-config
     * behavior the product shipped with.
     */
    public function fieldFallback(string $name): bool
    {
        $field = $this->field($name) ?? $this->field(strtolower($name));
        return $field === null ? true : (bool) $field['fallback'];
    }

    /**
     * Get the default value for a field.
     *
     * @param string $name field name
     * @return mixed Default value or null if field not found
     */
    public function defaultValue(string $name): mixed
    {
        $field = $this->field($name);
        return $field ? $field['default'] : null;
    }

    /**
     * Get the options for select/multiselect fields.
     *
     * @param string $name field name
     * @return array Associative array of option values => labels
     */
    public function options(string $name): array
    {
        $field = $this->field($name);
        return $field ? $field['options'] : [];
    }

    /**
     * Get the help text for a field.
     *
     * @param string $name field name
     * @return string Help text
     */
    public function helpText(string $name): string
    {
        $field = $this->field($name);
        return $field ? $field['help'] : '';
    }

    /**
     * Get the placeholder text for a field.
     *
     * @param string $name field name
     * @return string Placeholder text
     */
    public function placeholder(string $name): string
    {
        $field = $this->field($name);
        return $field ? $field['placeholder'] : '';
    }

    /**
     * Check if a field is hidden.
     *
     * @param string $name field name
     * @return bool True if the field is hidden
     */
    public function isHidden(string $name): bool
    {
        $field = $this->field($name);
        return $field ? (bool) $field['hidden'] : false;
    }

    /**
     * Check if a field is visible based on its condition and entry data.
     *
     * @param string $name field name
     * @param array<string, mixed> $data Entry data for condition evaluation
     * @return bool True if the field should be visible
     */
    public function isVisible(string $name, array $data): bool
    {
        if (!isset($this->fieldConditions[$name])) {
            return true;
        }
        return ConditionEvaluator::evaluate($this->fieldConditions[$name], $this->conditionData($data));
    }

    /**
     * Cast posted values to the field's declared type before evaluation.
     *
     * The same condition is evaluated against two shapes: a saved entry
     * carries YAML-typed values (true, 7), a panel save posts FormData
     * strings ("1" for a checked checkbox, "7"). Without the cast,
     * `show_author === true` reads false on the posted shape and the save
     * path silently strips the conditionally-shown field's value — measured
     * 2026-12-11. The cast is about form encoding only: string fields stay
     * strict, and the ConditionEvaluator comparisons are untouched.
     * (The cast itself lives in ConditionEvaluator::castValue() so the
     * panel's JS mirror has one contract table to match — blueprint.php is
     * a QUALITY-08 split candidate and must not gain a subsystem.)
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function conditionData(array $data): array
    {
        $typed = [];
        foreach ($data as $name => $value) {
            $field = $this->fields[$name] ?? null;
            $typed[$name] = $field === null
                ? $value
                : ConditionEvaluator::castValue($value, (string) $field['type']);
        }
        return $typed;
    }

    /**
     * Get the visibility condition for a field.
     *
     * @param string $name field name
     * @return array|null The condition array or null if no condition
     */
    public function fieldCondition(string $name): ?array
    {
        return $this->fieldConditions[$name] ?? null;
    }

    /**
     * Check if a field is readonly.
     *
     * @param string $name field name
     * @return bool True if the field is readonly
     */
    public function isReadonly(string $name): bool
    {
        $field = $this->field($name);
        return $field ? (bool) $field['readonly'] : false;
    }

    /**
     * Get the input width for a field.
     *
     * @param string $name field name
     * @return string Width value (e.g. '100%', '50%')
     */
    public function width(string $name): string
    {
        $field = $this->field($name);
        return $field ? $field['width'] : '100%';
    }

    /**
     * Get field names in definition order.
     *
     * @return array Array of field name strings
     */
    public function fieldNames(): array
    {
        return array_keys($this->fields);
    }

    /**
     * Check if a field exists in the blueprint.
     *
     * @param string $name field name
     * @return bool True if the field is defined
     */
    public function hasField(string $name): bool
    {
        return isset($this->fields[$name]);
    }

    /**
     * Get the number of defined fields.
     *
     * @return int field count
     */
    public function count(): int
    {
        return count($this->fields);
    }

    /**
     * Validate entry data against the blueprint schema.
     *
     * The rules themselves live in `BlueprintValidator` (QUALITY-08 split #3):
     * they change when a field type gains or loses a constraint, while this file
     * changes when the blueprint FORMAT changes. This stays the public contract
     * (decision 0031 § 2) and hands the field definitions to the validator.
     *
     * @param array $data entry data to validate
     * @return array Result with 'valid' (bool) and 'errors' (array of messages)
     */
    public function validate(array $data): array
    {
        return (new BlueprintValidator($this->fields))->validate($data);
    }

    /**
     * Validate entry data against all blueprint field definitions.
     * This is the public entry point for blueprint-driven validation.
     *
     * @param array $data Entry data to validate
     * @return array Result with 'valid' (bool) and 'errors' (array of messages)
     */
    public function validateEntryData(array $data): array
    {
        // Server-side conditional field validation: strip values for fields
        // whose 'if' conditions evaluate to false. This prevents clients from
        // submitting data for conditionally-hidden fields.
        $data = $this->filterConditionalFields($data);

        return $this->validate($data);
    }

    /**
     * Filter entry data by removing values for conditionally-hidden fields.
     *
     * Fields with an 'if' condition that evaluates to false are stripped
     * from the data array, preventing clients from bypassing client-side
     * visibility logic via direct API calls.
     *
     * @param array<string, mixed> $data Entry data to filter
     * @return array<string, mixed> Filtered data with hidden field values removed
     */
    public function filterConditionalFields(array $data): array
    {
        $typed = $this->conditionData($data);
        foreach ($this->fieldConditions as $fieldName => $condition) {
            if (!isset($data[$fieldName])) {
                continue;
            }

            // Evaluate the condition against the type-aware data
            if (!ConditionEvaluator::evaluate($condition, $typed)) {
                // Field is conditionally hidden — strip its value
                unset($data[$fieldName]);
            }
        }

        return $data;
    }

    /**
     * Sanitize entry data according to blueprint field type rules.
     *
     * @param array $data Raw entry data to sanitize
     * @return array Sanitized entry data
     */
    public function sanitizeEntryData(array $data): array
    {
        $sanitized = [];

        foreach ($data as $fieldName => $value) {
            $field = $this->field($fieldName);
            if ($field !== null) {
                $sanitized[$fieldName] = $this->sanitizeField($fieldName, $value, $field);
            } else {
                // Fall back to generic sanitization for unknown fields
                if (is_string($value)) {
                    $sanitized[$fieldName] = Sanitizer::string($value, 500);
                } elseif (is_array($value)) {
                    $sanitized[$fieldName] = array_map(function ($v) {
                        return is_string($v) ? Sanitizer::string($v, 255) : $v;
                    }, $value);
                } else {
                    $sanitized[$fieldName] = $value;
                }
            }
        }

        return $sanitized;
    }

    /**
     * Sanitize a single field value based on its blueprint type.
     *
     * @param string $name Field name
     * @param mixed $value Raw value
     * @param array $field Field definition
     * @return mixed Sanitized value
     */
    protected function sanitizeField(string $name, mixed $value, array $field): mixed
    {
        if ($value === null || $value === '') {
            return $value;
        }

        if (!is_string($value)) {
            return $value;
        }

        return match ($field['type']) {
            // Decision 0035: a content field is Markdown — stored as typed.
            // The renderer (Str::markdown) is the single place that decides
            // what becomes markup, and it decides by escaping; the old
            // Sanitizer::html() allowlist here rewrote what an editor typed
            // and was shown as literal text either way. 'html' and 'content'
            // get no arm: neither is a registered type, so
            // makeFieldDefinition() normalises a declaration of either to
            // 'text' (pinned by ContentFieldIsMarkdownTest).
            'markdown' => $value,
            'slug' => strtolower(preg_replace('/[^a-z0-9-]/', '-', preg_replace('/\s+/', '-', strtolower(trim($value))))),
            'email' => filter_var(trim($value), FILTER_SANITIZE_EMAIL),
            'url' => filter_var(trim($value), FILTER_SANITIZE_URL),
            'image' => Sanitizer::safeUrl($value) ?: '',
            'number', 'text' => $value,
            'date' => $value,
            default => Sanitizer::string($value, 65535),
        };
    }

    /**
     * Get the list of field names to include in full-text search.
     * Returns configured searchFields, or falls back to all text-based fields.
     *
     * @return array List of field name strings
     */
    public function searchFields(): array
    {
        if (!empty($this->searchFields)) {
            return $this->searchFields;
        }

        // Default to all text-based field types
        $textualTypes = ['text', 'textarea', 'markdown', 'title', 'content', 'excerpt'];
        $fields = [];
        foreach ($this->fields as $name => $field) {
            if (in_array($field['type'], $textualTypes, true)) {
                $fields[] = $name;
            }
        }

        return $fields;
    }

    /**
     * Get the list of fields to exclude when cloning entries to a new locale.
     *
     * @return array|null List of field names to exclude, or null to use defaults.
     */
    public function cloneExcludes(): ?array
    {
        return $this->cloneExcludes;
    }

    /**
     * Generate a form schema for the admin panel.
     *
     * Returns a structured array describing each field's input type,
     * label, constraints, and metadata for rendering in the admin UI.
     *
     * @return array Form schema suitable for JSON serialization
     */
    public function formSchema(): array
    {
        $schema = [];

        foreach ($this->fields as $name => $field) {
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
            if (isset($this->fieldConditions[$name])) {
                $schema[$name]['if'] = $this->fieldConditions[$name];
            }

            // Add type-specific properties
            match ($field['type']) {
                'select', 'multiselect' => $schema[$name]['options'] = $this->formatOptions($field['options']),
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
                'structure' => $schema[$name]['fields'] = $this->structureSubSchema($field),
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
    private function structureSubSchema(array $field): array
    {
        $out = [];
        foreach ($field['fields'] ?? [] as $subName => $subConfig) {
            if (!is_array($subConfig)) {
                // `sub: text` shorthand - a bare type name.
                $subConfig = ['type' => (string) $subConfig];
            }
            $def = $this->makeFieldDefinition((string) $subName, $subConfig);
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
                $entry['options'] = $this->formatOptions($def['options']);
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
    protected function formatOptions(array $options): array
    {
        $formatted = [];

        foreach ($options as $value => $label) {
            // If label is a string key (simple list), humanize it
            if (is_int($value)) {
                $value = (string) $label;
                $label = $this->humanize($value);
            }

            $formatted[] = [
                'value' => (string) $value,
                'label' => is_string($label) ? $label : $this->humanize((string) $value),
            ];
        }

        return $formatted;
    }

    /**
     * Create a blueprint from a simple list of field names.
     *
     * Backward compatibility method that converts field name strings
     * into full blueprint definitions with 'text' type.
     *
     * @param array $fieldNames Array of field name strings
     * @return self New blueprint instance
     */
    public static function fromSimpleFields(array $fieldNames): self
    {
        $blueprint = new self();
        foreach ($fieldNames as $name) {
            if (is_string($name)) {
                $blueprint->fields[$name] = $blueprint->makeFieldDefinition($name, ['type' => 'text']);
            }
        }
        return $blueprint;
    }

    /**
     * Create a default blueprint with common content fields.
     *
     * @return self blueprint with title, date, excerpt, and content fields
     */
    public static function default(): self
    {
        return new self([
            'fields' => [
                'title'   => ['type' => 'text', 'label' => 'Title', 'required' => true],
                'date'    => ['type' => 'date', 'label' => 'Date'],
                'excerpt' => ['type' => 'textarea', 'label' => 'Excerpt'],
                'content' => ['type' => 'markdown', 'label' => 'content'],
            ],
        ]);
    }

    /**
     * Merge another blueprint into this one.
     *
     * Fields from $other override existing fields with the same name.
     *
     * @param Blueprint $other blueprint to merge
     * @return self
     */
    public function merge(Blueprint $other): self
    {
        $this->fields = array_merge($this->fields, $other->fields);
        return $this;
    }

    /**
     * Add a single field to the blueprint.
     *
     * @param string $name field name
     * @param array $config field configuration
     * @return self
     */
    public function addField(string $name, array $config): self
    {
        $this->fields[$name] = $this->makeFieldDefinition($name, $config);
        return $this;
    }

    /**
     * Remove a field from the blueprint.
     *
     * @param string $name field name
     * @return self
     */
    public function removeField(string $name): self
    {
        unset($this->fields[$name]);
        return $this;
    }

    /**
     * Get fields filtered by type.
     *
     * @param string $type field type to filter by
     * @return array Filtered field definitions
     */
    public function fieldsByType(string $type): array
    {
        $type = strtolower($type);
        return array_filter($this->fields, fn ($f) => $f['type'] === $type);
    }

    /**
     * Get only the required fields.
     *
     * @return array Required field definitions
     */
    public function requiredFields(): array
    {
        return array_filter($this->fields, fn ($f) => (bool) $f['required']);
    }

    /**
     * Calculate the completion percentage for a content object based on
     * weighted blueprint fields.
     *
     * Required fields are weighted 1.0, optional fields 0.5.
     * Hidden/internal fields (prefixed with ___) are excluded.
     *
     * @param Content $content The content object to evaluate.
     * @return int Completion percentage (0-100).
     */
    public function calculateCompletion(Content $content): int
    {
        $totalWeight = 0.0;
        $filledWeight = 0.0;

        foreach ($this->fields as $name => $field) {
            // Skip hidden/internal fields
            if (str_starts_with($name, '___')) {
                continue;
            }

            $weight = $field['required'] ? 1.0 : 0.5;
            $totalWeight += $weight;

            $value = $content->get($name);
            if ($value !== null && $value !== '' && $value !== false) {
                $filledWeight += $weight;
            }
        }

        if ($totalWeight <= 0.0) {
            return 100;
        }

        return (int) round(($filledWeight / $totalWeight) * 100);
    }

    /**
     * Export the blueprint configuration as a raw array.
     *
     * Useful for serializing the blueprint back to YAML.
     *
     * @return array Exportable configuration array
     */
    public function export(): array
    {
        $output = [];

        foreach ($this->fields as $name => $field) {
            $output[$name] = [
                'type'        => $field['type'],
                'label'       => $field['label'] !== $this->humanize($name) ? $field['label'] : null,
                'required'    => $field['required'] ? true : null,
                'default'     => $field['default'] !== (self::fieldTypeConfig($field['type'])['default'] ?? null) ? $field['default'] : null,
                'placeholder' => $field['placeholder'] !== '' ? $field['placeholder'] : null,
                'options'     => !empty($field['options']) ? $field['options'] : null,
                'help'        => $field['help'] !== '' ? $field['help'] : null,
                'width'       => $field['width'] !== '100%' ? $field['width'] : null,
                'pattern'     => $field['pattern'] !== '' ? $field['pattern'] : null,
                'min'         => $field['min'],
                'max'         => $field['max'],
                'maxlength'   => $field['maxlength'],
                'readonly'    => $field['readonly'] ? true : null,
                'hidden'      => $field['hidden'] ? true : null,
            ];

            // Remove null entries for cleaner output
            $output[$name] = array_filter($output[$name], fn ($v) => $v !== null);
        }

        return $output;
    }
}
