<?php

declare(strict_types=1);

namespace gestalt\extensions;

use InvalidArgumentException;
use RuntimeException;
use gestalt\ManifestValidator;

/**
 * The one extension scaffold generator (v1.3 TASK-11).
 *
 * Decision 0031 put the package layer's mechanics in core/extensions/ —
 * this class knows a package's SHAPE (manifest gate, kebab slug, the
 * publishable README/changelog section set), never a package's name. It is
 * deliberately the single source behind every scaffolding door:
 * `cli/gestalt make:extension` (TASK-03) is the door today;
 * `api/extensions/generate.php` was the other and is retired with EXTUX-04
 * (Decision 0059 — the create/generate act is the operator channel's).
 * A second scaffolder would be two templates drifting apart, so
 * ExtensionGeneratorTest pins the CLI door's bytes against the class's.
 *
 * The row's sketch described gestalt\Plugin, HookManager::listen,
 * plugin.json and version 1.0.0 — none of which the product reads. The
 * shipped contract is the ManifestValidator, and the scaffold validates
 * itself against it before a byte is written.
 */
class ExtensionGenerator
{
    /** The slug rule shared by every door and the upload scanner. */
    public const SLUG_PATTERN = '/^[a-z0-9]+(-[a-z0-9]+)*$/';

    /**
     * Write a scaffold into "$targetBase/$slug" and return the directory.
     *
     * @throws InvalidArgumentException when the slug breaks the rule
     * @throws RuntimeException when the target exists or cannot be written
     */
    public static function generate(string $slug, string $title, string $description, string $targetBase): string
    {
        if (!preg_match(self::SLUG_PATTERN, $slug)) {
            throw new InvalidArgumentException(
                "Invalid slug '$slug': the package slug is kebab-case, like acme-tools."
            );
        }

        $title = trim($title) !== '' ? $title : ucwords(str_replace('-', ' ', $slug));
        $description = trim($description) !== '' ? $description : 'A cms.gestalt extension.';

        $manifest = self::manifest($slug, $title, $description);

        // Validate what the gate will actually read: the manifest as it
        // exists ON DISK (json round-trip). Measured 2026-12-11: an empty
        // stdClass passes json_encode as {} but fails the validator
        // in-memory — the decoded form is the one the upload gate sees.
        $verdict = ManifestValidator::validateExtensionManifest(
            json_decode((string) json_encode($manifest), true) ?: []
        );
        if (!$verdict['valid']) {
            throw new RuntimeException('The generated manifest failed its own gate: ' . implode('; ', $verdict['errors']));
        }

        $dir = rtrim($targetBase, '/') . '/' . $slug;
        if (is_dir($dir)) {
            throw new RuntimeException("Directory '$dir' already exists — refusing to overwrite.");
        }
        if (!mkdir($dir, 0755, true)) {
            throw new RuntimeException("Failed to create '$dir'. Check file permissions.");
        }

        atomicFilePutContents(
            $dir . '/extension.json',
            json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n"
        );
        atomicFilePutContents($dir . '/config.json', "{\n}\n");
        atomicFilePutContents($dir . '/README.md', self::readme($title, $slug));
        atomicFilePutContents($dir . '/changelog.md', self::changelog($slug));

        return $dir;
    }

    /**
     * @return array<string,mixed>
     */
    private static function manifest(string $slug, string $title, string $description): array
    {
        return [
            'name' => $title,
            'slug' => $slug,
            'version' => '0.1.0',
            'license' => 'MIT',
            'description' => $description,
            'gestalt_min_version' => GESTALT_VERSION,
            'hooks' => new \stdClass(),
        ];
    }

    private static function readme(string $title, string $slug): string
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

    private static function changelog(string $slug): string
    {
        return "# Changelog — {$slug}\n\n"
            . "All notable changes to this extension are documented here.\n"
            . "The format follows [Keep a Changelog](https://keepachangelog.com/), this project adheres to [Semantic Versioning](https://semver.org/).\n\n"
            . '## [0.1.0] - ' . date('Y-m-d') . "\n\n### Added\n- Initial scaffold.\n";
    }
}
