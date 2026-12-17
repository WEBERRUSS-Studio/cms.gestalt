<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - Update Migrations
 *
 * A release swaps files. Everything that is *not* a file — content, config
 * shapes, generated data, permissions — has to be transformed afterwards, and
 * that is what migrations do. They run from Updater::applyUpdate() after the
 * atomic swap, never by hand.
 *
 * Convention (the migrations note, carried in the ops zone):
 *   core/migrations/<from>_to_<to>-<slug>.php
 *   e.g. 10200_to_10201-harden-api-tokens.php
 * The file returns a callable taking the CMS base path:
 *   return function (string $basePath): void { ... };
 *
 * Rules for every migration:
 *   - idempotent: running it twice must be a no-op;
 *   - only read/write inside $basePath;
 *   - never throw away data — write alongside, then replace.
 *
 * Applied migrations are recorded in content/.migrations.json (user-owned,
 * so it survives the swap) and are never run again.
 */
class Migrator
{
    /**
     * Pattern for a migration filename: <from>_to_<to>-<slug>.php
     */
    private const FILE_PATTERN = '/^(\d+)_to_(\d+)-([a-z0-9][a-z0-9\-]*)\.php$/';

    private string $migrationsDir;

    private string $statusFile;

    private string $basePath;

    public function __construct(?string $migrationsDir = null, ?string $statusFile = null, ?string $basePath = null)
    {
        $root = $basePath ?? (defined('BASE_PATH') ? BASE_PATH : dirname(__DIR__, 2));

        $this->basePath = rtrim($root, DIRECTORY_SEPARATOR);
        $this->migrationsDir = $migrationsDir ?? ($this->basePath . DIRECTORY_SEPARATOR . 'core' . DIRECTORY_SEPARATOR . 'migrations');
        $this->statusFile = $statusFile ?? ($this->basePath . DIRECTORY_SEPARATOR . 'content' . DIRECTORY_SEPARATOR . '.migrations.json');
    }

    /**
     * Version code from a version string (1.2.3 => 10203), same scheme as
     * GESTALT_VERSION_CODE. Unparseable input yields 0.
     */
    public static function versionCode(string $version): int
    {
        if (!preg_match('/^(\d+)\.(\d+)\.(\d+)$/', trim($version), $m)) {
            return 0;
        }

        return ((int) $m[1]) * 10000 + ((int) $m[2]) * 100 + (int) $m[3];
    }

    /**
     * All migrations shipped in core/migrations, ordered by target version.
     *
     * @return list<array{name: string, from: int, to: int, file: string}>
     */
    public function available(): array
    {
        if (!is_dir($this->migrationsDir)) {
            return [];
        }

        $found = [];

        foreach (scandir($this->migrationsDir) ?: [] as $entry) {
            if (!preg_match(self::FILE_PATTERN, $entry, $m)) {
                continue; // not a migration (README, leftovers, .old files)
            }

            $found[] = [
                'name' => substr($entry, 0, -4),
                'from' => (int) $m[1],
                'to' => (int) $m[2],
                'file' => $this->migrationsDir . DIRECTORY_SEPARATOR . $entry,
            ];
        }

        usort($found, static fn(array $a, array $b): int => [$a['to'], $a['name']] <=> [$b['to'], $b['name']]);

        return $found;
    }

    /**
     * Migrations that close the gap $fromCode => $toCode and have not run yet.
     *
     * A migration belongs to this chain when its own step starts at or after
     * the installed version and ends at or below the target — so a step skipped
     * by a multi-version update still runs, and a fresh install (from == to)
     * runs nothing.
     *
     * @return list<array{name: string, from: int, to: int, file: string}>
     */
    public function pending(int $fromCode, int $toCode): array
    {
        $applied = $this->applied();

        return array_values(array_filter(
            $this->available(),
            static fn(array $m): bool => $m['from'] >= $fromCode
                && $m['to'] <= $toCode
                && !isset($applied[$m['name']])
        ));
    }

    /**
     * Recorded migrations: name => ['applied_at' => string, 'to' => int].
     *
     * @return array<string, array<string, mixed>>
     */
    public function applied(): array
    {
        if (!is_file($this->statusFile)) {
            return [];
        }

        $data = json_decode((string) file_get_contents($this->statusFile), true);

        return (is_array($data) && isset($data['applied']) && is_array($data['applied'])) ? $data['applied'] : [];
    }

    /**
     * Run the migration chain after an update. Stops at the first failure;
     * already applied migrations stay recorded, the failed one does not.
     *
     * @return array{success: bool, applied: list<string>, failed: ?string, message: string}
     */
    public function run(int $fromCode, int $toCode): array
    {
        $applied = [];
        $failed = null;

        foreach ($this->pending($fromCode, $toCode) as $migration) {
            $result = $this->runOne($migration);

            if ($result === true) {
                $applied[] = $migration['name'];
                $this->record($migration['name'], $migration['to']);
                continue;
            }

            $failed = $migration['name'];
            break;
        }

        return [
            'success' => $failed === null,
            'applied' => $applied,
            'failed' => $failed,
            'message' => $this->summarize($applied, $failed),
        ];
    }

    /**
     * Execute a single migration file. Returns false when the file does not
     * return a callable or the callable throws.
     *
     * @param array{name: string, from: int, to: int, file: string} $migration
     */
    private function runOne(array $migration): bool
    {
        try {
            $callable = include $migration['file'];

            if (!is_callable($callable)) {
                Log::error('Migration file did not return a callable', [
                    'migration' => $migration['name'],
                    'file' => $migration['file'],
                ]);
                return false;
            }

            $callable($this->basePath);

            Log::info('Migration applied', [
                'migration' => $migration['name'],
                'from' => $migration['from'],
                'to' => $migration['to'],
            ]);

            return true;
        } catch (\Throwable $e) {
            Log::error('Migration failed', [
                'migration' => $migration['name'],
                'error' => $e->getMessage(),
            ]);
            return false;
        }
    }

    /**
     * Append the migration to the status file (atomic write).
     */
    private function record(string $name, int $to): void
    {
        $data = $this->applied();
        $data[$name] = ['applied_at' => date('c'), 'to' => $to];

        $json = json_encode(['applied' => $data], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            Log::error('Could not encode migration status', ['migration' => $name]);
            return;
        }

        $dir = dirname($this->statusFile);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }

        // tempnam() in the target's own directory keeps the rename on one
        // filesystem and the name unpredictable (C19).
        $temp = tempnam($dir, '.migrations.');
        if ($temp === false) {
            Log::error('Could not write migration status', ['migration' => $name, 'file' => $this->statusFile]);
            return;
        }
        if (@file_put_contents($temp, $json) === false || !@rename($temp, $this->statusFile)) {
            @unlink($temp);
            Log::error('Could not write migration status', ['migration' => $name, 'file' => $this->statusFile]);
        }
    }

    /**
     * @param list<string> $applied
     */
    private function summarize(array $applied, ?string $failed): string
    {
        if ($failed !== null) {
            return sprintf(
                'Migration "%s" failed%s — check the log, the update itself is applied.',
                $failed,
                $applied === [] ? '' : sprintf(' (after %s)', implode(', ', $applied))
            );
        }

        return $applied === [] ? '' : sprintf('Migrations applied: %s', implode(', ', $applied));
    }
}
