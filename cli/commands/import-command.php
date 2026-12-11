<?php

declare(strict_types=1);

namespace gestalt\CLI;

use gestalt\ImportRegistry;
use gestalt\utils\YamlParser;

/**
 * import — the content-import door (v1.3 TASK-16).
 *
 * `import <source> [--config=file.yml] [--collection=] [--file=] [--dir=]`
 * The door only assembles: the config starts from the YAML file, flags
 * override it, the importer validates BEFORE anything is written, and the
 * run reports one line per source item. Naming note kept from the row:
 * the product's `migrate` is the update system (core/update/migrator.php);
 * foreign content arriving is an import, so this command is `import` and
 * the two acts keep two names.
 */
class ImportCommand extends Command
{
    public function getName(): string
    {
        return 'import';
    }

    public function getDescription(): string
    {
        return 'Import content from an external source (import <source> [--config=] [--collection=] [--file=] [--dir=])';
    }

    public function execute(array $args, Console $console): int
    {
        [$positional, $flags] = self::parse($args);
        ImportRegistry::registerBuiltins();

        $source = (string) ($positional[0] ?? '');
        if ($source === '') {
            $console->error('A source is required. Available: ' . implode(', ', ImportRegistry::names()) . '.');
            return 1;
        }

        $importer = ImportRegistry::get($source);
        if ($importer === null) {
            $console->error("Unknown source '$source'. Available: " . implode(', ', ImportRegistry::names()) . '.');
            return 1;
        }

        $config = $this->readConfig($flags, $console);
        if ($config === null) {
            return 1;
        }

        $errors = $importer->validateConfig($config);
        if ($errors !== []) {
            foreach ($errors as $error) {
                $console->error($error);
            }
            return 1;
        }

        try {
            $report = $importer->import($config);
        } catch (\Throwable $error) {
            $console->error('Import failed: ' . $error->getMessage());
            return 1;
        }

        $imported = 0;
        foreach ($report as $line) {
            $console->info("  {$line['slug']}: {$line['title']} ({$line['status']})");
            if ($line['status'] === 'imported') {
                $imported++;
            }
        }
        $console->info("Import from '{$source}' done: {$imported} imported, " . (count($report) - $imported) . ' not imported.');

        return 0;
    }

    /**
     * YAML file first, flags override — so a repeatable migration lives in
     * a file and one-off adjustments stay at the prompt-free command line.
     *
     * @return array<string,mixed>|null null after an error was reported
     */
    private function readConfig(array $flags, Console $console): ?array
    {
        $config = [];
        $configFile = self::flag($flags, 'config');
        if ($configFile !== '') {
            if (!is_file($configFile)) {
                $console->error("Config file not found: {$configFile}");
                return null;
            }
            $config = YamlParser::parse((string) file_get_contents($configFile));
        }

        foreach (['collection' => 'collection', 'file' => 'xml_file', 'dir' => 'source_dir'] as $flag => $key) {
            $value = self::flag($flags, $flag);
            if ($value !== '') {
                $config[$key] = $value;
            }
        }

        return $config;
    }
}
