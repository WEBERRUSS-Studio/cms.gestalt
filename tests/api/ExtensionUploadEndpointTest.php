<?php

declare(strict_types=1);

namespace gestalt\tests\api;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * api/extensions/upload.php must be a real, gated endpoint.
 *
 * It was neither (security audit 2026-11-28, finding 8):
 *
 *   Csrf::validate();                  // no argument, result discarded — a no-op
 *   $platform = new ExtensionPlatform(); // class does not exist → fatal
 *
 * So the one gate that protects every other mutation was missing here, and at
 * the same time nothing could ever reach it: every call died on the missing
 * class, which is also why the panel's upload button never worked. Both halves
 * matter — "dead code" is not "harmless" when the code is an ungated install
 * path waiting for someone to fix the class name.
 */
final class ExtensionUploadEndpointTest extends TestCase
{
    /**
     * Comments stripped: this file documents the defect it fixes, and a raw
     * substring check would match the quoted old shape in the prose.
     */
    private function source(): string
    {
        $stripped = php_strip_whitespace(dirname(__DIR__, 2) . '/api/extensions/upload.php');
        $this->assertNotSame('', $stripped, 'the endpoint source must be readable and valid PHP');

        return $stripped;
    }

    public function testTheCsrfGateActuallyValidates(): void
    {
        $source = $this->source();

        $this->assertStringContainsString(
            'Csrf::require(',
            $source,
            'the endpoint must use the gate that answers 419, not a discarded result'
        );
        $this->assertStringNotContainsString(
            'Csrf::validate();',
            $source,
            'Csrf::validate() with no argument and a thrown-away result validates nothing'
        );
    }

    /**
     * Runtime check, not a grep: every class an api/extensions endpoint
     * instantiates must exist. `ExtensionPlatform` was a name that resolved
     * nowhere, and a source-only test could have "verified" it as long as it was
     * spelled consistently.
     */
    public function testEveryExtensionEndpointInstantiatesAClassThatExists(): void
    {
        $root = dirname(__DIR__, 2);
        $declared = $this->coreClassShortNames($root . '/core');
        $missing = [];

        foreach (glob($root . '/api/extensions/*.php') ?: [] as $file) {
            if (basename($file) === 'bootstrap.php') {
                continue;
            }

            // Comments stripped: this endpoint's docblock quotes the class name
            // it no longer uses, and the scan is about code.
            $source = (string) php_strip_whitespace($file);

            // Qualified names included; the doubled backslashes are what PCRE
            // needs to see one literal backslash inside the class.
            preg_match_all(
                '/new\s+\\\\?([A-Za-z_][A-Za-z0-9_\\\\]*)\s*\(/',
                $source,
                $matches
            );

            foreach ($matches[1] as $class) {
                $short = substr(strrchr('\\' . $class, '\\'), 1);
                if (isset($declared[strtolower($short)])) {
                    continue;
                }
                $missing[] = basename($file) . ' -> ' . $class;
            }
        }

        $this->assertSame([], $missing, 'endpoints instantiating an unknown class: ' . implode(', ', $missing));
    }

    /**
     * Short names of every class core/ declares.
     *
     * class_exists() cannot answer this question in a test process: the endpoints
     * use the aliases api/bootstrap.php installs, which only exist inside a real
     * request. Comparing against what the source tree declares is the same
     * question, asked of the thing that actually decides the answer.
     *
     * @return array<string,true> lowercase short name => present
     */
    private function coreClassShortNames(string $coreDir): array
    {
        $names = [];
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($coreDir));

        foreach ($files as $file) {
            if (!$file instanceof SplFileInfo || $file->getExtension() !== 'php') {
                continue;
            }

            $source = (string) file_get_contents($file->getPathname());
            if (preg_match_all('/^(?:abstract |final )?class\s+([A-Za-z0-9_]+)/m', $source, $m) === false) {
                continue;
            }

            foreach ($m[1] as $name) {
                $names[strtolower($name)] = true;
            }
        }

        return $names;
    }

    /**
     * Gate order, the C22 rule (tests/api/UploadRateLimitOrderTest.php): auth and
     * CSRF first, then the rate limit, then anything that touches the upload.
     */
    public function testTheGatesRunBeforeAnyWorkOnTheUpload(): void
    {
        $source = $this->source();

        $limitAt = strpos($source, 'RateLimiter::attempt');
        $this->assertNotFalse($limitAt, 'installing code must be rate limited');

        foreach (['Auth::requirePermission', 'Csrf::require('] as $gate) {
            $gateAt = strpos($source, $gate);
            $this->assertNotFalse($gateAt, "missing gate: {$gate}");
            $this->assertLessThan($limitAt, $gateAt, "{$gate} must run before the rate limit");
        }

        foreach (['installFromZip', 'is_uploaded_file'] as $work) {
            $workAt = strpos($source, $work);
            $this->assertNotFalse($workAt, "missing check or work: {$work}");
            $this->assertGreaterThan($limitAt, $workAt, "{$work} must sit behind the rate limit");
        }
    }

    public function testTheEndpointIsPostOnlyAndVerifiesTheUploadedFile(): void
    {
        $source = $this->source();

        $this->assertMatchesRegularExpression(
            '/method\(\)\s*!==\s*\'POST\'/',
            $source,
            'a GET to an install endpoint must be refused (405), not read as an empty upload'
        );
        $this->assertStringContainsString(
            'is_uploaded_file(',
            $source,
            'the path handed to the installer must be a file PHP received in this request'
        );
        $this->assertStringContainsString(
            "Auth::requirePermission('admin')",
            $source,
            'installing a ZIP writes executable code — admin only'
        );
    }
}
