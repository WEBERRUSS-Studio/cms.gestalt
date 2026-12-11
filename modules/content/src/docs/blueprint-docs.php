<?php

declare(strict_types=1);

namespace gestalt;

/**
 * Blueprint documentation rendered from the live read-side (v1.3 TASK-15).
 *
 * The row's sketch gave the generator its own field-array shapes — a second
 * representation of the blueprint is precisely how documentation goes
 * stale (v1.2 TASK-05 is the house case). This class therefore holds no
 * schema knowledge of its own: every cell comes from a Blueprint accessor
 * (fieldType, fieldLabel, isRequired, defaultValue, helpText, options,
 * fallback, condition) — the same accessors the entry forms and the
 * blueprint panel use, so the markdown cannot drift from what the product
 * enforces.
 *
 * Placement: the content module, not core/ — this reads the content domain,
 * and Core may not name a module class (Decision 0031, CoreBoundaryTest).
 * The doors are `cli/gestalt docs` (the only door that writes a file, and
 * only with an explicit --out) and GET api/blueprints/docs.php (render on
 * read, no disk write). The sketch's date stamp is decided against: a
 * timestamped header makes every regeneration a diff; the header names the
 * producing command instead.
 */
class BlueprintDocs
{
    /**
     * @param array<int,Collection> $collections
     */
    public static function render(array $collections): string
    {
        $out = "# Blueprint documentation\n\n"
            . "Rendered from the live blueprint definitions in `content/collections/*/_config.yml` —\n"
            . "produce it with `cli/gestalt docs`. Every cell below is what the entry form\n"
            . "enforces: the same Blueprint read-side feeds both.\n\n";

        foreach ($collections as $collection) {
            $out .= self::collectionDoc($collection);
        }

        return $out;
    }

    private static function collectionDoc(Collection $collection): string
    {
        $blueprint = $collection->blueprint();

        $metaBits = ['slug `' . $collection->slug() . '`', 'template `' . $collection->template() . '`'];
        if ($collection->entryTemplate() !== '') {
            $metaBits[] = 'entry partial `' . $collection->entryTemplate() . '`';
        }
        if ($collection->get('softDeletes')) {
            $metaBits[] = 'soft deletes';
        }
        if ($collection->get('revisions')) {
            $metaBits[] = 'revisions';
        }

        $doc = '## ' . $collection->name() . "\n\n"
            . implode(' · ', $metaBits) . "\n\n";

        if ($blueprint->count() === 0) {
            return $doc . "No fields defined.\n\n";
        }

        $doc .= "| Field | Type | Label | Required | Default | Help | Options | Fallback | Condition |\n";
        $doc .= "| --- | --- | --- | --- | --- | --- | --- | --- | --- |\n";

        foreach (array_keys($blueprint->fields()) as $field) {
            $options = $blueprint->options($field);
            $cells = [
                '`' . $field . '`',
                $blueprint->fieldType($field),
                self::cell($blueprint->fieldLabel($field)),
                $blueprint->isRequired($field) ? 'yes' : '—',
                self::cell(self::stringify($blueprint->defaultValue($field))),
                self::cell($blueprint->helpText($field)),
                self::cell(implode(', ', array_keys($options))),
                $blueprint->fieldFallback($field) ? '—' : 'off',
                self::cell(self::conditionText($blueprint->fieldCondition($field))),
            ];
            $doc .= '| ' . implode(' | ', $cells) . " |\n";
        }

        return $doc . "\n";
    }

    private static function conditionText(?array $condition): string
    {
        if ($condition === null || $condition === []) {
            return '';
        }
        $parts = [];
        array_walk_recursive($condition, static function ($value) use (&$parts): void {
            if (is_string($value)) {
                $parts[] = $value;
            }
        });

        return implode(' · ', $parts);
    }

    private static function stringify(mixed $default): string
    {
        if ($default === null) {
            return '';
        }
        if (is_bool($default)) {
            return $default ? 'true' : 'false';
        }
        if (is_array($default)) {
            return (string) json_encode($default);
        }

        return (string) $default;
    }

    /**
     * Editor content in a table cell: a pipe would add a column, a newline
     * would end the row.
     */
    private static function cell(string $value): string
    {
        return str_replace(['|', "\n", "\r"], ['\|', ' ', ' '], $value);
    }
}
