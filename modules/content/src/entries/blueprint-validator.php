<?php

declare(strict_types=1);

namespace gestalt;

/**
 * The validation seam of `Blueprint`, split out of it (QUALITY-08 split #3).
 *
 * Chosen by WHY IT CHANGES, not by size: everything here changes for
 * rule reasons — a field type gains a constraint, the `accept` list grows, a
 * message is reworded. `Blueprint` itself changes for format reasons (how a
 * `_config.yml` blueprint is parsed and normalized) and for accessor reasons
 * (a new field property). Before the split all three reasons shared one
 * 1 324-line file; the rule block carried exactly one piece of Blueprint state
 * (`$fields`) plus the two accept-rule constants, and one caller.
 *
 * Bodies moved VERBATIM: protected stays protected, the messages are the
 * existing contract, and `Blueprint::validate()` / `validateEntryData()` keep
 * their signatures and their FQCN (decision 0031 § 2). The characterization
 * net is the existing blueprint suite; `BlueprintValidatorTest` covers the seam
 * directly.
 */
class BlueprintValidator
{
    /** @param array<string, array> $fields normalized field definitions, as `Blueprint::fields()` hands them over */
    public function __construct(private array $fields)
    {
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

        // The scheduled-publishing door (EDT-02, Decision 0075): scheduling is
        // declaration-driven — a status of "scheduled" needs a publish_at the
        // blueprint declared. This is the one seam every caller passes (the
        // endpoints validate here, not only the model), so the refusal rides
        // every transport and the cron leg only ever meets the field where
        // the blueprint promised it.
        if (isset($data['status'])
            && strtolower(trim((string) $data['status'])) === 'scheduled'
            && !isset($this->fields['publish_at'])) {
            $errors['status'][]
                = 'Scheduling needs a publish_at field; this collection does not declare one.';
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
            'datetime' => $this->validateDatetimeType($label, $value, $errors),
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
        if (!is_string($value) || $value === '') {
            return;
        }

        $value = trim($value);

        // Accept YYYY-MM-DD or ISO 8601 date formats. The three date parts are
        // captured, not just matched: the calendar check below needs them.
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})(T\d{2}:\d{2}(:\d{2})?)?$/', $value, $m) !== 1) {
            $errors[] = "{$label} must be a valid date in YYYY-MM-DD format.";
            return;
        }

        // QUALITY-24: this used to be `@strtotime($value) === false`, and
        // strtotime() answers a different question than "does this day exist" —
        // it rolls an impossible day over (2024-02-31 became 2024-03-02) and the
        // entry saved with a date that never happened. `checkdate()` is the
        // primitive built for the actual claim: (month, day, year).
        if (!checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            $errors[] = "{$label} is not a valid calendar date.";
        }
    }

    /**
     * The datetime type (EDT-02, Decision 0075): `YYYY-MM-DDTHH:MM` with a
     * seconds part tolerated — the wall time as written, no timezone stored
     * and none implied. The calendar check is the same checkdate() primitive
     * the date type's QUALITY-24 fix established; the time part is shape-
     * checked, and `T25:99` is as refused as `2024-02-31` is.
     */
    protected function validateDatetimeType(string $label, mixed $value, array &$errors): void
    {
        if (!is_string($value) || $value === '') {
            return;
        }

        $value = trim($value);

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})(:\d{2})?$/', $value, $m) !== 1) {
            $errors[] = "{$label} must be a valid datetime in YYYY-MM-DDTHH:MM format.";
            return;
        }

        if (!checkdate((int) $m[2], (int) $m[3], (int) $m[1])
            || (int) $m[4] > 23 || (int) $m[5] > 59) {
            $errors[] = "{$label} is not a valid calendar datetime.";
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

        // EDT-03 (Decision 0077): the value may be the bare path or the
        // additive JSON shape {"path": …, "focus": [x, y]} — the path is
        // validated as before, the focus as normalized 0..1 coordinates.
        $path = $value;
        if (str_starts_with(trim($value), '{')) {
            $decoded = json_decode(trim($value), true);
            if (!is_array($decoded) || !isset($decoded['path']) || !is_string($decoded['path'])) {
                $errors[] = "{$label} must be a valid image URL or filename.";
                return;
            }
            $path = trim($decoded['path']);
            if (isset($decoded['focus'])) {
                $focus = $decoded['focus'];
                if (!is_array($focus) || count($focus) !== 2
                    || !is_numeric($focus[0]) || !is_numeric($focus[1])
                    || (float) $focus[0] < 0 || (float) $focus[0] > 1
                    || (float) $focus[1] < 0 || (float) $focus[1] > 1) {
                    $errors[] = "{$label} focus must be two numbers between 0 and 1.";
                }
            }
        }

        $isUrl = filter_var($path, FILTER_VALIDATE_URL) !== false;
        $isFilename = preg_match('/^[a-zA-Z0-9_\-\/.]+\.(jpg|jpeg|png|gif|svg|webp|avif)$/i', $path);

        if (!$isUrl && !$isFilename) {
            $errors[] = "{$label} must be a valid image URL or filename.";
            return;
        }

        $accept = trim((string) ($field['accept'] ?? ''));
        if ($accept !== '' && !$this->acceptAllows($accept, $path, 'image')) {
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
            $errors[] = self::optionDoorMessage($label);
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
                $errors[] = self::optionDoorMessage($label, $item);
                break;
            }
        }
    }

    /**
     * The select/multiselect rejection names the door: the option set lives in
     * the collection's blueprint, an admin act — not a raw "invalid value"
     * (EDT-08, Decision 0083). Two languages, picked by the editor's locale;
     * these are the only server-side validation messages that carry a table —
     * the house shape keeps every other one English-by-default.
     */
    private static function optionDoorMessage(string $label, ?string $item = null): string
    {
        $de = Locale::current() === 'de';
        if ($item !== null) {
            return $de
                ? "{$label} enthält {$item}, das nicht zu den erlaubten Optionen gehört — der Options-Satz lebt in der Collection-Blueprint; bitte den Site-Admin, ihn zu ergänzen."
                : "{$label} contains {$item}, which is not one of the allowed options — the option set lives in the collection's blueprint; ask the site admin to add it.";
        }
        return $de
            ? "{$label} ist keine der erlaubten Optionen — der Options-Satz lebt in der Collection-Blueprint; bitte den Site-Admin, ihn zu ergänzen."
            : "{$label} is not one of the allowed options — the option set lives in the collection's blueprint; ask the site admin to add it.";
    }
}
