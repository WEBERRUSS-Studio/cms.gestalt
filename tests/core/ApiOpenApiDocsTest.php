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

    // ── API-03: the contract learns its own auth, errors and limits ─────

    /**
     * Every endpoint on the surface passes the two global gates before its
     * own code runs (api/bootstrap.php wires the rate limiter over every
     * path but the two auth ones; every surface file calls the auth door).
     * Measured on main: the contract carried ZERO 401/403/429 — an
     * integrator built no auth handling and learned about 429 when the
     * client broke. These pins hold the cross-cutting refusals, the
     * permission-gated 403 (naming the permission) and the rate-limit
     * headers.
     */
    public function testEveryEndpointCarriesTheCrossCuttingRefusals(): void
    {
        $spec = json_decode((string) file_get_contents(self::SPEC), true);
        $this::assertIsArray($spec);

        foreach (array_keys($spec['paths'] ?? []) as $path) {
            $responses = $spec['paths'][$path]['get']['responses'] ?? [];
            $file = substr($path, 1);

            $this->assertArrayHasKey(
                '401',
                $responses,
                "{$path}: the auth gate answers 401 before the endpoint's own code runs"
            );
            $this->assertArrayHasKey(
                '429',
                $responses,
                "{$path}: the global limiter answers 429 (api/bootstrap.php wires it over every path)"
            );

            // The permission gates: only files calling requirePermission or
            // requireResourcePermission can reach a 403 — and when they do,
            // the contract names what it refuses on. (requireResourcePermission
            // joined with SEC-17 #570: the resource scope refuses at
            // api/search.php's GET — the builder already emits that 403 with
            // the scope wording.)
            $body = (string) file_get_contents(self::ROOT . '/' . $file);
            if (preg_match_all("/Auth::requirePermission\('([^']+)'\)/", $body, $m) > 0) {
                $this->assertArrayHasKey('403', $responses, "{$path}: the permission gate answers 403");
                foreach (array_unique($m[1]) as $permission) {
                    $this->assertStringContainsString(
                        $permission,
                        (string) ($responses['403']['description'] ?? ''),
                        "{$path}: the 403 names the permission it refuses on ({$permission})"
                    );
                }
            } elseif (preg_match('/Auth::requireResourcePermission\(/', $body) === 1) {
                $this->assertArrayHasKey(
                    '403',
                    $responses,
                    "{$path}: the resource-scope gate answers 403 for a named resource outside the caller's block"
                );
            } else {
                $this->assertArrayNotHasKey(
                    '403',
                    $responses,
                    "{$path}: no permission gate in the file — a 403 here would be invented"
                );
            }

            // The limiter's headers ride the success answer too (applyHeaders
            // runs on every response); Retry-After is refusal-only.
            $success = $responses['200']['headers'] ?? [];
            foreach (['X-RateLimit-Limit', 'X-RateLimit-Remaining', 'X-RateLimit-Reset'] as $header) {
                $this->assertArrayHasKey($header, $success, "{$path}: the 200 carries {$header}");
            }
            $limited = $responses['429']['headers'] ?? [];
            foreach (['X-RateLimit-Limit', 'X-RateLimit-Remaining', 'X-RateLimit-Reset', 'Retry-After'] as $header) {
                $this->assertArrayHasKey($header, $limited, "{$path}: the 429 carries {$header}");
            }
        }
    }

    /**
     * The refusal examples and the header names are the GATES' own — read
     * from the gate sources here, independently of the builder's parse, so
     * the contract cannot carry a prettier fiction: a gate that rewords its
     * message or adds a refusal key reddens this pin.
     */
    public function testTheRefusalExamplesTrackTheGates(): void
    {
        $spec = json_decode((string) file_get_contents(self::SPEC), true);
        $this::assertIsArray($spec);

        $auth = (string) file_get_contents(self::ROOT . '/core/security/auth-permissions.php');
        $limiter = (string) file_get_contents(self::ROOT . '/core/security/ratelimiter.php');

        // The auth gate's own sentence + envelope shape (require()) — the
        // anchor mirrors the builder's: a first-occurrence search would read
        // whatever 401 site the file grows first.
        $this->assertMatchesRegularExpression("/'message'\s*=>\s*'([^']+)'/", $auth);
        $requireAt = strpos($auth, 'function require(');
        $this->assertNotFalse($requireAt, 'the 401 gate is findable by name');
        preg_match('/http_response_code\(401\)(.*?)exit;/s', substr($auth, $requireAt), $m401);
        $this->assertNotEmpty($m401[1] ?? '');
        preg_match("/'message'\s*=>\s*'([^']+)'/", $m401[1], $msg);
        $keys401 = [];
        preg_match_all("/^[ \t]*'(\w+)'\s*=>/m", $m401[1], $km);
        $keys401 = $km[1];

        // The permission gate's sentence (requirePermission()) — anchored to
        // the gate the contract names: 403 rides three gates (requireRole,
        // requirePermission, requireResourcePermission), and an unanchored
        // search would read requireRole's window (the mirror of the
        // builder's anchor — the two must not drift apart).
        $permAt = strpos($auth, 'function requirePermission(');
        $this->assertNotFalse($permAt, 'the permission gate is findable by name');
        preg_match('/http_response_code\(403\)(.*?)exit;/s', substr($auth, $permAt), $m403);
        preg_match("/'message'\s*=>\s*'([^']+)'/", $m403[1] ?? '', $msg403);

        // The limiter's sentence + envelope + headers (handleExceeded/applyHeaders).
        preg_match('/http_response_code\(429\)(.*?)exit;/s', $limiter, $m429);
        preg_match("/'message'\s*=>\s*'([^']+)'/", $m429[1] ?? '', $msg429);
        preg_match_all("/header\('(X-RateLimit-\w+|Retry-After)/", $limiter, $hm);
        $headerNames = array_values(array_unique($hm[1]));
        $this->assertNotEmpty($headerNames, 'the limiter names its headers in source');

        foreach ($spec['paths'] ?? [] as $path => $ops) {
            $responses = $ops['get']['responses'] ?? [];

            $example401 = $responses['401']['content']['application/json']['example'] ?? null;
            $this->assertIsArray($example401, "{$path}: the 401 carries a real envelope example");
            $this->assertSame($msg[1], $example401['message'] ?? '', "{$path}: the 401 example is the gate's own message");
            $this->assertEqualsCanonicalizing($keys401, array_keys($example401), "{$path}: the 401 example carries the gate's envelope keys");

            $example403 = $responses['403']['content']['application/json']['example'] ?? null;
            if ($example403 !== null) {
                $this->assertSame($msg403[1] ?? '', $example403['message'] ?? '', "{$path}: the 403 example is the gate's own message");
            }

            $example429 = $responses['429']['content']['application/json']['example'] ?? null;
            $this->assertIsArray($example429, "{$path}: the 429 carries a real envelope example");
            $this->assertSame($msg429[1] ?? '', $example429['message'] ?? '', "{$path}: the 429 example is the limiter's own message");

            $limited = $responses['429']['headers'] ?? [];
            $this->assertEqualsCanonicalizing($headerNames, array_keys($limited), "{$path}: the 429 headers are the limiter's own");
        }
    }

    public function testRetryBodyFieldsDescribeSecondsRemaining(): void
    {
        $spec = json_decode((string) file_get_contents(self::SPEC), true, 512, JSON_THROW_ON_ERROR);
        $properties = $spec['components']['schemas']['ErrorEnvelope']['properties'];

        $this->assertStringContainsString(
            'seconds',
            strtolower((string) $properties['rate_limit']['description']),
            'rate_limit.retry_after is a duration in seconds, not a Unix timestamp'
        );
        $this->assertStringNotContainsString(
            'unix',
            strtolower((string) $properties['rate_limit']['description'])
        );
        $this->assertStringContainsString(
            'seconds',
            strtolower((string) $properties['retryAfter']['description']),
            'retryAfter is a duration in seconds, not a Unix timestamp'
        );
        $this->assertStringNotContainsString(
            'unix',
            strtolower((string) $properties['retryAfter']['description'])
        );

        foreach (array_keys($spec['paths']) as $path) {
            $example = $spec['paths'][$path]['get']['responses']['429']
                ['content']['application/json']['example'];
            $this->assertSame(
                '<seconds remaining>',
                $example['rate_limit']['retry_after'] ?? null,
                "{$path}: the generated refusal example must use the implementation's seconds-remaining unit"
            );
        }
    }

    /**
     * Session-vs-token, honestly: the endpoints answer BOTH doors (the
     * session cookie and the token headers), so every operation declares
     * the alternatives itself — an integrator reading one operation learns
     * the whole auth story without reading the document level.
     */
    public function testEveryOperationDeclaresTheSecurityAlternatives(): void
    {
        $spec = json_decode((string) file_get_contents(self::SPEC), true);
        $this::assertIsArray($spec);

        $expected = [['apiTokenHeader' => []], ['bearerToken' => []], ['sessionCookie' => []]];
        foreach (array_keys($spec['paths'] ?? []) as $path) {
            $security = $spec['paths'][$path]['get']['security'] ?? null;
            $this->assertSame($expected, $security, "{$path}: every operation declares the three auth alternatives");
        }
        $this->assertSame($expected, $spec['security'] ?? null, 'the document level carries the same alternatives');
    }

    /**
     * The injection leg, mutation-proved the way the acceptance asks: a
     * NEW endpoint inherits the cross-cutting refusals without a word of
     * per-path prose. The leg plants an endpoint into the fixture's surface
     * (a patched builder copy in a scratch tree — API_SPEC_ROOT is
     * define-guarded, so the child process points it at the scratch), builds
     * and asserts the planted operation carries 401, the permission-gated
     * 403 and 429 with the limiter's headers.
     */
    public function testANewEndpointInheritsTheCrossCuttingRefusals(): void
    {
        $scratch = TESTS_DIR . '/tmp/api-03-plant';
        exec('rm -rf ' . escapeshellarg($scratch));
        mkdir($scratch . '/tree/api', 0777, true);
        mkdir($scratch . '/tree/core/security', 0777, true);

        // The middleware facts the builder reads — the real files, copied.
        foreach ([
            'api/bootstrap.php',
            'core/security/auth-permissions.php',
            'core/security/ratelimiter.php',
            'core/version.php',
        ] as $file) {
            copy(self::ROOT . '/' . $file, $scratch . '/tree/' . $file);
        }

        // The planted endpoint: auth-gated with a named permission, one
        // file-derived code of its own.
        file_put_contents($scratch . '/tree/api/planted.php', <<<'PHP'
<?php
/**
 * gestalt - API planted (the API-03 drift leg's fixture)
 */
Auth::requirePermission('entry.view');
http_response_code(400);
PHP);

        // The patched builder: the surface IS the planted endpoint — the
        // leg asks what a NEW endpoint inherits, not what the 18 keep, and
        // the scratch tree carries no other endpoint body.
        $builder = (string) file_get_contents(self::BUILDER);
        $needle = "    return [\n        'api/collections/index.php'";
        $this->assertStringContainsString($needle, $builder, 'the builder\'s surface shape moved — re-tell the planting leg');
        $start = strpos($builder, $needle);
        $end = strpos($builder, "\n    ];\n}", (int) $start);
        $this->assertNotFalse($end, 'the surface block\'s closing shape moved — re-tell the planting leg');
        $patched = substr($builder, 0, $start)
            . "    return [\n        'api/planted.php' => ['id' => 'plantedTest', 'tag' => 'planted'],\n    ];"
            . substr($builder, $end + 7); // the "\n}" that closes the function survives
        file_put_contents($scratch . '/build-patched.php', $patched);

        $runner = <<<'PHP'
<?php
define('API_SPEC_ROOT', $argv[1]);
require $argv[2];
echo json_encode(apiSpecBuild(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";
PHP;
        file_put_contents($scratch . '/run.php', $runner);

        $out = [];
        $exit = 0;
        exec(
            'php ' . escapeshellarg($scratch . '/run.php') . ' ' . escapeshellarg($scratch . '/tree') . ' ' . escapeshellarg($scratch . '/build-patched.php') . ' 2>&1',
            $out,
            $exit
        );
        $this->assertSame(0, $exit, "the planted build must exit clean:\n" . implode("\n", $out));

        $spec = json_decode(implode("\n", $out), true);
        $this->assertIsArray($spec);
        $responses = $spec['paths']['/api/planted.php']['get']['responses'] ?? [];

        $this->assertArrayHasKey('401', $responses, 'the planted endpoint inherits the auth refusal');
        $this->assertArrayHasKey('403', $responses, 'the planted endpoint inherits the permission refusal');
        $this->assertStringContainsString(
            'entry.view',
            (string) ($responses['403']['description'] ?? ''),
            'the inherited 403 names the planted file\'s permission'
        );
        $this->assertArrayHasKey('429', $responses, 'the planted endpoint inherits the rate-limit refusal');
        $this->assertArrayHasKey('Retry-After', $responses['429']['headers'] ?? [], 'the inherited 429 carries the limiter headers');
        $this->assertArrayHasKey('400', $responses, 'the file-derived code still rides');

        exec('rm -rf ' . escapeshellarg($scratch));
    }
}
