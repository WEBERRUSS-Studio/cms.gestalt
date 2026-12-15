<?php

declare(strict_types=1);

namespace gestalt;

use gestalt\utils\YamlParser;

/**
 * gestalt - Page Blueprint
 *
 * The page blueprint file (`<page>/_fields.yml`): the raw field map the panel
 * edits, the validation rules of the simple editor, and the write that keeps
 * the file readable.
 *
 * PILLAR-07 wave 3 moved this out of api/pages/blueprint.php. The endpoint
 * keeps the URL, the gate, the CSRF/rate-limit pair and the response
 * envelope; what a blueprint is and how it may change belongs to the content
 * module. Note what GET returns: the stored map, not Blueprint::export() —
 * export() expands every field with normalized defaults, and re-saving that
 * would bloat the file. That distinction is why rawFields() exists next to
 * Page::formSchema().
 */
class PageBlueprint
{
    /** Field types the simple panel editor may write. */
    public const ALLOWED_TYPES = [
        'text', 'textarea', 'markdown', 'email', 'url', 'number', 'date', 'time',
        'checkbox', 'select', 'multiselect', 'tags', 'image', 'file', 'structure',
        'blocks', 'section',
    ];

    /**
     * The raw `_fields.yml` field map of a page — empty when it has none.
     *
     * @return array<string,array<string,mixed>>
     */
    public static function rawFields(Page $page): array
    {
        $blueprintFile = $page->directory() . '/_fields.yml';
        if (!is_file($blueprintFile)) {
            return [];
        }

        $parsed = YamlParser::parse((string) file_get_contents($blueprintFile));

        return $parsed['fields'] ?? [];
    }

    /**
     * Validate a field map from the simple editor.
     *
     * The type list is per scope: the page editor ships its own
     * (ALLOWED_TYPES), and the CLI passes the entry/field-type table for a
     * collection (OPR-12 — the shipped `news` blueprint carries `datetime`,
     * which only the entry surface offers, and validating it against the
     * page list made the shipped collection fail its own check).
     *
     * @param array<string,mixed> $fields
     * @param list<string>|null $allowedTypes null keeps the page editor's list
     * @return array<string,string> field name => message; empty when valid
     */
    public static function validate(array $fields, ?array $allowedTypes = null): array
    {
        $errors = [];
        $allowedTypes ??= self::ALLOWED_TYPES;

        if (!isset($fields['title'])) {
            $errors['title'] = 'The title field is required and cannot be removed.';
        }

        foreach ($fields as $name => $config) {
            if (!preg_match('/^_?[a-zA-Z][a-zA-Z0-9_]*$/', (string) $name)) {
                $errors[(string) $name] = 'Invalid field name (letters, digits, underscores; must start with a letter).';
                continue;
            }
            if (!is_array($config)) {
                $errors[$name] = 'field config must be an object.';
                continue;
            }
            $type = $config['type'] ?? 'text';
            if (!in_array($type, $allowedTypes, true)) {
                $errors[$name] = "Unknown field type: {$type}";
            }
        }

        return $errors;
    }

    /**
     * Round-trip guard: never accept a field map our own parser cannot read
     * back — a corrupted blueprint would break the page editor.
     *
     * @param array<string,mixed> $fields
     * @return array<string,mixed>|null the map as it will read back, null when unsafe
     */
    public static function serializeSafe(array $fields): ?array
    {
        $reparsed = YamlParser::parse(YamlParser::dumpFields($fields));
        $safe = $reparsed['fields'] ?? null;

        return $safe != $fields ? null : $safe;
    }

    /**
     * Write the field map to the page's `_fields.yml`.
     */
    public static function save(Page $page, array $fields): bool
    {
        $yaml = YamlParser::dumpFields($fields);
        $blueprintFile = $page->directory() . '/_fields.yml';

        return atomicFilePutContents($blueprintFile, $yaml) !== false;
    }

    /**
     * Drop the page content caches — they embed the blueprint-driven form
     * schema indirectly, so the editor must not serve the old field set.
     *
     * Key must match Page::content(): 'page_content:' . md5(directory) . ':'
     * . locale, one per available locale.
     */
    public static function clearCache(Page $page): void
    {
        foreach (config('locale.available_locales', ['en']) as $loc) {
            cache()->forget('page_content:' . md5($page->directory()) . ':' . $loc);
        }
    }
}