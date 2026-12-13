<?php

declare(strict_types=1);

namespace gestalt\CLI;

use gestalt\ExtensionManager;
use gestalt\Log;

/**
 * ext:deactivate — the standard incident command (Decision 0059, E2/E7).
 *
 * No confirm: stopping code is the safe direction, and a panel customer has
 * no toggle at all — this is the only door. The lifecycle logs warnings and
 * failures already; the successful event joins them (the audit trail of the
 * managed service).
 */
class ExtensionDeactivateCommand extends Command
{
    public function __construct(private ?ExtensionManager $manager = null)
    {
    }

    public function getName(): string
    {
        return 'ext:deactivate';
    }

    public function getDescription(): string
    {
        return 'Deactivate an installed extension (ext:deactivate <slug>)';
    }

    public function execute(array $args, Console $console): int
    {
        [$positional] = self::parse($args);
        $slug = $positional[0] ?? '';

        if (!preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $slug)) {
            $console->error('Invalid extension slug. Must be kebab-case (ext:deactivate <slug>).');
            return 1;
        }

        $manager = $this->manager ?? ExtensionManager::instance();
        $result = $manager->deactivate($slug);
        if (!($result['success'] ?? false)) {
            $console->error((string) ($result['message'] ?? 'Deactivation failed.'));
            return 1;
        }

        Log::info('Extension deactivated', ['slug' => $slug]);
        $console->info((string) ($result['message'] ?? "Extension '$slug' deactivated."));
        return 0;
    }
}
