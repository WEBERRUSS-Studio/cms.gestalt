<?php

declare(strict_types=1);

namespace gestalt\CLI;

use gestalt\Collection;
use gestalt\FieldRegistry;
use gestalt\FieldTypes;
use gestalt\PageBlueprint;
use gestalt\Site;
use gestalt\utils\ContentReader;

/**
 * blueprint:validate — the structure check before the write (Decision 0060, E5).
 *
 * Runs the same rules the panel runs: the editor's field validation and the
 * round-trip guard (never write a blueprint our own parser cannot read back)
 * — for pages and collections alike, because the collection write surface
 * (BlueprintFields::save) carries no validation of its own and the CLI must
 * not become the weakest write path in the product. Plus the orphan report:
 * fields present in entries but no longer in the blueprint, with the affected
 * entry count. No write; exit 1 on a validation error.
 *
 * The load/validate helpers are shared with blueprint:set (public statics) —
 * one rule set, one failure mode.
 */
class BlueprintValidateCommand extends Command
{
    /** The reader's internal fields — never blueprint orphans. */
    private const INTERNAL_KEYS = ['___id', '___i18n_hashes'];

    public function getName(): string
    {
        return 'blueprint:validate';
    }

    public function getDescription(): string
    {
        return 'Validate a blueprint JSON file (--file=, --page= or --collection=) + orphan report';
    }

    public function execute(array $args, Console $console): int
    {
        [$positional, $flags] = self::parse($args);
        $file = self::flag($flags, 'file') ?: ($positional[0] ?? '');
        $page = self::flag($flags, 'page');
        $collection = self::flag($flags, 'collection');

        if ($file === '') {
            $console->error('Usage: blueprint:validate --file=<json> (--page=<slug> | --collection=<name>).');
            return 1;
        }
        if (($page === '') === ($collection === '')) {
            $console->error('Usage: blueprint:validate --file=<json> --page=<slug> | --collection=<name> (exactly one scope).');
            return 1;
        }

        try {
            $fields = self::loadFieldMap($file, $collection !== '' ? 'collection' : 'page');
        } catch (\RuntimeException $e) {
            $console->error($e->getMessage());
            return 1;
        }

        $errors = self::validateFieldMap($fields, $collection !== '' ? 'collection' : 'page');
        if ($errors !== []) {
            foreach ($errors as $field => $message) {
                $console->error("{$field}: {$message}");
            }
            $console->error('Blueprint is invalid — nothing written.');
            return 1;
        }

        $console->info(sprintf('Blueprint is valid (%d fields).', count($fields)));

        [$orphans, $affected] = $collection !== ''
            ? self::orphanReportCollection($collection, $fields)
            : self::orphanReportPage($page, $fields);

        if ($orphans === []) {
            $console->info('No orphan fields — no entry carries a field the new blueprint drops.');
        } else {
            $console->info(sprintf(
                'Orphan fields: %d entit%s carrie%s %d field(s) no longer in the blueprint: %s.',
                $affected,
                $affected === 1 ? 'y' : 'ies',
                $affected === 1 ? 's' : '',
                count($orphans),
                implode(', ', $orphans)
            ));
            $console->info('Their values stay in the files; the editor will simply not show them.');
        }

        return 0;
    }

    // ==================================================================
    // Shared with blueprint:set — one rule set
    // ==================================================================

    /**
     * Load and decode the blueprint JSON file.
     *
     * @throws \RuntimeException on a missing or malformed file
     */
    public static function loadFieldMap(string $file, string $scope): array
    {
        if (!is_file($file)) {
            throw new \RuntimeException("Blueprint file not found: {$file}");
        }
        $raw = (string) file_get_contents($file);
        $decoded = json_decode($raw, true);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
            throw new \RuntimeException('Blueprint file is not valid JSON: ' . json_last_error_msg());
        }

        if ($scope === 'collection') {
            // Two shapes, one named rule (OPR-12, drill F3): a top-level
            // object carrying exactly the `fields` key with an object value
            // is the panel's wrapped form — the key BlueprintFields::save
            // stores; anything else is the bare field map, the shape
            // blueprint:show prints. The documented show → edit → set
            // lifecycle feeds one shape into the other and must round-trip.
            if (count($decoded) === 1 && isset($decoded['fields']) && is_array($decoded['fields'])) {
                return $decoded['fields'];
            }
            return $decoded;
        }

        // A page blueprint file is the bare field map — the shape
        // validateBlueprintFields() takes.
        return $decoded;
    }

    /**
     * The panel's rules: editor validation plus the round-trip guard.
     *
     * The type table is per scope (OPR-12, drill F4): the page editor
     * keeps its list; the collection scope is validated against the
     * entry/field-type table — the types the entry surface actually
     * renders, extension registrations included. The shipped `news`
     * blueprint carries `datetime`; validating the collection scope as a
     * page made the shipped collection fail its own CLI check while the
     * panel accepted the type.
     *
     * @return array<string, string> field => message, empty when valid
     */
    public static function validateFieldMap(array $fields, string $scope = 'page'): array
    {
        if ($scope === 'collection') {
            // Arming at the point of need is the content module's own rule
            // (FieldTypes docblock): the CLI consults the registry directly.
            FieldTypes::register();
            $errors = PageBlueprint::validate($fields, array_keys(FieldRegistry::instance()->all()));
        } else {
            $errors = PageBlueprint::validate($fields);
        }
        if ($errors === [] && PageBlueprint::serializeSafe($fields) === null) {
            $errors['_'] = 'The blueprint could not be serialized safely (unsupported value in a field config).';
        }
        return $errors;
    }

    /**
     * The orphan report for a collection: frontmatter keys present in the
     * entries but no longer in the blueprint, and the affected entry count.
     *
     * Every entry file is scanned — a locale file whose frontmatter carries a
     * dropped field is an orphan carrier like any other. Internal fields
     * (___id, ___i18n_hashes) are the reader's own and never orphans.
     *
     * @return array{0: list<string>, 1: int}
     */
    private static function orphanReportCollection(string $name, array $fields): array
    {
        $collection = Collection::findByName($name);
        if ($collection === null) {
            return [[], 0];
        }

        $kept = self::lowerNames(array_keys($fields));
        $orphans = [];
        $affected = 0;

        foreach ($collection->entries() as $entry) {
            $carried = self::frontmatterKeys($entry->getFilePath());
            $missing = array_values(array_diff($carried, $kept, self::INTERNAL_KEYS));
            if ($missing !== []) {
                $affected++;
                $orphans = array_values(array_unique(array_merge($orphans, $missing)));
            }
        }

        sort($orphans);
        return [$orphans, $affected];
    }

    /**
     * The orphan report for a page: the page's own frontmatter against the
     * blueprint — one entry, the page itself.
     *
     * @return array{0: list<string>, 1: int}
     */
    private static function orphanReportPage(string $slug, array $fields): array
    {
        $site = new Site();
        $page = $site->find($slug);
        if ($page === null) {
            return [[], 0];
        }

        $kept = self::lowerNames(array_keys($fields));
        $carried = self::frontmatterKeys($page->directory() . '/index.md');
        $missing = array_values(array_diff($carried, $kept, self::INTERNAL_KEYS));
        sort($missing);

        return [$missing, $missing === [] ? 0 : 1];
    }

    /** Frontmatter keys of one content file, through the module's own reader. */
    private static function frontmatterKeys(string $file): array
    {
        if (!is_file($file)) {
            return [];
        }
        $fields = ContentReader::read((string) file_get_contents($file));
        return array_keys($fields);
    }

    /** Field names lowercased for the comparison (ContentReader lowercases on read). */
    private static function lowerNames(array $names): array
    {
        return array_map('strtolower', $names);
    }
}
