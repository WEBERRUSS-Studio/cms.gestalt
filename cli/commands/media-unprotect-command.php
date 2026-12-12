<?php

declare(strict_types=1);

namespace gestalt\CLI;

use ProtectedMedia\ScopeTool;

/**
 * media:unprotect — the release door (MEDIA-07).
 *
 * `media:unprotect --scope=<dir> [--dry-run]`
 * The exact inverse of media:protect: the files come back to public
 * uploads/, the references are rewritten back through the same save paths,
 * the scope leaves protected_dirs — and the report says, in plain words,
 * that the scope is publicly served again.
 */
class MediaUnprotectCommand extends Command
{
    public function getName(): string
    {
        return 'media:unprotect';
    }

    public function getDescription(): string
    {
        return 'Release a media scope — move files back to public uploads, rewrite references back (media:unprotect --scope=<dir> [--dry-run])';
    }

    public function execute(array $args, Console $console): int
    {
        [$positional, $flags] = self::parse($args);
        if ($positional !== []) {
            $console->error('media:unprotect takes no arguments — options: --scope=<dir>, --dry-run.');

            return 1;
        }

        $scope = self::flag($flags, 'scope');

        // The tool lives in the protected-media extension: without it this
        // command refuses cleanly, naming the install.
        $extDir = BASE_PATH . '/extensions/protected-media';
        if (!is_file($extDir . '/lib/scope-tool.php')) {
            $console->error('media:unprotect needs the protected-media extension — install it via the panel or copy it into extensions/.');

            return 1;
        }
        require_once $extDir . '/lib/bootstrap.php';
        require_once $extDir . '/lib/media-endpoint.php';
        require_once $extDir . '/lib/scope-move.php';
        require_once $extDir . '/lib/scope-tool.php';
        protected_media_boot(); // idempotent; test overrides survive

        // The seam (decision 0031 § 2): the extension declares the contract,
        // the transport wires the domain implementation — the domain owns the
        // save path, the extension never reaches a module's classes.
        $hits = static fn (string $needle): array => \gestalt\ContentReferenceRewriter::hits($needle);
        $rewriter = static fn (string $needle, string $replacement): array => \gestalt\ContentReferenceRewriter::rewrite($needle, $replacement);

        $report = ScopeTool::unprotect($scope, !empty($flags['dry-run']) && $flags['dry-run'] !== 'false', $hits, $rewriter);

        foreach ($report['lines'] as $line) {
            $console->info($line);
        }

        return $report['ok'] && $report['failed'] === [] ? 0 : 1;
    }
}
