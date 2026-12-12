<?php

declare(strict_types=1);

namespace gestalt\tests\api;

use PHPUnit\Framework\TestCase;

/**
 * Every uploads containment check must compare whole path segments.
 *
 * Four endpoints under api/files/ guarded their directory operations with
 *
 *     strpos($realTargetDir, $realUploadDir) !== 0
 *
 * A prefix test without the trailing separator also matches a SIBLING whose
 * name starts with the root name: with root <docroot>/uploads the path
 * <docroot>/uploads-backup passes it. POST /api/files/folder-delete.php
 * `path=../uploads-backup&recursive=1` therefore recursive-deleted a directory
 * the CMS does not own, and folder-rename/folders renamed and created
 * directories outside uploads — with `file.delete`/`file.edit`/`file.create`
 * held by `redakteur` and `autor` too, not only by admin
 * (security audit 2026-11-28, finding 3).
 *
 * PathValidator::safeSubdirPath() and Router::routeApi()/routePanel() already
 * compare with `DIRECTORY_SEPARATOR`; this tripwire keeps the file endpoints on
 * the same helper instead of letting the bare-prefix form come back.
 *
 * Since PILLAR-07 the operations live in core/files/file-service.php behind the
 * endpoints, so the glob below passes on the delegating endpoints — it stays as
 * the guard against re-inlined containment — and the service itself gets the
 * same two rules in testTheFileServiceComparesContainmentWithTheHelper().
 *
 * GODFILE-07 moved the containment comparison (resolvedInside) to
 * core/files/file-service-rules.php, the shared-rules seam of the split; the
 * pin follows the code (the storage-ratchet precedent) — the bare-prefix check
 * stays on the service, the helper requirement lands on the file that now
 * holds the containment.
 */
final class UploadsPathContainmentTest extends TestCase
{
    public function testNoFileEndpointComparesUploadsContainmentWithABarePrefix(): void
    {
        $root = dirname(__DIR__, 2);
        $barePrefix = [];

        foreach (glob($root . '/api/files/*.php') ?: [] as $file) {
            $source = (string) file_get_contents($file);
            if (preg_match('/strpos\(\s*\$real[A-Za-z_]*\s*,\s*\$realUploadDir/', $source)) {
                $barePrefix[] = basename($file);
            }
        }

        $this->assertSame([], $barePrefix, 'endpoints comparing uploads containment with a bare prefix: ' . implode(', ', $barePrefix));
    }

    public function testEveryEndpointResolvingUploadsUsesTheContainmentHelper(): void
    {
        $root = dirname(__DIR__, 2);
        $withoutHelper = [];

        foreach (glob($root . '/api/files/*.php') ?: [] as $file) {
            $source = (string) file_get_contents($file);
            if (!str_contains($source, 'realpath(UPLOADS_DIR)')) {
                continue;
            }
            if (!str_contains($source, 'PathValidator::isInsideRoot(')) {
                $withoutHelper[] = basename($file);
            }
        }

        $this->assertSame([], $withoutHelper, 'endpoints resolving uploads without the containment helper: ' . implode(', ', $withoutHelper));
    }

    public function testTheFileServiceComparesContainmentWithTheHelper(): void
    {
        $source = (string) file_get_contents(dirname(__DIR__, 2) . '/core/files/file-service.php');
        $rules = (string) file_get_contents(dirname(__DIR__, 2) . '/core/files/file-service-rules.php');

        $this->assertSame(
            0,
            preg_match('/strpos\(\s*\$real[A-Za-z_]*\s*,\s*\$real/', $source),
            'the file service must not compare uploads containment with a bare prefix'
        );
        // GODFILE-07: the containment comparison lives in the shared-rules
        // seam now — the pin follows the code, the rule does not move.
        $this->assertStringContainsString(
            'PathValidator::isInsideRoot(',
            $rules,
            'the uploads containment rules must compare with the helper'
        );
    }
}
