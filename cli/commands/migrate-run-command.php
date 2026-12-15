<?php

declare(strict_types=1);

namespace gestalt\CLI;

use gestalt\Migrator;

/**
 * migrate:run — the git-deploy path's migration door (UPDATE-03, Decision 0086).
 *
 * The assessment measured the dead promise: the core Migrator's one call site
 * is the ZIP applier's finish step, which refuses git installs — so a
 * migration landing between two pulls never ran on any git deploy while the
 * runbook promised it would. This command is the door the runbook now names:
 * after `git pull`, `migrate:run` converges the record to the tree.
 *
 * The pending rule (the decision's named anchor): after a pull the pre-pull
 * version is unrecoverable from the tree, so the door runs every available
 * migration whose target code is at-or-below the installed version code and
 * which `content/.migrations.json` never recorded — `pending(0, currentCode)`
 * expresses "no known anchor" through the Migrator's own machinery (the
 * `from >= 0` filter binds nothing). The migration convention — idempotent,
 * record-after-success, never throw away data — is the control that makes
 * convergence safe; a well-formed migration is a no-op on an install already
 * past its window.
 *
 * Exit classes follow the house truthfulness discipline (OPR-08): 0 =
 * converged (ran everything pending, or nothing pending), 1 = a migration
 * failed (named; the failed one stays unrecorded, the ones before it stay
 * recorded). The command is the act — no confirm flag, and no web door: a
 * web-reachable migration runner is a trust/DoS surface with no operator
 * value. A corrupt record is named loudly and treated as empty
 * (QUALITY-75's loud-per-entry posture).
 */
class MigrateRunCommand extends Command
{
    public function getName(): string
    {
        return 'migrate:run';
    }

    public function getDescription(): string
    {
        return 'Run the core migrations the installed version carries (the git-deploy step after git pull)';
    }

    public function execute(array $args, Console $console): int
    {
        [, $flags] = self::parse($args);
        $root = rtrim((string) ($flags['root'] ?? (defined('BASE_PATH') ? BASE_PATH : dirname(__DIR__, 2))), '/');

        if (!is_dir($root)) {
            $console->error('The install root does not exist: ' . $root);
            return 1;
        }

        $statusFile = $root . '/content/.migrations.json';
        $currentCode = defined('GESTALT_VERSION_CODE') ? GESTALT_VERSION_CODE : 0;
        $migrator = new Migrator($root . '/core/migrations', $statusFile, $root);

        if (is_file($statusFile)) {
            $raw = (string) file_get_contents($statusFile);
            if (trim($raw) !== '' && !is_array(json_decode($raw, true))) {
                $console->info(
                    'Warning: ' . $statusFile . ' is not readable as JSON — every migration is treated as '
                    . 'unrecorded; idempotence is the control.'
                );
            }
        }

        $pending = $migrator->pending(0, $currentCode);

        if ($pending === []) {
            $console->info('Migrations: nothing pending (installed version code ' . $currentCode . ').');
            return 0;
        }

        $console->info('Migrations pending: ' . implode(', ', array_column($pending, 'name')));

        $result = $migrator->run(0, $currentCode);

        foreach ($result['applied'] as $name) {
            $console->info('applied: ' . $name);
        }

        if (!($result['success'] ?? false)) {
            $console->error(
                'Migration failed: ' . (string) ($result['failed'] ?? '?')
                . ' — the migrations before it are recorded; fix the cause and run again.'
            );
            return 1;
        }

        $console->info('Migrations converged: ' . count($result['applied']) . ' applied, the record matches the tree.');
        return 0;
    }
}
