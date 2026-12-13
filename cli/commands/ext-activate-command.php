<?php

declare(strict_types=1);

namespace gestalt\CLI;

use gestalt\ExtensionManager;
use gestalt\Log;

/**
 * ext:activate — the toggle door (Decision 0059, E2/E6/E7).
 *
 * Activation is the act that executes code: the lifecycle bootstrap and the
 * activation hook run in this request. The confirm says so, in words. The
 * compatibility guard lives in the manager — the command never re-decides
 * compatibility, it prints the manager's refusal (blockers by package name
 * on stderr, exit 1).
 */
class ExtensionActivateCommand extends Command
{
    public function __construct(private ?ExtensionManager $manager = null)
    {
    }

    public function getName(): string
    {
        return 'ext:activate';
    }

    public function getDescription(): string
    {
        return 'Activate an installed extension (ext:activate <slug> [--yes])';
    }

    public function execute(array $args, Console $console): int
    {
        [$positional, $flags] = self::parse($args);
        $slug = $positional[0] ?? '';

        if (!preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $slug)) {
            $console->error('Invalid extension slug. Must be kebab-case (ext:activate <slug>).');
            return 1;
        }

        $manager = $this->manager ?? ExtensionManager::instance();
        $extension = $manager->get($slug);
        if ($extension === null) {
            $console->error("Extension '$slug' is not installed — ext:list shows what is.");
            return 1;
        }

        if (!isset($flags['yes'])) {
            $console->info(sprintf("Activating '%s' v%s.", $slug, $extension->version()));
            $console->info("Activating runs the extension's code (lifecycle bootstrap + hooks).");
            $answer = $console->ask("Activate '$slug'? Type \"yes\" to continue: ");
            if ($answer === null) {
                $console->error('Refused — on a pipe, pass --yes to confirm non-interactively.');
                return 1;
            }
            if (strtolower($answer) !== 'yes') {
                $console->error('Refused — nothing activated.');
                return 1;
            }
        }

        $result = $manager->activate($slug);
        if (!($result['success'] ?? false)) {
            foreach ($result['unmet_dependencies'] ?? [] as $dependency) {
                $console->error('Unmet dependency: ' . $dependency);
            }
            foreach ($result['conflicts'] ?? [] as $conflict) {
                $console->error('Conflict: ' . $conflict);
            }
            if (($result['unmet_dependencies'] ?? []) === [] && ($result['conflicts'] ?? []) === []) {
                $console->error((string) ($result['message'] ?? 'Activation failed.'));
            }
            return 1;
        }

        Log::info('Extension activated', ['slug' => $slug]);
        $console->info((string) ($result['message'] ?? "Extension '$slug' activated."));
        return 0;
    }
}
