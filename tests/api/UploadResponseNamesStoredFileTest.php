<?php

declare(strict_types=1);

namespace gestalt\tests\api;

use PHPUnit\Framework\TestCase;

/**
 * C51 — the upload response names the file that was written, not the client's numbers.
 *
 * The success block of `api/files/upload.php` emitted `$_FILES` values:
 * `'size' => $file['size']` is the byte count PHP recorded on ARRIVAL, and
 * `'mimeType' => $file['type']` is whatever the CLIENT declared. For an `.svg` the
 * endpoint rewrites the temp file with the sanitized result (`file_put_contents
 * ($file['tmp_name'], $sanitizedSvg)`) before moving it, so `size` described bytes
 * that no longer exist. Measured in the consuming snapshot on 2026-11-04: the
 * sanitizer's three strip cases answered **137 / 131 / 126 B** against **85 / 42 /
 * 76 B** on disk and served at the very URL the response named, and a benign SVG
 * answered **75 B** against **76 B** stored - the drift is not only a shrink. The
 * declared `text/plain` was answered back as the type while the file is served
 * `image/svg+xml`; the validator's own `finfo_file()` answer never reached the
 * response.
 *
 * The behaviour pin is the e2e case in `tests/e2e/specs/40-files.spec.js`. This is
 * the source-shape tripwire (the C19/C22 pattern): it holds in the PHPUnit job,
 * which runs both here and in a consuming checkout, while the e2e suite cannot
 * boot in every project.
 *
 * Since PILLAR-07 the success block lives in core/files/file-service.php and the
 * endpoint delegates to it: the tripwire follows the code, and
 * UploadRateLimitOrderTest pins that the delegation sits behind the rate limit.
 *
 * GODFILE-07 moved the upload acceptance path to core/files/file-upload.php —
 * the tripwire follows the code again; the endpoint's delegation to
 * FileService::store (now a delegator into the seam) is unchanged.
 */
final class UploadResponseNamesStoredFileTest extends TestCase
{
    private string $source;

    protected function setUp(): void
    {
        $this->source = (string) file_get_contents(dirname(__DIR__, 2) . '/core/files/file-upload.php');
    }

    public function testTheResponseStopsEchoingTheClientMetadata(): void
    {
        // Scoped to the assignment, not the bare expression: prose about the old
        // behaviour is allowed in this file, the report itself is not.
        foreach (["'size' => \$file['size']", "'mimeType' => \$file['type']"] as $echo) {
            $this->assertStringNotContainsString(
                $echo,
                $this->source,
                "the endpoint must not report the client's own value: {$echo}"
            );
        }
    }

    public function testTheSuccessBlockReportsTheStoredFile(): void
    {
        $movedAt = strpos($this->source, 'move_uploaded_file(');
        $this->assertNotFalse($movedAt, 'the endpoint must move the upload into uploads/');

        // Reported after the move, from the stored path - the only moment at which
        // the numbers describe the file the caller is being handed a URL for.
        foreach (['$fileObj->size()', '$fileObj->mimeType()'] as $storedValue) {
            $reportedAt = strpos($this->source, $storedValue);
            $this->assertNotFalse($reportedAt, "missing report of the stored file: {$storedValue}");
            $this->assertGreaterThan($movedAt, $reportedAt, "{$storedValue} must be read after the move");
        }
    }

    public function testTheSanitizerRewriteStillPrecedesTheMove(): void
    {
        // The whole reason `size` drifted: the rewrite happens after the client's
        // byte count was taken. Removing this ordering silently re-introduces the
        // lie even if the response block is left honest.
        $rewrittenAt = strpos($this->source, 'file_put_contents($file[\'tmp_name\'], $sanitizedSvg)');
        $movedAt = strpos($this->source, 'move_uploaded_file(');
        $this->assertNotFalse($rewrittenAt, 'the sanitized svg must be written back to the temp file');
        $this->assertNotFalse($movedAt, 'the endpoint must move the upload into uploads/');
        $this->assertLessThan($movedAt, $rewrittenAt, 'the sanitized bytes must be stored, not discarded');
    }
}
