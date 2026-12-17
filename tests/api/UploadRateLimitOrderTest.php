<?php

declare(strict_types=1);

namespace gestalt\tests\api;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * C22 — the rate limit must run BEFORE the expensive request work.
 *
 * api/files/upload.php ran `RateLimiter::attempt('file-upload', 20, 60)` as its
 * LAST check (line 144, measured 2026-10-16): a request that was going to be
 * rejected by the limit had already been read by `finfo_file()` over the whole
 * upload, and an .svg upload had additionally been loaded into memory, DOM-parsed
 * by `Sanitizer::sanitizeSvg()` and rewritten to the temp file. The limit
 * protected the disk write, not the CPU — which is the half that an attacker
 * scales on.
 *
 * The pin is a source-order tripwire (the C19 pattern): the limit sits after
 * auth + CSRF — so an off-site request cannot burn a real editor's bucket — and
 * before any file work. The repo-wide variant of the same tripwire keeps new
 * endpoints from re-introducing the pattern.
 *
 * Since PILLAR-07 the file work lives in core/files/file-service.php, so the
 * endpoint pin is: the delegation to FileService::store() sits behind the limit,
 * and the service carries the expensive work (the C51 response test pins the
 * ordering inside the service). GODFILE-07 moved the work to
 * core/files/file-upload.php behind FileService::store's delegator — the pin
 * follows the code.
 */
final class UploadRateLimitOrderTest extends TestCase
{
    /** File work that must never happen before the endpoint's own rate limit. */
    private const EXPENSIVE = ['finfo_open', 'sanitizeSvg', 'move_uploaded_file'];

    private function source(string $relative): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/' . $relative);
    }

    public function testTheUploadLimitRunsBeforeTheFileWork(): void
    {
        $source = $this->source('api/files/upload.php');
        $limitAt = strpos($source, 'RateLimiter::attempt');
        $this->assertNotFalse($limitAt, 'the endpoint must rate limit at all');

        // Gate first: only an authenticated request with a valid CSRF token may
        // spend a slot, otherwise an off-site form empties the editor's bucket.
        foreach (['Auth::requirePermission', 'Csrf::require('] as $gate) {
            $gateAt = strpos($source, $gate);
            $this->assertNotFalse($gateAt, "missing gate: {$gate}");
            $this->assertLessThan($limitAt, $gateAt, "{$gate} must run before the rate limit");
        }

        // Since PILLAR-07 the expensive work lives in FileService: the endpoint
        // must enter it only behind the limit, and the service must carry the work.
        $storeAt = strpos($source, 'FileService::store(');
        $this->assertNotFalse($storeAt, 'the endpoint must delegate the upload to FileService::store');
        $this->assertGreaterThan($limitAt, $storeAt, 'FileService::store must sit behind the rate limit');

        // GODFILE-07: the work itself lives in the upload seam now — the pin
        // follows the code; FileService::store is its delegator.
        $service = $this->source('core/files/file-upload.php');
        foreach (self::EXPENSIVE as $work) {
            $this->assertNotFalse(strpos($service, $work), "the service must carry {$work}");
        }
    }

    public function testTheLimitStillAnswers429(): void
    {
        // The 429 answer moved from `http_response_code(429); echo json_encode(…)`
        // to the single response path (Decision 0052) — the pin tracks the
        // idiom, the intent (the moved block answers 429) is unchanged.
        // PRD-06 (issue #578): the idiom moved again — the refusal now leaves
        // through the house door (jsonApiError, the ONE envelope); the ORDER
        // this file owns (limit before any file work) is untouched.
        $this->assertMatchesRegularExpression(
            '/RateLimiter::attempt\(\s*\'file-upload\'\s*,\s*20\s*,\s*60\s*\)\s*\)\s*\{\s*jsonApiError\(\s*\'Too many requests\.\'\s*,\s*429\s*\)/',
            $this->source('api/files/upload.php'),
            'the moved block must keep its 429 answer'
        );
    }

    /**
     * Repo-wide: no api endpoint may do file work before its own limit.
     * Measured before the fix: api/files/upload.php (limit 144, finfo 83). The
     * other flagged file, api/pages/blueprint.php, is the GET read path (a small
     * _fields.yml parse) while its POST write path limits first — not file work
     * of this class, so it is not in EXPENSIVE.
     */
    public function testNoEndpointDoesFileWorkBeforeItsRateLimit(): void
    {
        $root = dirname(__DIR__, 2) . '/api';
        $violations = [];

        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root));
        foreach ($files as $file) {
            if (!$file instanceof \SplFileInfo || $file->getExtension() !== 'php') {
                continue;
            }
            $source = (string) file_get_contents($file->getPathname());
            $limitAt = strpos($source, 'RateLimiter::attempt');
            if ($limitAt === false) {
                continue;
            }
            foreach (self::EXPENSIVE as $work) {
                $workAt = strpos($source, $work);
                if ($workAt !== false && $workAt < $limitAt) {
                    $violations[] = str_replace(dirname(__DIR__, 2) . '/', '', $file->getPathname())
                        . " ({$work} before the rate limit)";
                }
            }
        }

        $this->assertSame([], $violations, 'file work in front of the rate limit: ' . implode(', ', $violations));
    }
}
