<?php

declare(strict_types=1);

namespace gestalt\CLI;

/**
 * make:extension — the package scaffold generator (Decision 0031 vocabulary:
 * the row says "make:plugin", the shipped package layer is extensions).
 *
 * The scaffold must survive the gate it will meet: the generated manifest
 * passes the same ManifestValidator the ZIP upload runs, and the package
 * carries the publishable section set the extension rules ask for (README
 * with Install/Configuration/Known limits, a changelog started at 0.1.0).
 * This is deliberately also the generator TASK-11 exposes in the panel —
 * one generator, two doors, no second scaffolder.
 *
 * The row's "make:field" is decided against as its own command: custom field
 * types join the FieldRegistry through a package (the seam is pinned by
 * FieldRegistryPackageSeamTest) — scaffolding a loose PHP file outside a
 * package would produce dead code, so it is a README note here.
 */
class MakeExtensionCommand extends Command
{
    public function getName(): string
    {
        return 'make:extension';
    }

    public function getDescription(): string
    {
        return 'Scaffold an extension package (--name= [--title=] [--description=] [--target=])';
    }

    public function execute(array $args, Console $console): int
    {
        [, $flags] = self::parse($args);

        $slug = self::flag($flags, 'name');
        if ($slug === '') {
            $slug = (string) $console->ask('Extension slug:');
        }
        if (!preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $slug)) {
            $console->error('Invalid --name: the slug is kebab-case (make:extension --name=acme-tools).');
            return 1;
        }

        $target = self::flag($flags, 'target') ?: BASE_PATH . '/extensions';
        $dir = rtrim($target, '/') . '/' . $slug;
        if (is_dir($dir)) {
            $console->error("Directory '$dir' already exists — refusing to overwrite.");
            return 1;
        }
        if (!mkdir($dir, 0755, true)) {
            $console->error("Failed to create '$dir'. Check file permissions.");
            return 1;
        }

        $title = self::flag($flags, 'title') ?: ucwords(str_replace('-', ' ', $slug));
        $description = self::flag($flags, 'description') ?: 'A cms.gestalt extension.';
        $today = date('Y-m-d');

        $manifest = [
            'name' => $title,
            'slug' => $slug,
            'version' => '0.1.0',
            'license' => 'MIT',
            'description' => $description,
            'gestalt_min_version' => GESTALT_VERSION,
            'hooks' => new \stdClass(),
        ];
        atomicFilePutContents(
            $dir . '/extension.json',
            json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n"
        );
        atomicFilePutContents($dir . '/config.json', "{\n}\n");

        atomicFilePutContents($dir . '/README.md', $this->readme($title, $slug));
        atomicFilePutContents(
            $dir . '/changelog.md',
            "# Changelog — {$slug}\n\n"
            . "All notable changes to this extension are documented here.\n"
            . "The format follows [Keep a Changelog](https://keepachangelog.com/), this project adheres to [Semantic Versioning](https://semver.org/).\n\n"
            . "## [0.1.0] - {$today}\n\n### Added\n- Initial scaffold.\n"
        );

        $console->info("Extension scaffold '$slug' created at $dir.");
        $console->info('Next: add behavior through hooks/ (see the README), then upload or copy into extensions/ and activate.');
        return 0;
    }

    private function readme(string $title, string $slug): string
    {
        return <<<MD
        # {$title}

        {$slug} — fill in what this extension does in one or two sentences.

        ## Install

        Copy or ZIP-upload this directory into `extensions/{$slug}/`, then activate
        it on the extensions panel page. Inert while deactivated.

        ## Configuration

        `config.json` carries portable defaults; per-site values live in
        `runtime/config.json` (gitignored, never served). Declare panel-editable
        settings with the manifest `settings` key, not in code.

        ## Hooks used

        None yet — one file per event under `hooks/`, each returning a closure
        registered by the manifest `hooks` map (deactivation detaches exactly
        those). Custom field types register through this package's bootstrap on
        the FieldRegistry seam; there is no separate `make:field`.

        ## Endpoints

        None. If this package adds `api.php`, it carries auth + CSRF + rate limit
        and reports its gate status here.

        ## CLI

        None.

        ## Known limits

        State the limits honestly here — a published extension that documents
        none is read as unaudited.
        MD;
    }
}
