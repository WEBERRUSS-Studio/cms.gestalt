<?php

declare(strict_types=1);

namespace gestalt\CLI;

use gestalt\Collection;
use gestalt\Log;
use gestalt\Sanitizer;

/**
 * collection:config — the collection-config door on the terminal (Decision
 * 0060 E5; OPR-04, assessment finding F3).
 *
 * Show mode (no write flags): print the collection's own `_config.yml` as
 * JSON — `fileConfig()`, the file's own keys. That is the correct base, not
 * the merged app config: writing the merged config back would bake another
 * layer's decisions into the file (C44).
 *
 * Write mode (--file= or --set=): the panel endpoint's discipline
 * (api/collections/update.php) in the MGD-04 blueprint:* shape — sanitize
 * (the endpoint's Sanitizer rules) → merge (Collection::mergeConfig, the C44
 * carry-over rules, shared with the panel) → back up `_config.yml` to
 * `.backups/collections/<name>/` → write through the module surface
 * (Collection::saveConfig, cache invalidation inside) → one log line.
 * `--dry-run` prints exactly what would change and exits 0 without touching
 * anything.
 *
 * The CLI is not the weakest write path: it shares the endpoint's validation
 * and the module's merge/save surface, so a config written here is the config
 * the panel would write.
 */
class CollectionConfigCommand extends Command
{
    public function getName(): string
    {
        return 'collection:config';
    }

    public function getDescription(): string
    {
        return 'Show or write a collection _config.yml (--collection=, --file=/--set=) [--dry-run]';
    }

    public function execute(array $args, Console $console): int
    {
        [$positional, $flags] = self::parse($args);
        $collection = self::flag($flags, 'collection') ?: ($positional[0] ?? '');
        $file = self::flag($flags, 'file');
        $set = self::flag($flags, 'set');
        $dryRun = isset($flags['dry-run']);

        if ($collection === '') {
            $console->error('Usage: collection:config --collection=NAME [--file=<json> | --set=<json>] [--dry-run].');
            return 1;
        }

        $target = Collection::findByName($collection);
        if ($target === null) {
            $console->error("Collection '{$collection}' not found.");
            return 1;
        }

        // Show mode: no write flags — the file's own config as JSON.
        if ($file === '' && $set === '') {
            $json = json_encode(
                $target->fileConfig(),
                JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
            );
            $console->info($json);
            return 0;
        }

        // Write mode: exactly one source.
        if ($file !== '' && $set !== '') {
            $console->error('Usage: collection:config --collection=NAME --file=<json> | --set=<json> (one source).');
            return 1;
        }

        $raw = $file !== '' ? @file_get_contents($file) : $set;
        if ($raw === false) {
            $console->error("Could not read the config source.");
            return 1;
        }
        $input = json_decode($raw, true);
        if (!is_array($input)) {
            $console->error('The config source must be a JSON object.');
            return 1;
        }

        // The endpoint's validation rules (api/collections/update.php): the
        // display title and the two template pointers are length-capped
        // strings. The CLI shares them so it is never the weakest write path.
        $sanitized = [
            'name' => Sanitizer::string((string) ($input['name'] ?? ''), 255),
            'template' => Sanitizer::string((string) ($input['template'] ?? ''), 255),
            'entryTemplate' => Sanitizer::string((string) ($input['entryTemplate'] ?? ''), 255),
        ];
        // The structured and flag values carry through with presence semantics
        // (a missing softDeletes must not read as false — C44).
        foreach (['fields', 'blueprint'] as $key) {
            if (array_key_exists($key, $input)) {
                $sanitized[$key] = $input[$key];
            }
        }
        if (array_key_exists('softDeletes', $input)) {
            $sanitized['softDeletes'] = $input['softDeletes'];
        }

        $config = $target->mergeConfig($sanitized);
        $current = $target->fileConfig();

        if ($dryRun) {
            $console->info(sprintf('Dry run — collection "%s" config: nothing written.', $collection));
            $changed = false;
            foreach ($config as $key => $value) {
                if (($current[$key] ?? null) !== $value) {
                    $console->info(sprintf('  ~ %s', (string) $key));
                    $changed = true;
                }
            }
            foreach ($current as $key => $value) {
                if (!array_key_exists($key, $config)) {
                    $console->info(sprintf('  - %s', (string) $key));
                    $changed = true;
                }
            }
            if (!$changed) {
                $console->info('No changes — the merged config matches the file.');
            } else {
                $console->info('Run without --dry-run to write (the previous file is backed up first).');
            }
            return 0;
        }

        // Backup before every write — the state lives in .backups/, the
        // directory the shipped server rules deny at the web level.
        $configFile = $target->directory() . '/_config.yml';
        $backupDir = dirname(CONTENT_DIR) . '/.backups/collections/' . $collection;
        if (!is_dir($backupDir) && !@mkdir($backupDir, 0755, true) && !is_dir($backupDir)) {
            $console->error("Could not create the backup directory {$backupDir}.");
            return 1;
        }
        $backup = $backupDir . '/' . date('Y-m-d_His') . '_config.yml';
        if (is_file($configFile) && !@copy($configFile, $backup)) {
            $console->error("Could not back up {$configFile} — nothing written.");
            return 1;
        }

        // The module surface writes + invalidates: Collection::saveConfig()
        // carries the entry-list + collections-list cache clear inside
        // (CollectionConfig::save).
        if (!$target->saveConfig($config)) {
            $console->error('Failed to write the config — the previous file is untouched.');
            return 1;
        }

        Log::info('Collection config updated', [
            'collection' => $collection,
            'keys' => count($config),
            'backup' => is_file($backup) ? $backup : '(no previous config)',
        ]);
        $console->info(sprintf("Config written for collection '%s' (%d keys).", $collection, count($config)));
        if (is_file($backup)) {
            $console->info("The previous config lives in {$backup}.");
        }

        return 0;
    }
}
