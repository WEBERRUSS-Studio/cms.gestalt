<?php

declare(strict_types=1);

namespace gestalt\CLI;

use gestalt\ExtensionManager;

/**
 * ext:list — the read door onto the installed extension set (Decision 0059).
 *
 * The panel keeps a read-only list; this is the terminal's copy of the same
 * view, and `--json` is the agent-friendly interface (EXTUX-02: keep the
 * shape stable). Compatibility comes from the extension's own gate
 * (`isCompatible()` / `checkCmsVersion()`) — the same guard the manager and
 * the activation refuse on, never a second opinion.
 */
class ExtensionListCommand extends Command
{
    public function __construct(private ?ExtensionManager $manager = null)
    {
    }

    public function getName(): string
    {
        return 'ext:list';
    }

    public function getDescription(): string
    {
        return 'List installed extensions (--json for the agent shape)';
    }

    public function execute(array $args, Console $console): int
    {
        [, $flags] = self::parse($args);

        $manager = $this->manager ?? ExtensionManager::instance();
        $extensions = $manager->discover();

        $rows = [];
        foreach ($extensions as $slug => $extension) {
            $compatible = $extension->isCompatible();
            $reason = null;
            if (!$compatible) {
                $reason = $extension->checkCmsVersion(
                    defined('GESTALT_VERSION') ? GESTALT_VERSION : '0.0.0'
                ) ?? 'Incompatible with this CMS version.';
            }
            $rows[] = [
                'slug' => $slug,
                'name' => $extension->name(),
                'version' => $extension->version(),
                'kind' => $extension->isDesignExtension() ? 'design' : 'extension',
                'active' => $extension->isActivated(),
                'compatible' => $compatible,
                'reason' => $reason,
                'dependencies' => array_keys($extension->getDependencies()),
                'conflicts' => array_keys($extension->getConflicts()),
            ];
        }

        if (isset($flags['json'])) {
            $console->info((string) json_encode(
                $rows,
                JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
            ));
            return 0;
        }

        if ($rows === []) {
            $console->info('No extensions installed. Install one with: ext:install <zip|dir>');
            return 0;
        }

        $console->info(sprintf('%-24s %-10s %-10s %-9s %s', 'SLUG', 'VERSION', 'KIND', 'STATE', 'COMPATIBLE'));
        foreach ($rows as $row) {
            $console->info(sprintf(
                '%-24s %-10s %-10s %-9s %s',
                $row['slug'],
                $row['version'],
                $row['kind'],
                $row['active'] ? 'active' : 'inactive',
                $row['compatible'] ? 'yes' : 'no — ' . $row['reason']
            ));
        }
        return 0;
    }
}
