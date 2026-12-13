<?php

declare(strict_types=1);

namespace gestalt\CLI;

use gestalt\ExtensionManager;
use gestalt\Log;

/**
 * ext:remove — the removal door (Decision 0059, E2/E6/E7).
 *
 * Removal is destructive: the confirm asks for the slug retyped, and a pipe
 * gets a refusal that points at --yes instead of installing silence. The
 * delete runs the lifecycle (deactivate, backup, settings, hook, tree);
 * the state lives in the backup beside the instance root, and the command
 * says so.
 */
class ExtensionRemoveCommand extends Command
{
    public function __construct(private ?ExtensionManager $manager = null)
    {
    }

    public function getName(): string
    {
        return 'ext:remove';
    }

    public function getDescription(): string
    {
        return 'Remove an installed extension (ext:remove <slug> [--yes])';
    }

    public function execute(array $args, Console $console): int
    {
        [$positional, $flags] = self::parse($args);
        $slug = $positional[0] ?? '';

        if (!preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $slug)) {
            $console->error('Invalid extension slug. Must be kebab-case (ext:remove <slug>).');
            return 1;
        }

        $manager = $this->manager ?? ExtensionManager::instance();
        $extension = $manager->get($slug);
        if ($extension === null) {
            $console->error("Extension '$slug' is not installed — ext:list shows what is.");
            return 1;
        }

        if (!isset($flags['yes'])) {
            $console->info("Removing '$slug' v" . $extension->version() . ' — deactivates, backs the state up, deletes the tree.');
            $answer = $console->ask("Type the slug '$slug' to confirm removal: ");
            if ($answer === null) {
                $console->error('Refused — nothing removed. On a pipe, pass --yes to confirm non-interactively.');
                return 1;
            }
            if ($answer !== $slug) {
                $console->error('Refused — the retyped slug does not match. Nothing removed.');
                return 1;
            }
        }

        $result = $manager->delete($slug);
        if (!($result['success'] ?? false)) {
            $console->error((string) ($result['message'] ?? 'Removal failed.'));
            return 1;
        }

        Log::info('Extension removed', ['slug' => $slug]);
        $console->info((string) ($result['message'] ?? "Extension '$slug' removed."));
        $console->info('The extension state lives in the backup — code comes from the install source (update policy: ext:remove + ext:install, or git pull).');
        return 0;
    }
}
