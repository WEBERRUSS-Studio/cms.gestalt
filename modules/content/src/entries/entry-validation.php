<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - entry field validation
 *
 * GODFILE-05 split: the standalone-mode validation rules — the fallback
 * checks for entries without a collection, plus the blueprint delegation
 * for entries with one. Reason: these change when a validation rule
 * changes; the entry's identity and read path do not.
 *
 * The only instance read is the collection, so it arrives as the
 * parameter. Bodies verbatim.
 */
class EntryValidation
{
    /**
     * Validate entry field data. With a collection the blueprint owns the
     * rules (validateEntryData); without one the standalone checks below
     * apply.
     *
     * @param Collection|null $collection The owning collection, if any.
     * @param array<string,mixed> $data Field data to validate.
     * @return array Result with 'valid' (bool) and 'errors' (array of messages)
     */
    public static function fields(?Collection $collection, array $data): array
    {
        if ($collection !== null) {
            $blueprint = $collection->blueprint();
            return $blueprint->validateEntryData($data);
        }

        // Fallback for entries without a collection (standalone mode)
        $errors = [];

        foreach ($data as $fieldName => $value) {
            if (in_array($fieldName, ['title', 'slug']) && ($value === '' || $value === null)) {
                $errors[$fieldName] = "The {$fieldName} field is required.";
                continue;
            }

            if ($fieldName === 'date' && $value !== '') {
                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($value))) {
                    $errors[$fieldName] = 'Date must be in YYYY-MM-DD format.';
                }
            }

            if ($fieldName === 'status' && $value !== '') {
                if (!in_array(strtolower(trim($value)), ['draft', 'published'], true)) {
                    $errors[$fieldName] = 'Status must be either "draft" or "published".';
                }
            }

            if ($fieldName === 'slug') {
                if (!preg_match('/^[a-z0-9_-]+$/', preg_replace('/[^a-z0-9_-]/', '-', strtolower(trim($value))))) {
                    $errors[$fieldName] = 'Slug contains invalid characters.';
                }
            }

            if ($fieldName === 'image' && $value !== '' && $value !== null) {
                if (filter_var(\gestalt\ImageVariants::parseValue($value)['path'], FILTER_VALIDATE_URL) === false) {
                    $errors[$fieldName] = 'Image must be a valid URL.';
                }
            }

            if (in_array($fieldName, ['title', 'excerpt', 'tags'])) {
                // A (string) cast on array fields warns and measures the
                // literal "Array"; the cap counts the joined payload instead.
                $text = is_array($value) ? implode(',', $value) : (string)$value;
                if (strlen($text) > 255) {
                    $errors[$fieldName] = "The {$fieldName} field must not exceed 255 characters.";
                }
                if ($fieldName === 'excerpt' && strlen($text) > 500) {
                    $errors[$fieldName] = 'Excerpt must not exceed 500 characters.';
                }
            }
        }

        return empty($errors) ? ['valid' => true] : ['valid' => false, 'errors' => $errors];
    }
}
