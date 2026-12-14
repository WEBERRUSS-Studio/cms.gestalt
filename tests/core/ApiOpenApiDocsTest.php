<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use PHPUnit\Framework\TestCase;

/**
 * The generated OpenAPI contract (API-02, follows Decision 0073).
 *
 * The house doc-pin pattern (ExitSpecificationDocsTest): the artifact under
 * docs/ is generated, never hand-written, and the drift pin regenerates and
 * compares. Two more arms, because Decision 0073 made the public surface a
 * NAMED list: the surface set is asserted against the 18 names the decision
 * spells out and against the tracked file list (the spec cannot drift from
 * the files), and the developer-guide must point at the generated file.
 *
 * Static scan throughout — the builder reads the tree, no live install
 * config (the QUALITY-60 posture).
 */
final class ApiOpenApiDocsTest extends TestCase
{
    private const ROOT = __DIR__ . '/../..';

    private const SPEC = self::ROOT . '/docs/api/openapi.json';

    private const BUILDER = self::ROOT . '/tests/fixtures/api/build-openapi.php';

    /**
     * The allow-list, spelled out as Decision 0073 spells it: collections
     * index+show, entries index+show, pages index+show, search, blueprints
     * index+show+docs, files index+folders+usage+thumbnail, revisions
     * index+show, locales index+translations.
     */
    private const DECISION_0073_SURFACE = [
        'api/collections/index.php',
        'api/collections/show.php',
        'api/entries/index.php',
        'api/entries/show.php',
        'api/pages/index.php',
        'api/pages/show.php',
        'api/search.php',
        'api/blueprints/index.php',
        'api/blueprints/show.php',
        'api/blueprints/docs.php',
        'api/files/index.php',
        'api/files/folders.php',
        'api/files/usage.php',
        'api/files/thumbnail.php',
        'api/revisions/index.php',
        'api/revisions/show.php',
        'api/locales/index.php',
        'api/locales/translations.php',
    ];

    /** @return array<string,mixed> the builder's current answer */
    private function built(): array
    {
        $out = [];
        $exit = 0;
        exec('php ' . escapeshellarg(self::BUILDER) . ' 2>&1', $out, $exit);
        self::assertSame(0, $exit, "the builder must exit clean:\n" . implode("\n", $out));
        $decoded = json_decode(implode("\n", $out), true);
        self::assertIsArray($decoded, 'the builder prints JSON on STDOUT');

        return $decoded;
    }

    public function testTheCommittedSpecIsTheBuildersCurrentAnswer(): void
    {
        $this->assertFileExists(self::SPEC, 'the generated contract lives under docs/ (API-02 acceptance)');

        $committed = (string) file_get_contents(self::SPEC);
        $rebuilt = (string) shell_exec('php ' . escapeshellarg(self::BUILDER));

        // Byte equality — the builder is deterministic (no timestamps, sorted
        // parameter lists), so any difference IS drift.
        $this::assertSame(
            rtrim($rebuilt),
            rtrim($committed),
            'the committed spec is not the builder\'s current output — regenerate it '
            . '(php tests/fixtures/api/build-openapi.php > docs/api/openapi.json)'
        );
    }

    public function testTheSurfaceIsExactlyDecisions0073AllowList(): void
    {
        require_once self::BUILDER;
        $surface = array_keys(\apiSpecSurface());
        sort($surface);

        $this::assertEqualsCanonicalizing(
            self::DECISION_0073_SURFACE,
            $surface,
            'the generated surface must be exactly Decision 0073\'s 18 named read endpoints — '
            . 'growing it is a decision act, not a documentation habit'
        );

        // And every named file is really in the tracked tree, exactly as the
        // ApiGateCoverageTest enumeration sees it.
        $out = [];
        $exit = 0;
        exec('git -C ' . escapeshellarg(self::ROOT) . ' ls-files -- api/ 2>/dev/null', $out, $exit);
        $this::assertSame(0, $exit);
        $tracked = array_map('trim', $out);
        foreach ($surface as $file) {
            $this::assertContains($file, $tracked, "surface names a file the tree does not track: {$file}");
        }
    }

    public function testTheGuidePointsAtTheGeneratedContract(): void
    {
        $guide = (string) file_get_contents(self::ROOT . '/docs/developer-guide.md');
        $this->assertStringContainsString(
            'docs/api/openapi.json',
            $guide,
            'the integrator page must point at the machine-readable contract'
        );
        $this->assertStringContainsString(
            'build-openapi.php',
            $guide,
            'the guide must name how the contract is regenerated (it is generated, never hand-written)'
        );
    }

    /**
     * Doc-truthfulness, mechanically: every query parameter the committed
     * spec names for the audited endpoints is a string the endpoint file
     * itself reads (the spot audit API-02's acceptance asked for, run as a
     * pin instead of a one-time glance).
     */
    public function testTheSpecNamesNoParameterTheCodeDoesNotRead(): void
    {
        $spec = json_decode((string) file_get_contents(self::SPEC), true);
        $this::assertIsArray($spec);

        $audit = [
            '/api/entries/index.php' => 'api/entries/index.php',
            '/api/search.php' => 'api/search.php',
            '/api/revisions/index.php' => 'api/revisions/index.php',
            '/api/files/usage.php' => 'api/files/usage.php',
            '/api/collections/show.php' => 'api/collections/show.php',
        ];

        foreach ($audit as $path => $file) {
            $body = (string) file_get_contents(self::ROOT . '/' . $file);
            $parameters = $spec['paths'][$path]['get']['parameters'] ?? null;
            $this::assertIsArray($parameters, "the spec carries no parameters for {$path}");
            foreach ($parameters as $param) {
                $name = $param['name'];
                $this::assertMatchesRegularExpression(
                    '/(request->(?:get|query)\(\s*\'' . preg_quote($name, '/') . '\'|\$_GET\[\s*\'' . preg_quote($name, '/') . '\')/',
                    $body,
                    "the spec names ?{$name} on {$path} but that file never reads it — the generated shapes must answer the code, not the wish"
                );
            }
        }
    }

    /** The wire posture 0073 chose: no version prefix, paths as they run. */
    public function testTheSpecCarriesTheNoPrefixStabilityContract(): void
    {
        $spec = json_decode((string) file_get_contents(self::SPEC), true);
        foreach (array_keys($spec['paths'] ?? []) as $path) {
            $this->assertStringStartsWith('/api/', $path, 'paths are the real wire paths — no /v1, no rewriting');
        }
        $description = (string) ($spec['info']['description'] ?? '');
        $this->assertStringContainsString('stable within a major release line', $description);
        $this->assertStringContainsString('build-openapi.php', $description);
    }
}
