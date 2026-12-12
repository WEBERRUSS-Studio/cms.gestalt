<?php

declare(strict_types=1);

namespace ProtectedMedia;

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/media-endpoint.php';
require_once __DIR__ . '/scope-move.php';

/**
 * protected-media — the protect/unprotect door (MEDIA-07).
 *
 * The operator-facing surface that makes a scope protected (or releases it
 * again): move the files between public `uploads/<scope>/` and
 * `uploads/protected/<scope>/` (hash-verified, item-level containment),
 * rewrite every content reference, register the scope in `protected_dirs`
 * so the render rewrite (MEDIA-05) signs its references, and verify the
 * post-condition — the moved files are refused by the endpoint without a
 * signature.
 *
 * The reference rewrite is a SEAM (dependency inversion, decision 0031
 * § 2): the extension declares the contract, the transport wires the
 * domain implementation (gestalt\ContentReferenceRewriter — the domain owns
 * the save path; an extension never reaches a module's classes), so the
 * tool itself carries no content-module coupling:
 *
 *   $hits(string $needle): array<string, int>
 *       which documents carry the prefix, per-document counts — no saves.
 *   $rewriter(string $needle, string $replacement): array
 *       ['rewritten', 'rewritten_docs', 'legacy', 'failed'] — the rewrite
 *       through the shipped save paths (revisions are the undo history).
 *
 * The door pattern is content:migrate's (FORMAT-03): validate before the
 * first write, dry-run reports and writes nothing, a second run converges
 * ("already protected, 0 moved"), failures are named with reasons — never a
 * half-done silent state. The report says, in plain words, what happened and
 * what the operator should know (revisions = undo history; after unprotect
 * the scope is publicly served again).
 *
 * Registration note: `protected_dirs` merges defaults → file config →
 * runtime config → site config (site wins). The tool writes the runtime
 * config; if a site config shadows it, the report SAYS SO and names the
 * operator act — nothing silent.
 */
final class ScopeTool
{
    /**
     * The scope shape: a relative directory under the uploads root
     * (SUBDIR_PATTERN's grammar — segments of letters, digits, `-`, `_`),
     * never empty, never the protected root itself, never a traversal.
     *
     * @return string|null null when valid, the refusal reason otherwise
     */
    public static function validateScope(string $scope): ?string
    {
        $scope = trim($scope);
        if ($scope === '') {
            return 'a scope is required — the directory under uploads/ to protect, e.g. --scope=studio';
        }
        if ($scope === 'protected' || str_starts_with($scope, 'protected/')) {
            return 'the scope lives under uploads/ — the protected root is not a scope';
        }
        if (preg_match('/^[a-zA-Z0-9_-]+(\/[a-zA-Z0-9_-]+)*$/', $scope) !== 1) {
            return 'a scope is a relative directory of letters, digits, "-" and "_" — segments separated by "/"';
        }

        return null;
    }

    /**
     * The report shape both directions share. 'ok' is false on a refusal
     * (bad scope, scope not found) or a run that could not complete cleanly
     * (move failures, rewrite failures, registration failure).
     *
     * @param callable(string): array<string, int> $hits       the seam — which documents carry the prefix
     * @param callable(string, string): array<string, mixed> $rewriter the seam — the rewrite through the save paths
     * @return array<string, mixed>
     */
    public static function protect(string $scope, bool $dryRun, callable $hits, callable $rewriter, string $uploadsRoot = ''): array
    {
        return self::run($scope, true, $dryRun, $uploadsRoot, $hits, $rewriter);
    }

    /**
     * @param callable(string): array<string, int> $hits
     * @param callable(string, string): array<string, mixed> $rewriter
     * @return array<string, mixed>
     */
    public static function unprotect(string $scope, bool $dryRun, callable $hits, callable $rewriter, string $uploadsRoot = ''): array
    {
        return self::run($scope, false, $dryRun, $uploadsRoot, $hits, $rewriter);
    }

    /**
     * @param callable(string): array<string, int> $hits
     * @param callable(string, string): array<string, mixed> $rewriter
     * @return array<string, mixed>
     */
    private static function run(string $scope, bool $protect, bool $dryRun, string $uploadsRoot, callable $hits, callable $rewriter): array
    {
        $uploadsRoot = self::resolveRoot($uploadsRoot);

        $refusal = self::validateScope($scope);
        if ($refusal !== null) {
            return self::report($scope, $protect, $dryRun, ['ok' => false, 'lines' => [$refusal]]);
        }

        $publicDir = $uploadsRoot . '/' . $scope;
        $protectedDir = $uploadsRoot . '/protected/' . $scope;
        $from = $protect ? $publicDir : $protectedDir;
        $to = $protect ? $protectedDir : $publicDir;
        if (!is_dir($from) && !is_dir($to)) {
            return self::report($scope, $protect, $dryRun, [
                'ok' => false,
                'lines' => ['no files under ' . $from . '/ — nothing to ' . ($protect ? 'protect' : 'release') . '.'],
            ]);
        }

        $already = !$protect ? !is_dir($from) : !is_dir($from) && is_dir($to);
        $needle = '/uploads/' . ($protect ? $scope : 'protected/' . $scope) . '/';
        $hitsByDoc = $hits($needle);
        if ($dryRun) {
            return self::dryRunReport($scope, $protect, $from, $to, $already, $hitsByDoc);
        }

        $report = ['ok' => true, 'scope' => $scope, 'protect' => $protect, 'dry_run' => false];
        // Phase 1+2 — the move; the guard travels (MEDIA-04). Move failures
        // stop the run before references move: a reference to a file that
        // never landed would be broken. The re-run converges.
        $move = self::movePhase($protect, $from, $to, $uploadsRoot . '/protected', $report);
        if ($move === null) {
            return self::report($scope, $protect, false, ['ok' => false, 'lines' => $report['lines']]);
        }
        if ($move['failed'] !== []) {
            $report['ok'] = false;
            $report['lines'] = self::failureLines($scope, $protect, $move);

            return $report;
        }

        // Phase 3–5 — references (through the seam), registration, postcheck.
        self::referencePhase($scope, $protect, $already, $hitsByDoc, $needle, $rewriter, $report);
        $registration = self::registerPhase($scope, $protect, $report);
        self::postcheckPhase($protect, $scope, $uploadsRoot . '/protected', $move['moved_files'], $report);

        $report['lines'] = self::runLines($scope, $protect, $report, $registration);

        return $report;
    }

    private static function resolveRoot(string $uploadsRoot): string
    {
        $uploadsRoot = $uploadsRoot !== '' ? $uploadsRoot : (defined('UPLOADS_DIR') ? UPLOADS_DIR : BASE_PATH . '/uploads');

        return rtrim($uploadsRoot, '/');
    }

    /**
     * Phase 1 — the move, with the guard travelling (the protected root
     * carries its deny guard at first use, MEDIA-04). Returns null when the
     * protected root could not be prepared; $report then carries the reason.
     *
     * @param array<string, mixed> $report
     * @return array{moved: int, moved_files: list<string>, failed: list<array{name: string, reason: string}>, from_existed: bool, to_existed: bool}|null
     */
    private static function movePhase(bool $protect, string $from, string $to, string $protectedRoot, array &$report): ?array
    {
        if ($protect) {
            $guard = MediaEndpoint::ensureProtectedGuard($protectedRoot);
            if (!$guard['ok']) {
                $report['lines'] = ['the protected root cannot be prepared: ' . ($guard['message'] ?? 'unknown')];

                return null;
            }
        }

        $move = ScopeMover::move($from, $to);
        $report['moved'] = $move['moved'];
        $report['failed'] = $move['failed'];
        $report['already_protected'] = $move['from_existed'] ? false : ($protect ? is_dir($to) : true);

        return $move;
    }

    /**
     * Phase 3 — the references, through the seam (the domain's save paths).
     *
     * @param array<string, int> $hitsByDoc
     * @param array<string, mixed> $report
     */
    private static function referencePhase(
        string $scope,
        bool $protect,
        bool $already,
        array $hitsByDoc,
        string $needle,
        callable $rewriter,
        array &$report
    ): void {
        $replacement = '/uploads/' . ($protect ? 'protected/' . $scope : $scope) . '/';
        if ($already && $hitsByDoc === []) {
            $report['rewritten'] = 0;
            $report['rewritten_docs'] = [];
            $report['legacy'] = [];
            $report['hits'] = $hitsByDoc;

            return;
        }

        $rewrite = $rewriter($needle, $replacement);
        $report['rewritten'] = $rewrite['rewritten'];
        $report['rewritten_docs'] = $rewrite['rewritten_docs'];
        $report['legacy'] = $rewrite['legacy'];
        $report['hits'] = $hitsByDoc;
        if ($rewrite['failed'] !== []) {
            $report['ok'] = false;
            $report['rewrite_failed'] = $rewrite['failed'];
        }
    }

    /**
     * Phase 4 — the registration: the scope joins (or leaves) protected_dirs.
     *
     * @param array<string, mixed> $report
     * @return array{ok: bool, registered: bool, shadowed: bool, message: string}
     */
    private static function registerPhase(string $scope, bool $protect, array &$report): array
    {
        $registration = self::register($scope, $protect);
        $report['registered'] = $registration['registered'];
        $report['registration_shadowed'] = $registration['shadowed'];
        if (!$registration['ok']) {
            $report['ok'] = false;
        }

        return $registration;
    }

    /**
     * Phase 5 — the post-condition (protect only): the moved files are
     * refused by the endpoint without a signature.
     *
     * @param list<string> $movedFiles
     * @param array<string, mixed> $report
     */
    private static function postcheckPhase(bool $protect, string $scope, string $protectedRoot, array $movedFiles, array &$report): void
    {
        if (!$protect) {
            return;
        }

        $report['postcheck'] = ScopeMover::postcheck(
            $scope,
            $protectedRoot,
            $movedFiles,
            (string) (TokenService::config()['auth_mode'] ?? TokenService::MODE_SIGNED)
        );
    }

    /**
     * @param array<string, mixed> $base
     * @return array<string, mixed>
     */
    private static function report(string $scope, bool $protect, bool $dryRun, array $base): array
    {
        return array_merge([
            'ok' => false,
            'scope' => $scope,
            'protect' => $protect,
            'dry_run' => $dryRun,
            'moved' => 0,
            'failed' => [],
            'rewritten' => 0,
            'rewritten_docs' => [],
            'legacy' => [],
            'hits' => [],
            'registered' => false,
            'registration_shadowed' => false,
        ], $base);
    }

    /**
     * @param array<string, int> $hits
     * @return array<string, mixed>
     */
    private static function dryRunReport(string $scope, bool $protect, string $from, string $to, bool $already, array $hits): array
    {
        $verb = $protect ? 'protect' : 'release';
        $lines = ['media:' . ($protect ? 'protect' : 'unprotect') . ' (dry-run) — scope \'' . $scope . '\''];

        if ($already) {
            $lines[] = 'already ' . ($protect ? 'protected' : 'released') . ': 0 files would move, 0 references would rewrite.';
        } else {
            $files = is_dir($from) ? self::listFiles($from) : [];
            $lines[] = sprintf('files to %s: %d (%s/ → %s/)', $protect ? 'move' : 'move back', count($files), $from, $to);
            foreach (array_slice($files, 0, 20) as $rel) {
                $lines[] = '  ' . $rel . ' → ' . $to . '/' . $rel;
            }
            if (count($files) > 20) {
                $lines[] = '  … and ' . (count($files) - 20) . ' more';
            }
            $lines[] = sprintf('references to rewrite: %d documents', count($hits));
            foreach (array_keys($hits) as $doc) {
                $lines[] = '  ' . $doc . ' — ' . $hits[$doc] . ' reference(s)';
            }
            $lines[] = $protect
                ? 'scope registration: protected/' . $scope . ' will join protected_dirs (the render rewrite signs its references)'
                : 'scope removal: protected/' . $scope . ' will leave protected_dirs';
            if ($protect) {
                $files = is_dir($from) ? self::listFiles($from) : [];
                $example = $files !== [] ? $files[0] : '<file>';
                $lines[] = 'after protect, references resolve as: /extensions/protected-media/media.php?f=' . $scope . '/' . $example . '&e=<expiry>&s=<signature> (signed per render)';
            }
        }
        $lines[] = 'dry-run writes nothing.';

        return self::report($scope, $protect, true, ['ok' => true, 'lines' => $lines, 'hits' => $hits]);
    }

    /**
     * @param array{moved: int, moved_files: list<string>, failed: list<array{name: string, reason: string}>, from_existed: bool, to_existed: bool} $move
     * @return list<string>
     */
    private static function failureLines(string $scope, bool $protect, array $move): array
    {
        $lines = ['media:' . ($protect ? 'protect' : 'unprotect') . ' — scope \'' . $scope . '\''];
        $lines[] = sprintf('moved: %d file(s), failed: %d', $move['moved'], count($move['failed']));
        foreach ($move['failed'] as $failure) {
            $lines[] = '  FAILED ' . $failure['name'] . ': ' . $failure['reason'];
        }
        $lines[] = 'references NOT rewritten — a reference to a file that never landed would be broken; fix the failures and re-run (the run converges).';

        return $lines;
    }

    /**
     * @param array<string, mixed> $report
     * @param array{ok: bool, registered: bool, shadowed: bool, message: string} $registration
     * @return list<string>
     */
    private static function runLines(string $scope, bool $protect, array $report, array $registration): array
    {
        $verb = $protect ? 'protect' : 'unprotect';
        $lines = ['media:' . $verb . ' — scope \'' . $scope . '\''];

        if ($report['already_protected'] && ($report['moved'] ?? 0) === 0) {
            $lines[] = $protect
                ? 'already protected: uploads/protected/' . $scope . '/ is in place, 0 moved.'
                : 'already released: 0 moved.';
        } else {
            $lines[] = sprintf(
                'moved: %d file(s) %s (hash-verified before/after), failed: %d',
                $report['moved'],
                $protect ? 'into uploads/protected/' . $scope . '/' : 'back to uploads/' . $scope . '/',
                count($report['failed'])
            );
        }

        $lines[] = sprintf(
            'references %s: %d document(s) — revisions created by the normal save mechanism; the pre-write snapshot is the undo history',
            $protect ? 'rewritten' : 'rewritten back',
            $report['rewritten'] ?? 0
        );
        foreach ($report['legacy'] ?? [] as $doc) {
            $lines[] = '  legacy document NOT rewritten (no save path — the runtime does not read it): ' . $doc;
        }
        foreach ($report['rewrite_failed'] ?? [] as $failure) {
            $lines[] = '  FAILED ' . $failure['doc'] . ': ' . $failure['reason'];
        }

        $lines[] = $registration['message'];

        if ($protect) {
            $post = $report['postcheck'] ?? ['checked' => 0, 'refused' => 0, 'notes' => []];
            $lines[] = sprintf('postcheck: %d/%d moved file(s) refused by the endpoint without a signature', $post['refused'], $post['checked']);
            foreach ($post['notes'] as $note) {
                $lines[] = '  NOTE ' . $note;
            }
            $lines[] = 'storage deny: the shipped server configs refuse uploads/protected/ (MEDIA-02); the live probe is MEDIA-08\'s battery.';
        } else {
            $lines[] = 'after unprotect the scope is publicly served again.';
        }

        return $lines;
    }

    /**
     * The scope registration: join (protect) or leave (unprotect)
     * protected_dirs. The runtime config is written; if a site config
     * shadows it, the report names the operator act.
     *
     * @return array{ok: bool, registered: bool, shadowed: bool, message: string}
     */
    private static function register(string $scope, bool $protect): array
    {
        $entry = 'protected/' . $scope;
        $dirs = TokenService::config()['protected_dirs'] ?? [];
        if (!is_array($dirs)) {
            $dirs = [];
        }

        $in = in_array($entry, $dirs, true);
        if ($protect && !$in) {
            $saved = TokenService::updateConfig(['protected_dirs' => array_merge($dirs, [$entry])]);
            if (!$saved['ok']) {
                return ['ok' => false, 'registered' => false, 'shadowed' => false, 'message' => 'registration FAILED: ' . implode('; ', $saved['errors'] ?? [])];
            }
        } elseif (!$protect && $in) {
            $kept = array_values(array_filter($dirs, static fn ($d) => $d !== $entry));
            $saved = TokenService::updateConfig(['protected_dirs' => $kept]);
            if (!$saved['ok']) {
                return ['ok' => false, 'registered' => false, 'shadowed' => false, 'message' => 'removal FAILED: ' . implode('; ', $saved['errors'] ?? [])];
            }
        }

        $effective = TokenService::config()['protected_dirs'] ?? [];
        $registered = $protect
            ? in_array($entry, is_array($effective) ? $effective : [], true)
            : !in_array($entry, is_array($effective) ? $effective : [], true);

        if ($registered) {
            return [
                'ok' => true,
                'registered' => true,
                'shadowed' => false,
                'message' => $protect
                    ? 'scope registered: protected/' . $scope . ' is in protected_dirs'
                    : 'scope removed: protected/' . $scope . ' left protected_dirs',
            ];
        }

        // The write succeeded but the effective config disagrees — a site
        // config (extensions.protected-media) shadows the runtime file.
        return [
            'ok' => true,
            'registered' => false,
            'shadowed' => true,
            'message' => $protect
                ? 'registration SHADOWED: a site config (extensions.protected-media.protected_dirs) overrides the runtime config — add \'protected/' . $scope . '\' there for the render rewrite to sign its references'
                : 'removal SHADOWED: a site config (extensions.protected-media.protected_dirs) overrides the runtime config — remove \'protected/' . $scope . '\' there',
        ];
    }

    /**
     * @return list<string>
     */
    private static function listFiles(string $dir): array
    {
        $files = [];
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($it as $path) {
            if ($path instanceof \SplFileInfo && !$path->isDir()) {
                $files[] = substr($path->getPathname(), strlen($dir . '/'));
            }
        }
        sort($files);

        return $files;
    }
}
