<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - entry field sanitization
 *
 * GODFILE-05 split: the standalone-mode sanitization rules — the
 * per-field sanitizers for entries without a blueprint, plus the
 * blueprint delegation for entries with one. Reason: these change when a
 * sanitization rule changes; the entry's identity and read path do not.
 *
 * Pure static rules — no instance state at all. Bodies verbatim.
 */
class EntrySanitizer
{
    /**
     * Sanitize entry field data. With a blueprint (e.g. from
     * Collection::create) the blueprint owns the rules
     * (sanitizeEntryData); without one the standalone sanitizers below
     * apply.
     *
     * @param array<string,mixed> $data Field data to sanitize.
     * @param Blueprint|null $blueprint The owning blueprint, if any.
     * @return array<string,mixed> Sanitized field data.
     */
    public static function sanitize(array $data, ?Blueprint $blueprint = null): array
    {
        // If a blueprint is provided (e.g. from Collection::create), use it
        if ($blueprint !== null) {
            return $blueprint->sanitizeEntryData($data);
        }

        // Fallback for entries without a blueprint (standalone mode)
        $sanitized = [];

        foreach ($data as $fieldName => $value) {
            switch (strtolower($fieldName)) {
                case 'title':
                    $sanitized[$fieldName] = Sanitizer::string((string)$value, 255);
                    break;

                case 'slug':
                    $sanitized[$fieldName] = Sanitizer::slug((string)$value);
                    break;

                case 'excerpt':
                    $sanitized[$fieldName] = Sanitizer::string((string)$value, 500);
                    break;

                case 'content':
                    // Decision 0035: a content field is Markdown — stored as
                    // typed; Str::markdown() escapes at render time.
                    $sanitized[$fieldName] = (string)$value;
                    break;

                case 'image':
                    $sanitized[$fieldName] = \gestalt\ImageVariants::canonicalValue((string)$value);
                    break;

                case 'tags':
                    $sanitized[$fieldName] = Sanitizer::string((string)$value, 255);
                    break;

                case 'date':
                    $sanitized[$fieldName] = preg_match('/^\d{4}-\d{2}-\d{2}$/', trim((string)$value)) ? trim($value) : date('Y-m-d');
                    break;

                case 'status':
                    $sanitized[$fieldName] = in_array(strtolower(trim((string)$value)), ['draft', 'published', 'scheduled'], true)
                        ? strtolower(trim($value))
                        : 'published';
                    break;

                default:
                    if (is_array($value)) {
                        $sanitized[$fieldName] = array_map(function ($v) {
                            return is_string($v) ? Sanitizer::string($v, 255) : $v;
                        }, $value);
                    } else {
                        $sanitized[$fieldName] = Sanitizer::string((string)$value, 500);
                    }
                    break;
            }
        }

        return $sanitized;
    }
}
