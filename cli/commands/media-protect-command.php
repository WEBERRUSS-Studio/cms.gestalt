<?php

declare(strict_types=1);

namespace gestalt\CLI;

use ProtectedMedia\ScopeTool;

/**
 * media:protect — the protect door (MEDIA-07).
 *
 * `media:protect --scope=<dir> [--dry-run]`
 * The door only assembles — the tool (ProtectedMedia\ScopeTool) does the
 * work: move the scope's files into the protected tree (hash-verified,
 * item-level containment), rewrite every content reference through the
 * shipped save paths, register the scope, verify the post-condition. The
 * report is the tool's, printed line by line; failures exit 1 carrying the
 * reason — the content:migrate door pattern (FORMAT-03).
 *
 * The tool lives in the protected-media extension: without it this command
 * refuses cleanly, naming the install.
 */
class MediaProtectCommand extends Command
{
    public function getName(): string
    {
        return 'media:protect';
    }

    public function getDescription(): string
    {
        return 'Protect a media scope — move files into the protected tree, rewrite references, register the scope (media:protect --scope=<dir> [--dry-run])';
    }

    public function execute(array $args, Console $console): int
    {
        [$positional, $flags] = self::parse($args);
        if ($positional !== []) {
            $console->error('media:protect takes no arguments — options: --scope=<dir>, --dry-run.');

            return 1;
        }

        $scope = self::flag($flags, 'scope');

        // The tool lives in the protected-media extension: without it this
        // command refuses cleanly, naming the install.
        $extDir = BASE_PATH . '/extensions/protected-media';
        if (!is_file($extDir . '/lib/scope-tool.php')) {
            $console->error('media:protect needs the protected-media extension — install it via the panel or copy it into extensions/.');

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

        $report = ScopeTool::protect($scope, !empty($flags['dry-run']) && $flags['dry-run'] !== 'false', $hits, $rewriter);

        foreach ($report['lines'] as $line) {
            $console->info($line);
        }

        return $report['ok'] && $report['failed'] === [] ? 0 : 1;
    }
}
