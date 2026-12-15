<?php

declare(strict_types=1);

namespace gestalt\CLI;

use gestalt\Collection;
use gestalt\Log;
use gestalt\Site;
use gestalt\utils\YamlParser;

/**
 * blueprint:set — the structure write on the terminal (Decision 0060, E5).
 *
 * The operator channel's write path: validate (the panel's rules, shared
 * with blueprint:validate) → back up the previous blueprint to
 * `.backups/blueprints/<scope>/<target>/<ts>_fields.yml` (the `_fields.yml`
 * file when it exists, the stored `_config.yml` fields when that is where
 * the blueprint lives — OPR-12: the file-only copy silently no-oped on the
 * shipped collections) → write through the module surface
 * (Page::saveBlueprintFields(), Collection::saveBlueprint()) →
 * the same cache invalidation the endpoints do → one log line. `--dry-run`
 * prints exactly what would change and exits 0 without touching anything.
 *
 * The backup is the answer to the missing revision system (Decision 0060):
 * the state lives in `.backups/` — the directory the shipped server rules
 * already deny at the web level.
 */
class BlueprintSetCommand extends Command
{
    public function getName(): string
    {
        return 'blueprint:set';
    }

    public function getDescription(): string
    {
        return 'Write a blueprint (--file=, --page= or --collection=) [--dry-run]';
    }

    public function execute(array $args, Console $console): int
    {
        [$positional, $flags] = self::parse($args);
        $file = self::flag($flags, 'file') ?: ($positional[0] ?? '');
        $page = self::flag($flags, 'page');
        $collection = self::flag($flags, 'collection');
        $dryRun = isset($flags['dry-run']);

        if ($file === '') {
            $console->error('Usage: blueprint:set --file=<json> (--page=<slug> | --collection=<name>) [--dry-run].');
            return 1;
        }
        if (($page === '') === ($collection === '')) {
            $console->error('Usage: blueprint:set --file=<json> --page=<slug> | --collection=<name> (exactly one scope).');
            return 1;
        }

        try {
            $fields = BlueprintValidateCommand::loadFieldMap($file, $collection !== '' ? 'collection' : 'page');
        } catch (\RuntimeException $e) {
            $console->error($e->getMessage());
            return 1;
        }

        $errors = BlueprintValidateCommand::validateFieldMap($fields, $collection !== '' ? 'collection' : 'page');
        if ($errors !== []) {
            foreach ($errors as $field => $message) {
                $console->error("{$field}: {$message}");
            }
            $console->error('Blueprint is invalid — nothing written.');
            return 1;
        }

        if ($collection !== '') {
            $target = Collection::findByName($collection);
            if ($target === null) {
                $console->error("Collection '{$collection}' not found.");
                return 1;
            }
            $current = $target->rawBlueprintFields();
            $fieldsFile = $target->directory() . '/_fields.yml';
        } else {
            $target = (new Site())->find($page);
            if ($target === null) {
                $console->error("Page '{$page}' not found.");
                return 1;
            }
            $current = $target->rawBlueprintFields();
            $fieldsFile = $target->directory() . '/_fields.yml';
        }

        if ($dryRun) {
            self::reportDiff($console, $collection !== '' ? 'collection' : 'page', $collection !== '' ? $collection : $page, $current, $fields);
            return 0;
        }

        // Backup before every write — the state lives in .backups/, the
        // directory the shipped server rules deny at the web level.
        $scope = $collection !== '' ? 'collection' : 'page';
        $slug = $collection !== '' ? $collection : $page;
        $backupDir = dirname(CONTENT_DIR) . '/.backups/blueprints/' . $scope . '/' . $slug;
        if (!is_dir($backupDir) && !@mkdir($backupDir, 0755, true) && !is_dir($backupDir)) {
            $console->error("Could not create the backup directory {$backupDir}.");
            return 1;
        }
        $backup = $backupDir . '/' . date('Y-m-d_His') . '_fields.yml';
        if (is_file($fieldsFile)) {
            if (!@copy($fieldsFile, $backup)) {
                $console->error("Could not back up {$fieldsFile} — nothing written.");
                return 1;
            }
        } elseif ($current !== []) {
            // The backup captures what the previous blueprint IS, not one
            // file path (OPR-12, drill F5): the shipped collections carry
            // their fields inside `_config.yml` and have no `_fields.yml` —
            // copying the absent file silently no-oped while the write went
            // through unbacked. The stored fields are written out in the
            // `_fields.yml` format the backup directory speaks. After the
            // write the new `_fields.yml` wins for blueprint.fields —
            // loadConfig's documented precedence, the same rule the panel's
            // editor writes under.
            if (atomicFilePutContents($backup, YamlParser::dumpFields($current)) === false) {
                $console->error('Could not write the backup — nothing written.');
                return 1;
            }
        }

        // The module surface writes + invalidates: Page::saveBlueprintFields()
        // with the page's own cache clear, Collection::saveBlueprint() with
        // the collection's per-locale cache invalidation inside.
        if ($collection !== '') {
            $ok = $target->saveBlueprint(['fields' => $fields]);
        } else {
            $ok = $target->saveBlueprintFields($fields);
            $target->clearBlueprintCache();
        }

        if (!$ok) {
            $console->error('Failed to write the blueprint — the previous file is untouched.');
            return 1;
        }

        Log::info('Blueprint updated', [
            'scope' => $scope,
            'target' => $slug,
            'fields' => count($fields),
            'backup' => is_file($backup) ? $backup : '(no previous blueprint)',
        ]);
        $console->info(sprintf("Blueprint written for %s '%s' (%d fields).", $scope, $slug, count($fields)));
        if (is_file($backup)) {
            $console->info("The previous blueprint lives in {$backup}.");
        }

        return 0;
    }

    // ==================================================================
    // Helpers
    // ==================================================================

    /** The dry-run report: exactly what would change. */
    private static function reportDiff(Console $console, string $scope, string $slug, array $current, array $fields): void
    {
        $added = array_diff_key($fields, $current);
        $removed = array_diff_key($current, $fields);
        $changed = [];
        foreach ($fields as $name => $config) {
            if (array_key_exists($name, $current) && $current[$name] !== $config) {
                $changed[$name] = $config;
            }
        }

        $console->info(sprintf('Dry run — %s blueprint "%s": nothing written.', $scope, $slug));

        if ($added === [] && $removed === [] && $changed === []) {
            $console->info('No changes — the stored blueprint matches the file.');
            return;
        }

        foreach ($added as $name => $config) {
            $console->info(sprintf('  + %s (%s)', (string) $name, is_array($config) ? (string) ($config['type'] ?? 'text') : 'text'));
        }
        foreach ($removed as $name => $config) {
            $console->info(sprintf('  - %s', (string) $name));
        }
        foreach (array_keys($changed) as $name) {
            $console->info(sprintf('  ~ %s', (string) $name));
        }
        $console->info('Run without --dry-run to write (the previous file is backed up first).');
    }
}
