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
                        $this->fieldConditions[$name] = $definition['if'];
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
        return ConditionEvaluator::evaluate($this->fieldConditions[$name], $data);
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
     * Checks required fields, type constraints, patterns, min/max values,
     * and option membership for select fields.
     *
     * @param array $data entry data to validate
     * @return array Result with 'valid' (bool) and 'errors' (array of messages)
     */
    public function validate(array $data): array
    {
        $errors = [];

        foreach ($this->fields as $name => $field) {
            $value = $data[$name] ?? null;

            // Required check — null, empty string, and empty array all count as missing
            if ($field['required']) {
                if ($value === null || $value === '' || (is_array($value) && empty($value))) {
                    $errors[$name] = "{$field['label']} is required.";
                    continue;
                }
            }

            // Skip further validation if value is empty and not required
            if ($value === null || $value === '' || (is_array($value) && empty($value))) {
                continue;
            }

            // Type-specific validation — returns indexed array of error messages
            $fieldErrors = $this->validateField($name, $field, $value);
            if (!empty($fieldErrors)) {
                // Prefix each error with the field name for consistent format
                foreach ($fieldErrors as $err) {
                    $errors[$name][] = $err;
                }
            }
        }

        // Normalize: convert nested arrays to flat indexed array for consistency
        $normalized = [];
        foreach ($errors as $field => $messages) {
            if (is_array($messages)) {
                foreach ($messages as $msg) {
                    $normalized[] = "{$field}: {$msg}";
                }
            } else {
                $normalized[] = $messages;
            }
        }

        return [
            'valid'  => empty($normalized),
            'errors' => $normalized,
            // E34: the flat list is a message for a human - a required error carries the
            // label ("Telefon is required."), a type error carries the field name
            // ("phone: must be…"). Neither maps back to a control. The keyed map is
            // what a client needs in order to mark the field that failed.
            'fieldErrors' => normalizeFieldErrors($errors),
        ];
    }

    /**
     * Validate a single field value against its definition.
     *
     * @param string $name field name
     * @param array $field field definition
     * @param mixed $value field value
     * @return array Array of error messages (may be empty)
     */
    protected function validateField(string $name, array $field, mixed $value): array
    {
        $errors = [];
        $type = $field['type'];
        $label = $field['label'];

        match ($type) {
            'email' => $this->validateEmail($label, $value, $errors),
            'url'   => $this->validateUrl($label, $value, $errors),
            'number' => $this->validateNumber($label, $value, $field, $errors),
            'select' => $this->validateSelect($label, $value, $field, $errors),
            'multiselect' => $this->validateMultiSelect($label, $value, $field, $errors),
            'date'  => $this->validateDateType($label, $value, $errors),
            'image' => $this->validateImageType($label, $value, $errors, $field),
            'file'  => $this->validateFileType($label, $value, $errors, $field),
            'tel'   => $this->validateTelType($label, $value, $errors),
            'markdown' => null, /* No max length for markdown */
            'tags'    => null, /* Tags are stored as array or comma-string — no type constraint */
            'blocks'  => null, /* Blocks are stored as JSON string or array — no type constraint */
            'structure' => $this->validateStructureType($label, $value, $field, $errors),
            default   => $this->validateDefaultType($label, $name, $value, $errors),
        };

        // Name-based validation overrides for special field names
        $this->applyNameBasedValidation($name, $value, $errors);

        // Pattern validation
        if ($field['pattern'] && is_string($value)) {
            if (!preg_match($field['pattern'], $value)) {
                $errors[] = "{$label} does not match the required format.";
            }
        }

        // Maxlength validation
        if ($field['maxlength'] && is_string($value)) {
            if (mb_strlen($value) > (int) $field['maxlength']) {
                $errors[] = "{$label} must not exceed {$field['maxlength']} characters.";
            }
        }

        return $errors;
    }

    /**
     * Validate a date field value.
     */
    protected function validateDateType(string $label, mixed $value, array &$errors): void
    {
        if (is_string($value) && $value !== '') {
            $value = trim($value);
            // Accept YYYY-MM-DD or ISO 8601 date formats
            if (!preg_match('/^\d{4}-\d{2}-\d{2}(T\d{2}:\d{2}(:\d{2})?)?$/', $value)) {
                $errors[] = "{$label} must be a valid date in YYYY-MM-DD format.";
            } elseif (@strtotime($value) === false) {
                $errors[] = "{$label} is not a valid calendar date.";
            }
        }
    }

    /**
     * Validate an image field value (must be a valid filename or URL).
     *
     * When the field declares `accept`, the value must also match it: the
     * attribute used to be decorative — it was written onto the input and
     * nothing checked it on save (task E29).
     */
    protected function validateImageType(string $label, mixed $value, array &$errors, array $field = []): void
    {
        if (!is_string($value) || $value === '') {
            return;
        }

        $isUrl = filter_var($value, FILTER_VALIDATE_URL) !== false;
        $isFilename = preg_match('/^[a-zA-Z0-9_\-\/.]+\.(jpg|jpeg|png|gif|svg|webp|avif)$/i', $value);

        if (!$isUrl && !$isFilename) {
            $errors[] = "{$label} must be a valid image URL or filename.";
            return;
        }

        $accept = trim((string) ($field['accept'] ?? ''));
        if ($accept !== '' && !$this->acceptAllows($accept, $value, 'image')) {
            $errors[] = "{$label} must match the accepted types: {$accept}.";
        }
    }

    /**
     * Validate a file field value. A file field has no family of its own, so
     * only an explicit `accept` constrains it.
     */
    protected function validateFileType(string $label, mixed $value, array &$errors, array $field = []): void
    {
        if (!is_string($value) || trim($value) === '') {
            return;
        }

        $accept = trim((string) ($field['accept'] ?? ''));
        if ($accept !== '' && !$this->acceptAllows($accept, $value, '')) {
            $errors[] = "{$label} must match the accepted types: {$accept}.";
        }
    }

    /**
     * Extension vocabulary behind an `accept` declaration.
     *
     * @var array<string, list<string>>
     */
    private const ACCEPT_MEDIA_EXTENSIONS = [
        'image' => ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg', 'avif', 'bmp', 'tif', 'tiff'],
        'video' => ['mp4', 'webm', 'mov', 'm4v', 'ogv', 'avi'],
        'audio' => ['mp3', 'wav', 'ogg', 'm4a', 'flac', 'aac'],
    ];

    /**
     * Subtypes that arrive as `image/png` and friends.
     *
     * @var array<string, list<string>>
     */
    private const ACCEPT_SUBTYPE_EXTENSIONS = [
        'jpeg' => ['jpg', 'jpeg'],
        'jpg'  => ['jpg', 'jpeg'],
        'png'  => ['png'],
        'gif'  => ['gif'],
        'webp' => ['webp'],
        'avif' => ['avif'],
        'svg'  => ['svg'],
        'pdf'  => ['pdf'],
    ];

    /**
     * Does a value satisfy an `accept` declaration?
     *
     * The declaration uses the HTML accept vocabulary: media ranges
     * ("image/*"), concrete subtypes ("image/png", "application/pdf"), file
     * extensions (".png", ".jpg") or a comma separated union of them.
     *
     * @param string $accept The accept declaration as written in the blueprint.
     * @param mixed  $value  Filename, path or URL.
     * @param string $family Fallback family when the declaration is only a
     *                       bare media range with no usable extension: 'image'
     *                       for image fields, '' when there is no fallback.
     * @return bool
     */
    protected function acceptAllows(string $accept, mixed $value, string $family = ''): bool
    {
        if (!is_string($value) || trim($value) === '') {
            return true;
        }

        // A URL can carry a query string; the extension lives in the path part.
        $path = parse_url($value, PHP_URL_PATH);
        $subject = is_string($path) && $path !== '' ? $path : $value;
        $extension = strtolower(pathinfo($subject, PATHINFO_EXTENSION));

        foreach (array_map('trim', explode(',', $accept)) as $rule) {
            if ($rule === '') {
                continue;
            }

            // ".png" style rule.
            if (str_starts_with($rule, '.')) {
                if ($extension !== strtolower(ltrim($rule, '.'))) {
                    continue;
                }
                return true;
            }

            if (!str_contains($rule, '/')) {
                continue;
            }

            [$mediaType, $subtype] = explode('/', $rule, 2);
            $mediaType = strtolower($mediaType);
            $subtype = strtolower($subtype);

            if ($subtype === '*') {
                if ($extension !== '') {
                    $allowed = self::ACCEPT_MEDIA_EXTENSIONS[$mediaType] ?? [];
                    if (in_array($extension, $allowed, true)) {
                        return true;
                    }
                    continue;
                }
                // No extension to compare against: fall back to the field family.
                if ($family !== '' && $family === $mediaType) {
                    return true;
                }
                continue;
            }

            $allowed = self::ACCEPT_SUBTYPE_EXTENSIONS[$subtype] ?? [];
            if ($allowed !== [] && in_array($extension, $allowed, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Validate a telephone field value.
     *
     * Deliberately permissive about formatting (national styles differ) but
     * not about content: digits with spaces, hyphens, parentheses and a
     * leading plus, 5 to 20 digits.
     */
    protected function validateTelType(string $label, mixed $value, array &$errors): void
    {
        if (!is_string($value) || trim($value) === '') {
            return;
        }

        $value = trim($value);
        if (!preg_match('/^\+?[0-9 ()\/\-]{5,30}$/', $value)) {
            $errors[] = "{$label} must be a phone number: digits with spaces, hyphens, parentheses or a leading +.";
            return;
        }

        $digits = preg_replace('/\D/', '', $value) ?? '';
        if (strlen($digits) < 5 || strlen($digits) > 20) {
            $errors[] = "{$label} must hold between 5 and 20 digits.";
        }
    }

    /**
     * Validate a structure field: a list of blocks, each block an object of the
     * declared sub-fields (E32).
     *
     * Before this branch existed, structure fell through to validateDefaultType
     * and every real value was rejected - "Social Media (Label + Link) must be a
     * string." - so a filled block could never be saved at all.
     */
    protected function validateStructureType(string $label, mixed $value, array $field, array &$errors): void
    {
        if ($value === null || $value === '' || $value === []) {
            return;
        }

        if (!is_array($value)) {
            $errors[] = "{$label} must be a list of blocks.";
            return;
        }

        $subFields = $field['fields'] ?? [];
        foreach ($value as $index => $block) {
            if (!is_array($block)) {
                $errors[] = "{$label} block " . ($index + 1) . " must be a block of fields.";
                continue;
            }
            foreach ($subFields as $subName => $subField) {
                if (empty($subField['required'])) {
                    continue;
                }
                $subValue = $block[$subName] ?? null;
                if ($subValue === null || (is_string($subValue) && trim($subValue) === '')) {
                    $subLabel = $subField['label'] ?? $subName;
                    $errors[] = "{$label} block " . ($index + 1) . ": {$subLabel} is required.";
                }
            }
        }
    }

    /**
     * Validate default field types (text, textarea, etc.): must be a string within max length.
     */
    protected function validateDefaultType(string $label, string $name, mixed $value, array &$errors): void
    {
        if ($value === null || $value === '') {
            return;
        }

        if (!is_string($value) && !is_numeric($value)) {
            $errors[] = "{$label} must be a string.";
        }
    }

    /**
     * Apply name-based validation for well-known field names (title, slug, etc.).
     * This provides backward compatibility for fields typed as 'text' but
     * with content-specific semantics.
     */
    protected function applyNameBasedValidation(string $name, mixed $value, array &$errors): void
    {
        if (!is_string($value) || $value === '') {
            return;
        }

        $lowerName = strtolower($name);

        if ($lowerName === 'title' && mb_strlen($value) > 255) {
            $errors[] = 'Title must not exceed 255 characters.';
        }

        if ($lowerName === 'slug') {
            if (!preg_match('/^[a-z0-9-]+$/', $value)) {
                $errors[] = 'Slug must contain only lowercase letters, numbers, and hyphens.';
            } elseif (mb_strlen($value) > 200) {
                $errors[] = 'Slug must not exceed 200 characters.';
            }
        }

        if ($lowerName === 'excerpt' && mb_strlen($value) > 500) {
            $errors[] = 'Excerpt must not exceed 500 characters.';
        }
    }

    /**
     * Validate email format.
     */
    protected function validateEmail(string $label, mixed $value, array &$errors): void
    {
        if (is_string($value) && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
            $errors[] = "{$label} must be a valid email address.";
        }
    }

    /**
     * Validate URL format.
     */
    protected function validateUrl(string $label, mixed $value, array &$errors): void
    {
        if (is_string($value) && !filter_var($value, FILTER_VALIDATE_URL)) {
            $errors[] = "{$label} must be a valid URL.";
        }
    }

    /**
     * Validate number range and type.
     */
    protected function validateNumber(string $label, mixed $value, array $field, array &$errors): void
    {
        if (!is_numeric($value)) {
            $errors[] = "{$label} must be a number.";
            return;
        }

        $num = (float) $value;

        if ($field['min'] !== null && $num < (float) $field['min']) {
            $errors[] = "{$label} must be at least {$field['min']}.";
        }

        if ($field['max'] !== null && $num > (float) $field['max']) {
            $errors[] = "{$label} must not exceed {$field['max']}.";
        }
    }

    /**
     * Validate select field value is in allowed options.
     */
    protected function validateSelect(string $label, mixed $value, array $field, array &$errors): void
    {
        if (!empty($field['options']) && !array_key_exists($value, $field['options'])) {
            $errors[] = "{$label} has an invalid value.";
        }
    }

    /**
     * Validate multiselect field values are in allowed options.
     */
    protected function validateMultiSelect(string $label, mixed $value, array $field, array &$errors): void
    {
        if (empty($field['options'])) {
            return;
        }

        if (!is_array($value)) {
            $errors[] = "{$label} must be a list of values.";
            return;
        }

        foreach ($value as $item) {
            if (!array_key_exists($item, $field['options'])) {
                $errors[] = "{$label} contains an invalid value: {$item}.";
                break;
            }
        }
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
        foreach ($this->fieldConditions as $fieldName => $condition) {
            if (!isset($data[$fieldName])) {
                continue;
            }

            // Evaluate the condition against the current data
            if (!ConditionEvaluator::evaluate($condition, $data)) {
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
        $blueprint = new static();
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
        return new static([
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
     * @param blueprint $other blueprint to merge
     * @return self
     */
    public function merge(blueprint $other): self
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
