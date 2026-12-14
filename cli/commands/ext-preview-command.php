<?php

declare(strict_types=1);

namespace gestalt\CLI;

use gestalt\ExtensionManager;
use gestalt\Preview;

/**
 * ext:preview — mint a design preview link (DES-07, Decision 0067 D3).
 *
 * Creating a preview is an operator act (Decision 0059's door — the panel
 * has no part in it); sharing the printed URL is the operator's choice.
 * The command signs; it never activates (R4): printing a link changes
 * nothing in the settings store, and the package stays inactive for
 * every other request.
 */
class ExtensionPreviewCommand extends Command
{
    /** The printed link's token window, like the draft preview's. */
    private const DEFAULT_TTL = Preview::TTL;

    /** One week — a link older than that is a forgotten page, not a preview. */
    private const MAX_TTL = 604800;

    public function __construct(private ?ExtensionManager $manager = null)
    {
    }

    public function getName(): string
    {
        return 'ext:preview';
    }

    public function getDescription(): string
    {
        return 'Print a signed, expiring preview URL for a design extension (ext:preview <slug> [--ttl=seconds] [--path=/])';
    }

    public function execute(array $args, Console $console): int
    {
        [$positional, $flags] = self::parse($args);
        $slug = $positional[0] ?? '';

        if (!preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $slug)) {
            $console->error('Invalid extension slug. Must be kebab-case (ext:preview <slug>).');
            return 1;
        }

        $ttl = self::DEFAULT_TTL;
        if (isset($flags['ttl'])) {
            if (!is_string($flags['ttl']) || !preg_match('/^\d+$/', $flags['ttl']) || (int) $flags['ttl'] < 1) {
                $console->error('The --ttl value must be a positive number of seconds (a zero TTL would sign a dead link).');
                return 1;
            }
            $ttl = min((int) $flags['ttl'], self::MAX_TTL);
        }

        $path = '/';
        if (isset($flags['path'])) {
            if (!is_string($flags['path']) || !str_starts_with($flags['path'], '/')) {
                $console->error('The --path value must start with "/" (a frontend route).');
                return 1;
            }
            $path = $flags['path'];
        }

        $manager = $this->manager ?? ExtensionManager::instance();
        $extension = $manager->get($slug) ?? ($manager->discover()[$slug] ?? null);
        if ($extension === null) {
            $console->error("Extension '$slug' not found — install the design first; a preview signs a slug, never a hope.");
            return 1;
        }
        if ($extension->templatesDir() === '' && $extension->componentsDir() === '') {
            $console->error("'$slug' declares no design surface (templates/ or components/) — there is nothing to preview. ext:preview is the design category (Decision 0066).");
            return 1;
        }

        $token = Preview::designToken($slug, $ttl);
        $base = defined('BASE_URL') ? rtrim((string) BASE_URL, '/') : '';

        $console->info('Preview URL for design ' . $slug . ' (valid ' . $ttl . ' s):');
        $console->info($base . $path . (str_contains($path, '?') ? '&' : '?') . 'design_preview=' . $token);
        return 0;
    }
}
