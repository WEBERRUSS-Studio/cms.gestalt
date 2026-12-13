<?php

declare(strict_types=1);

namespace gestalt\CLI;

use gestalt\extensions\ExtensionInstaller;
use gestalt\ExtensionManager;
use gestalt\Log;
use gestalt\ManifestValidator;

/**
 * ext:install — the install door (Decision 0059, E1/E4/E6).
 *
 * Two sources, one pipeline: a ZIP rides `ExtensionInstaller::installFromZip()`
 * unchanged (manifest gate, size limit, collision refusal — the refusal is the
 * only protection against a ZIP silently replacing an installed extension),
 * and a directory is accepted only when it already sits at
 * `extensions/<slug>` — the harness workflow. The directory path validates
 * and registers; it never copies (no duplication of the installer's private
 * helpers, Decision 0006: the format stays local).
 *
 * The update policy is stated, not invented: ZIP → `ext:remove` +
 * `ext:install` or the documented copy-over; git-installed → `git pull`.
 */
class ExtensionInstallCommand extends Command
{
    /** The boundary sentence — QUALITY-10's principle, re-anchored to the CLI (E6/E8). */
    private const BOUNDARY = 'Installing an extension runs its code — there is no sandbox.';

    public function __construct(
        private ?ExtensionManager $manager = null,
        private ?ExtensionInstaller $installer = null,
    ) {
    }

    public function getName(): string
    {
        return 'ext:install';
    }

    public function getDescription(): string
    {
        return 'Install an extension from a ZIP or an in-place directory (ext:install <zip|dir> [--yes])';
    }

    public function execute(array $args, Console $console): int
    {
        [$positional, $flags] = self::parse($args);
        $source = $positional[0] ?? '';

        if ($source === '') {
            $console->error('Usage: ext:install <package.zip | extensions/<slug>> [--yes]');
            return 1;
        }
        if (!file_exists($source)) {
            $console->error("Source not found: $source");
            return 1;
        }

        return is_dir($source)
            ? $this->installDirectory($source, $flags, $console)
            : $this->installZip($source, $flags, $console);
    }

    private function installZip(string $source, array $flags, Console $console): int
    {
        $installer = $this->installer ?? new ExtensionInstaller();

        if (!$this->confirm($source, $this->peekManifest($source), $flags, $console)) {
            return $this->refusal($flags, $console);
        }

        $result = $installer->installFromZip($source);
        if (!($result['success'] ?? false)) {
            $console->error((string) ($result['error'] ?? $result['message'] ?? 'Installation failed.'));
            return 1;
        }

        $console->info(sprintf(
            "Extension '%s' v%s installed. Activate it with: ext:activate %s",
            (string) ($result['slug'] ?? ''),
            (string) ($result['version'] ?? ''),
            (string) ($result['slug'] ?? '')
        ));
        return 0;
    }

    private function installDirectory(string $source, array $flags, Console $console): int
    {
        $extensionsDir = (defined('BASE_PATH') ? BASE_PATH : \dirname(__DIR__, 2)) . '/extensions';
        $real = realpath($source);
        $base = realpath($extensionsDir);

        // The directory form is accepted only when it is exactly
        // <extensionsDir>/<slug> — discovery scans that one tree, so an
        // install from anywhere else would be a copy the command must not
        // invent (EXTUX-02: no copy code).
        if ($real === false || $base === false || dirname($real) !== $base) {
            $console->error(
                "Refused: a directory install must sit at extensions/<slug> — discovery scans that tree.\n"
                . "Two paths: build a ZIP and run 'ext:install package.zip', or move the directory to '$extensionsDir/<slug>' and run this again."
            );
            return 1;
        }

        $manifestFile = $real . '/extension.json';
        if (!is_file($manifestFile)) {
            if (is_file($real . '/module.json')) {
                $console->error(
                    'Package is a module (module.json) — the extension pipeline installs extension.json packages only.'
                );
                return 1;
            }
            $console->error("No extension.json in $real — not an extension package.");
            return 1;
        }

        $manifest = json_decode((string) file_get_contents($manifestFile), true);
        if (!is_array($manifest)) {
            $console->error('extension.json is not valid JSON.');
            return 1;
        }

        $validation = ManifestValidator::validateExtensionManifest($manifest);
        if (!($validation['valid'] ?? false)) {
            $console->error('Extension manifest is invalid: ' . implode(' ', $validation['errors'] ?? []));
            return 1;
        }

        $slug = (string) $manifest['slug'];
        $manager = $this->manager ?? ExtensionManager::instance();

        // Collision check: the slug may belong to ANOTHER installation (a ZIP
        // install, a different directory) — that refusal stays. A discovery
        // hit on this very directory is the directory itself, not a collision.
        $installed = $manager->get($slug);
        if ($installed !== null && realpath($installed->path()) !== $real) {
            $console->error(
                "Extension '$slug' is already installed at " . $installed->path() . "\n"
                . 'Update policy: ext:remove + ext:install (ZIP), the documented copy-over, or git pull (git-installed).'
            );
            return 1;
        }

        if (!$this->confirm($source, $manifest, $flags, $console)) {
            return $this->refusal($flags, $console);
        }

        cache()->flush();
        $manager->discover();
        Log::info('Extension installed', ['slug' => $slug, 'source' => 'directory']);

        $console->info(sprintf(
            "Extension '%s' v%s is in place and discovered. Activate it with: ext:activate %s",
            $slug,
            (string) ($manifest['version'] ?? ''),
            $slug
        ));
        return 0;
    }

    /**
     * The confirm (E6): what is being installed, the boundary sentence, and
     * an explicit yes. A pipe gets null from ask() — the command refuses and
     * points at --yes (the Console contract), never installs on silence.
     *
     * @param array<string, mixed> $manifest
     * @param array<string, string|true> $flags
     */
    private function confirm(string $source, array $manifest, array $flags, Console $console): bool
    {
        if (isset($flags['yes'])) {
            return true;
        }

        $console->info('Package to install: ' . $source);
        if ($manifest !== []) {
            $console->info(sprintf(
                '  %s v%s — %s',
                (string) ($manifest['name'] ?? $manifest['slug'] ?? '?'),
                (string) ($manifest['version'] ?? '?'),
                (string) ($manifest['slug'] ?? '?')
            ));
            if (($manifest['author'] ?? '') !== '') {
                $console->info('  author: ' . (string) $manifest['author']);
            }
            foreach (['dependencies' => 'dependencies', 'conflicts' => 'conflicts'] as $key => $label) {
                $items = $manifest[$key] ?? [];
                if (is_array($items) && $items !== []) {
                    $console->info("  $label: " . implode(', ', array_keys($items)));
                }
            }
        }
        $console->info(self::BOUNDARY);

        $answer = $console->ask('Install this package? Type "yes" to continue: ');
        if ($answer === null) {
            // The prompt was written; the refusal message below carries the flag.
            return false;
        }
        return strtolower($answer) === 'yes';
    }

    /**
     * @param array<string, string|true> $flags
     */
    private function refusal(array $flags, Console $console): int
    {
        if (isset($flags['yes'])) {
            $console->error('Refused — nothing installed.');
        } else {
            $console->error('Refused — nothing installed. On a pipe, pass --yes to confirm non-interactively.');
        }
        return 1;
    }

    /**
     * Best-effort manifest read from a ZIP for the confirm display — the
     * public ZipArchive API only, never the installer's private helpers.
     * Without ext-zip (or with an unreadable archive) the confirm carries
     * the boundary sentence and the path; the installer answers the rest.
     *
     * @return array<string, mixed>
     */
    private function peekManifest(string $zipPath): array
    {
        if (!class_exists('ZipArchive')) {
            return [];
        }
        $zip = new \ZipArchive();
        if ($zip->open($zipPath) !== true) {
            return [];
        }
        try {
            $name = $zip->locateName('extension.json');
            if ($name === false) {
                // Root first, then one level down — the same shape the
                // installer's staging lookup accepts, read-only here.
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $entry = (string) $zip->getNameIndex($i);
                    if (preg_match('#^[^/]+/extension\.json$#', $entry) === 1) {
                        $name = $zip->locateName($entry);
                        break;
                    }
                }
            }
            if ($name === false) {
                return [];
            }
            $manifest = json_decode((string) $zip->getFromIndex($name), true);
            return is_array($manifest) ? $manifest : [];
        } finally {
            $zip->close();
        }
    }
}
