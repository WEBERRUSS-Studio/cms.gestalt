<?php

declare(strict_types=1);

namespace ProtectedMedia;

/**
 * protected-media — the scope mover (MEDIA-07).
 *
 * Moves a scope's files between the public uploads root and the protected
 * root, hash-verified before/after, with item-level containment: a file that
 * cannot move aborts THAT file (named, with a reason) and the rest continue —
 * never a half-moved silent state. The move is convergent: a second run
 * completes what a failed run left, and an already-moved file (target hash
 * equal) just removes the source.
 *
 * The protected root carries its own deny guard at first use (the C23
 * lesson — the guard travels, MEDIA-04): ensureProtectedGuard() runs before
 * the first file lands there.
 */
final class ScopeMover
{
    /**
     * Move every file under $from into $to (mirroring names), hash-verified.
     * Returns the move report. Empty source directories are pruned; the
     * source root itself is removed when it ends up empty.
     *
     * @return array{moved: int, moved_files: list<string>, failed: list<array{name: string, reason: string}>, from_existed: bool, to_existed: bool}
     */
    public static function move(string $from, string $to): array
    {
        $report = [
            'moved' => 0,
            'moved_files' => [],
            'failed' => [],
            'from_existed' => is_dir($from),
            'to_existed' => is_dir($to),
        ];
        if (!$report['from_existed']) {
            return $report;
        }

        $paths = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($from, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($paths as $path) {
            if (!$path instanceof \SplFileInfo || $path->isDir()) {
                continue;
            }
            $rel = substr($path->getPathname(), strlen($from . '/'));
            self::moveOne($path->getPathname(), $to . '/' . $rel, $rel, $report);
        }

        self::pruneEmptyDirs($from);

        return $report;
    }

    /**
     * The per-file move: hash-verified, target-never-overwritten, copy as
     * the cross-device fallback. A target that exists with DIFFERENT content
     * is a collision — refused by name, never overwritten.
     *
     * @param array{moved: int, moved_files: list<string>, failed: list<array{name: string, reason: string}>} $report
     */
    private static function moveOne(string $src, string $dst, string $rel, array &$report): void
    {
        $hashBefore = @hash_file('sha256', $src);
        if ($hashBefore === false) {
            $report['failed'][] = ['name' => $rel, 'reason' => 'source cannot be read'];
            return;
        }

        if (file_exists($dst)) {
            self::settleExisting($src, $dst, $hashBefore, $rel, $report);
            return;
        }

        $dir = dirname($dst);
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            $report['failed'][] = ['name' => $rel, 'reason' => 'target directory cannot be created'];
            return;
        }

        if (@rename($src, $dst)) {
            $hashAfter = @hash_file('sha256', $dst);
            if ($hashAfter === $hashBefore) {
                self::recordMoved($rel, $report);
            } else {
                // The file is at $dst but the hashes disagree — named, not
                // silent; the operator decides what to do with it.
                $report['failed'][] = ['name' => $rel, 'reason' => 'post-move hash mismatch — file left at target'];
            }
            return;
        }

        // Cross-device fallback: copy, verify, then remove the source — the
        // source survives until the target is proven.
        if (@copy($src, $dst) && @hash_file('sha256', $dst) === $hashBefore) {
            if (@unlink($src)) {
                self::recordMoved($rel, $report);
            } else {
                $report['failed'][] = ['name' => $rel, 'reason' => 'copied and verified, but the source copy is locked'];
            }
            return;
        }

        @unlink($dst); // remove any partial target
        $report['failed'][] = ['name' => $rel, 'reason' => 'copy failed or hash mismatch'];
    }

    /**
     * A target already exists: equal content means the move converged (the
     * source is removed, the file counts as moved); different content is a
     * collision — refused by name, never overwritten.
     *
     * @param array{moved: int, moved_files: list<string>, failed: list<array{name: string, reason: string}>} $report
     */
    private static function settleExisting(string $src, string $dst, string|false $hashBefore, string $rel, array &$report): void
    {
        if (@hash_file('sha256', $dst) !== $hashBefore) {
            $report['failed'][] = ['name' => $rel, 'reason' => 'target exists with different content'];

            return;
        }

        if (@unlink($src)) {
            self::recordMoved($rel, $report);
        } else {
            $report['failed'][] = ['name' => $rel, 'reason' => 'in place already, but the source copy is locked'];
        }
    }

    /**
     * @param array{moved: int, moved_files: list<string>, failed: list<array{name: string, reason: string}>} $report
     */
    private static function recordMoved(string $rel, array &$report): void
    {
        $report['moved']++;
        $report['moved_files'][] = $rel;
    }

    /**
     * Post-condition (criterion 5): every moved file exists under the
     * protected root AND the endpoint's door refuses it without a signature.
     * The door-first decision (MEDIA-04) makes the refusal honest in-process:
     * an unsigned, unauthenticated request is refused whatever the file is.
     *
     * @param list<string> $movedFiles scope-relative paths under the protected root
     * @return array{checked: int, refused: int, notes: list<string>}
     */
    public static function postcheck(string $scope, string $protectedRoot, array $movedFiles, string $authMode): array
    {
        $result = ['checked' => 0, 'refused' => 0, 'notes' => []];
        foreach ($movedFiles as $rel) {
            $result['checked']++;
            $path = $protectedRoot . '/' . $scope . '/' . $rel;
            if (!is_file($path)) {
                $result['notes'][] = $rel . ': not found under the protected root after the move';
                continue;
            }
            $decision = MediaEndpoint::decide(
                ['f' => $scope . '/' . $rel],
                [],
                [
                    'activated' => true,
                    'gateAuthed' => false,
                    'authMode' => $authMode,
                    'protectedRoot' => $protectedRoot,
                    'now' => time(),
                ]
            );
            if ((int) ($decision['status'] ?? 0) === 403) {
                $result['refused']++;
            } else {
                $result['notes'][] = $rel . ': the endpoint answered ' . (int) ($decision['status'] ?? 0) . ' to an unsigned request';
            }
        }

        return $result;
    }

    /**
     * Remove empty directories bottom-up after a move. The source root goes
     * too when it ends up empty — a fully moved scope leaves no husk.
     */
    private static function pruneEmptyDirs(string $root): void
    {
        $dirs = [];
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $path) {
            if ($path instanceof \SplFileInfo && $path->isDir()) {
                $dirs[] = $path->getPathname();
            }
        }
        foreach ($dirs as $dir) {
            @rmdir($dir);
        }
        @rmdir($root);
    }
}
