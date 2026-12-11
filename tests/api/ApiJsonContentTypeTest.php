<?php

declare(strict_types=1);

namespace gestalt\tests\api;

use PHPUnit\Framework\TestCase;

/**
 * Every JSON Content-Type header this software emits names its charset
 * (v1.2 TASK-12, closed 2026-12-11).
 *
 * The wire property itself has been global since the API bootstrap: it
 * declares `Content-Type: application/json; charset=utf-8` for every
 * request, and ApiGateCoverageTest::testEveryEndpointLoadsTheApiBootstrap
 * pins that every endpoint loads that bootstrap. What was unowned was the
 * OVERRIDE side: 83 endpoint files re-declared
 * `header('Content-Type: application/json')` without a charset — header()
 * replaces by default, so the global charset declaration was cancelled at
 * every one of those sinks (measured 2026-12-11: 80/81 api files, plus
 * core/helpers/json-response.php (4), core/log/error-handlers.php (4),
 * core/response.php's Response object and the update platform-client's
 * outgoing request). The acceptance criterion "charset=utf-8 on all JSON
 * responses" was broken exactly where the code looked most deliberate.
 *
 * The rule the sweep leaves behind, as a scan over first-party PHP: any
 * string that IS a Content-Type application/json header — a PHP header()
 * call, a cURL header-array entry, or a Response-object content-Type
 * assignment — must carry `charset=utf-8`. Parse-side checks
 * (`strpos($contentType, 'application/json')`) and the Accept header are
 * not responses and not in scope; the floor assertion below pins that the
 * scan actually sees the emitters.
 */
final class ApiJsonContentTypeTest extends TestCase
{
    private const HEADER_FORMS = [
        // header('Content-Type: application/json') and the variant with
        // explicit replace/status arguments.
        '/header\s*\(\s*[\'"]Content-Type:\s*application\/json/',
        // cURL-style header arrays: $headers[] = 'Content-Type: application/json';
        '/[\'"]Content-Type:\s*application\/json/',
        // Response-object form (core/response.php).
        '/headers\[\s*[\'"]content-[Tt]ype[\'"]\s*]\s*=\s*[\'"]application\/json/',
    ];

    public function testEveryJsonContentTypeHeaderCarriesTheCharset(): void
    {
        $violations = [];
        $seen = 0;
        foreach ($this->firstPartyPhp() as $path => $content) {
            foreach (explode("\n", $content) as $number => $line) {
                $matched = false;
                foreach (self::HEADER_FORMS as $form) {
                    if (preg_match($form, $line) === 1) {
                        $matched = true;
                        break;
                    }
                }
                if (!$matched) {
                    continue;
                }
                $seen++;
                if (stripos($line, 'charset') === false) {
                    $violations[] = sprintf('%s:%d — %s', $path, $number + 1, trim($line));
                }
            }
        }

        $this->assertGreaterThanOrEqual(
            20,
            $seen,
            'only ' . $seen . ' JSON Content-Type emitters were scanned — the red-first run of this rule '
                . 'measured 99 (83 endpoint re-declarations since removed, 16 core emitters kept with '
                . 'charset); a scan this thin proves nothing'
        );

        $this->assertSame(
            [],
            $violations,
            "these first-party PHP sites emit a JSON Content-Type without naming a charset — header() "
                . "replaces by default, so each one cancels the global charset declaration:\n  "
                . implode("\n  ", $violations)
        );
    }

    public function testTheApiBootstrapCarriesTheGlobalJsonCharsetDeclaration(): void
    {
        // The single declaration the sweep relies on. If it goes missing,
        // every endpoint that echoes json_encode() without its own header —
        // the shape 69 files use — answers without a content type at all.
        $bootstrap = (string) file_get_contents(dirname(__DIR__, 2) . '/api/bootstrap.php');
        $this->assertMatchesRegularExpression(
            '/header\(\s*[\'"]Content-Type:\s*application\/json;\s*charset=utf-8[\'"]\s*\)/',
            $bootstrap,
            'api/bootstrap.php must declare application/json; charset=utf-8 for every API response'
        );
    }

    /**
     * @return array<string,string> path => source
     */
    private function firstPartyPhp(): array
    {
        $root = dirname(__DIR__, 2);
        $files = [];
        foreach (['core', 'api', 'modules', 'extensions'] as $dir) {
            $walker = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($root . '/' . $dir, \FilesystemIterator::SKIP_DOTS)
            );
            foreach ($walker as $file) {
                if ($file->isFile() && $file->getExtension() === 'php') {
                    $files[substr($file->getPathname(), strlen($root) + 1)]
                        = (string) file_get_contents($file->getPathname());
                }
            }
        }
        foreach (glob($root . '/*.php') ?: [] as $file) {
            $files[basename($file)] = (string) file_get_contents($file);
        }

        return $files;
    }
}
