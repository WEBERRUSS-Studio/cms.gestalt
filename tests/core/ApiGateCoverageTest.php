<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The API gate as a test, not a convention — QUALITY-04.
 *
 * Why this file exists: the no-rewrite deploy rule (AGENTS.md § Deployment
 * target) makes the endpoint FILE the unit of routing, and with it the unit of
 * guarding — every PHP file under `api/` carries its own bootstrap/auth/CSRF block.
 * That block has always been convention: PILLAR-07 moved domain logic out of
 * `api/` and explicitly left the gates in place ("each keeps its path, auth
 * check and CSRF validation untouched"), and nothing in the suite would notice
 * a future endpoint that forgot one. Measured 2026-12-07 on `main` @ `2f3e93fe`
 * by the scanner below: 81 endpoint files, 48 of them mutating, every
 * mutating one calling a `Csrf::` gate, and the only four without an
 * `Auth::require*` gate being the intended public entry points. That is a
 * measurement of today's discipline; this test is the gate.
 *
 * Four rules:
 *   1. Every endpoint loads `api/bootstrap.php` — the file's session start and
 *      class aliases. An endpoint that loads some other path has no gate at
 *      all, however many `Auth::` calls it spells correctly. This rule found a
 *      live defect the same day it was written: `api/update/schedule.php`
 *      required `__DIR__ . '/../../bootstrap.php'`, i.e. `<root>/bootstrap.php`,
 *      a file that exists in no checkout (`git ls-files bootstrap.php` is
 *      empty). Measured on the dev host: `GET /api/update/schedule.php` answered
 *      **200** carrying a PHP Warning and a Fatal error, while its sibling
 *      `/api/update/info.php` answered 401 with proper JSON. Fixed in this
 *      branch; the rule is what keeps it fixed.
 *   2. Every endpoint calls an auth gate (`Auth::require`, `Auth::requirePermission`,
 *      `Auth::requireRole`) unless it is on `PUBLIC_ENDPOINTS`.
 *   3. Every mutating endpoint calls a CSRF gate (`Csrf::require`,
 *      `Csrf::validateRequest`) unless it is on `CSRF_EXEMPT`.
 *   4. Every structure surface calls the managed gate (`ManagedMode::requireOff`)
 *      unless it is on `MANAGED_READS` — Decision 0060's promise: in managed
 *      mode no panel act changes structure or updates the installation. The
 *      pinned `MANAGED_GATED` list names the operator surface; a listed file
 *      that loses the check fails, and a structure file that joins neither
 *      list fails — a new structure endpoint cannot ship without the gate.
 *
 * Allow-lists (the `CoreBoundaryTest` machinery, deliberately the same shape):
 * an entry names why it is exempt and when the exemption expires — `permanent`
 * for a designed public entry point, otherwise a board row whose file must
 * exist. The list may only SHRINK: a violation outside it fails, and an entry
 * that no longer matches a measured violation fails too, so "temporarily"
 * cannot become permanent. A fifth public endpoint therefore fails the run.
 *
 * Scanner limits, named so they are decisions and not surprises:
 *   - Classification is per FILE. An endpoint that mutates without ever naming
 *     a write method is invisible to rule 3 — `api/update/schedule.php` is the
 *     measured instance (it reads `php://input` and calls `Csrf::require()`
 *     only on the apply branch). It is declared in
 *     `DECLARED_CLASSIFICATION_GAP`, and rule 2 still covers it: every one of
 *     the 81 files, mutating or not, must carry an auth gate.
 *   - Reading the request body is not mutation: four read endpoints
 *     (`api/entries/show.php` and friends) fall back to `$request->post()` for
 *     a GET parameter and correctly carry no CSRF gate. A body-read signal
 *     would classify them as writers and buy false reds, not safety.
 *   - Gate method names are matched by text after `::`, because `require` is a
 *     reserved word and tokenizes as `T_REQUIRE`, not `T_STRING` — a scanner
 *     that only accepted `T_STRING` would have reported this whole tree as
 *     ungated. `testTheScannerSeesAGateMethodNameThatIsAKeyword` pins it.
 *   - `use gestalt\Auth as A;` aliases are followed, so a rename cannot move an
 *     endpoint out of the scan. Group-use (`use a\{B, C};`) does not occur in
 *     this tree and is not parsed.
 *   - This catches OMISSION, not a wrong permission string:
 *     `Auth::requirePermission('page.edit')` is never checked against a role
 *     matrix here — that stays review work (board note).
 *   - Rule 4's scope is the structure directories (`api/blueprints/`,
 *     `api/collections/`, `api/update/`) plus `api/pages/blueprint.php`:
 *     content endpoints stay free (Decision 0060 E2), and `api/extensions/*`
 *     is Decision 0059's surface, not this gate's. A future structure
 *     endpoint that writes structure files from OUTSIDE those directories is
 *     the named limit — the pinned `MANAGED_GATED` list is the review record
 *     that catches it, the way rules 2/3 catch a wrong permission string.
 */
final class ApiGateCoverageTest extends TestCase
{
    private const BOOTSTRAP = 'api/bootstrap.php';

    /** Methods that constitute an auth gate. */
    private const AUTH_GATE_METHODS = ['require', 'requirePermission', 'requireRole'];

    /** Methods that constitute a CSRF gate. */
    private const CSRF_GATE_METHODS = ['require', 'validateRequest'];

    /** A file naming one of these is classified as mutating. */
    private const WRITE_METHODS = ['POST', 'PUT', 'PATCH', 'DELETE'];

    /**
     * Endpoints with no auth gate, each naming why it is public.
     * Shape: '<file>' => ['expires' => 'permanent' | 'YYYY-MM-DD', 'why' => string].
     *
     * @var array<string, array{expires: string, why: string}>
     */
    private const PUBLIC_ENDPOINTS = [
        'api/login.php' => [
            'expires' => 'permanent',
            'why' => 'the login form is how a user reaches the panel — gating it on auth is impossible.'
                . ' It carries its own Csrf::require() and a rate limit.',
        ],
        'api/logout.php' => [
            'expires' => 'permanent',
            'why' => 'ending a session must work for any session state; it validates the CSRF token'
                . ' through Csrf::validateRequest() and is idempotent.',
        ],
        'api/csrf-token.php' => [
            'expires' => 'permanent',
            'why' => 'hands out the CSRF token the login form needs before a user is authenticated.'
                . ' It is the only file allowed to be public and to carry a token.',
        ],
        self::BOOTSTRAP => [
            'expires' => 'permanent',
            'why' => 'not a route: the include every endpoint loads (session start, class aliases, the'
                . ' pending-password-change block). It guards nothing itself; rule 1 pins that it is loaded.',
        ],
    ];

    /**
     * Mutating files with no CSRF gate, each naming why it is exempt.
     *
     * @var array<string, array{expires: string, why: string}>
     */
    private const CSRF_EXEMPT = [
        self::BOOTSTRAP => [
            'expires' => 'permanent',
            'why' => 'names every HTTP verb in its pending-password-change block but performs no state'
                . ' change of its own; its callers carry the gate.',
        ],
    ];

    /**
     * The per-file classification gap, declared rather than discovered later:
     * these files are NOT classified mutating, and each carries its gate some
     * other way. The test asserts the measured state — when the file changes
     * shape, this entry goes stale and fails, which is the point.
     *
     * @var array<string, array{why: string}>
     */
    private const DECLARED_CLASSIFICATION_GAP = [
        'api/update/schedule.php' => [
            'why' => 'a cron endpoint that never compares the request method: it reads php://input and'
                . ' calls Csrf::require() only on the apply branch. Rule 2 still requires its auth gate.',
        ],
    ];

    // ==================================================================
    // Rule 4 — the managed gate (Decision 0060, MGD-03)
    // ==================================================================

    /** Methods that constitute a managed gate. */
    private const MANAGED_GATE_METHODS = ['requireOff'];

    /**
     * The pinned operator-surface list: the endpoints managed mode refuses
     * for everyone, admin included — the mode is not a role (Decision 0060
     * E1/E7). A listed file that loses `ManagedMode::requireOff()` fails the
     * run; the list only shrinks.
     *
     * @var array<string, array{expires: string, why: string}>
     */
    private const MANAGED_GATED = [
        'api/pages/blueprint.php' => [
            'expires' => 'permanent',
            'why' => 'the page-blueprint write — the gate sits after the GET branch, the read stays (E4).',
        ],
        'api/blueprints/update.php' => [
            'expires' => 'permanent',
            'why' => 'the collection-blueprint write (_fields.yml) — a structure act.',
        ],
        'api/collections/create.php' => [
            'expires' => 'permanent',
            'why' => 'collection creation is structure; the CLI make:collection stays the create path (E5).',
        ],
        'api/collections/delete.php' => [
            'expires' => 'permanent',
            'why' => 'collection deletion is a hard delete (measured) — structure, CLI collection:delete archives first.',
        ],
        'api/collections/duplicate.php' => [
            'expires' => 'permanent',
            'why' => 'duplication writes a new collection tree — structure.',
        ],
        'api/collections/update.php' => [
            'expires' => 'permanent',
            'why' => 'collection configuration (_config.yml) is structure.',
        ],
        'api/update/apply.php' => [
            'expires' => 'permanent',
            'why' => 'update mutation; update.enabled stays the operator second switch (E6).',
        ],
        'api/update/schedule.php' => [
            'expires' => 'permanent',
            'why' => 'update mutation (the apply branch) — managed mode refuses the act, not the notice.',
        ],
        'api/update/rollback.php' => [
            'expires' => 'permanent',
            'why' => 'update mutation — structure of the installation itself.',
        ],
        'api/update/download.php' => [
            'expires' => 'permanent',
            'why' => 'update mutation — downloads the release the mutation applies.',
        ],
    ];

    /**
     * The structure-directory reads that stay ungated: the promise is about
     * CHANGING structure, not about hiding it (Decision 0060 E4). An entry
     * that gains the gate or vanishes goes stale and fails — the list only
     * shrinks.
     *
     * @var array<string, array{expires: string, why: string}>
     */
    private const MANAGED_READS = [
        'api/blueprints/docs.php' => ['expires' => 'permanent', 'why' => 'blueprint documentation read.'],
        'api/blueprints/index.php' => ['expires' => 'permanent', 'why' => 'blueprint overview read.'],
        'api/blueprints/show.php' => ['expires' => 'permanent', 'why' => 'collection-blueprint read.'],
        'api/collections/index.php' => ['expires' => 'permanent', 'why' => 'collection list read.'],
        'api/collections/show.php' => ['expires' => 'permanent', 'why' => 'collection read.'],
        'api/update/check.php' => ['expires' => 'permanent', 'why' => 'an update notice is not an act (E6).'],
        'api/update/info.php' => ['expires' => 'permanent', 'why' => 'an update notice is not an act (E6).'],
        'api/update/log.php' => ['expires' => 'permanent', 'why' => 'an update notice is not an act (E6).'],
    ];

    /** The directories whose files are structure surfaces (rule 4's scope). */
    private const MANAGED_STRUCTURE_DIRS = ['api/blueprints/', 'api/collections/', 'api/update/'];

    /** Structure surfaces outside those directories. */
    private const MANAGED_STRUCTURE_FILES = ['api/pages/blueprint.php'];

    // ==================================================================
    // Infrastructure
    // ==================================================================

    private static function repoRoot(): string
    {
        return dirname(__DIR__, 2);
    }

    /**
     * Every tracked PHP file under api/, exactly as CI sees them.
     *
     * @return list<string> repo-relative paths
     */
    private static function endpointFiles(): array
    {
        $out = [];
        $exit = 0;
        exec(
            'git -C ' . escapeshellarg(self::repoRoot()) . ' ls-files -- '
                . escapeshellarg(self::BOOTSTRAP) . ' '
                . escapeshellarg('api/*') . ' 2>/dev/null',
            $out,
            $exit
        );
        if ($exit !== 0) {
            self::fail('git cannot list tracked PHP files under api/');
        }

        $files = array_values(array_filter(
            array_map('trim', $out),
            static fn (string $p): bool => str_ends_with($p, '.php')
        ));
        sort($files);

        return $files;
    }

    /**
     * Read one tracked endpoint file.
     *
     * @return array<string, mixed> the scan result of its source
     */
    private static function scanFile(string $file): array
    {
        $path = self::repoRoot() . '/' . $file;
        if (!is_file($path)) {
            self::fail($file . ' is tracked but missing from the working tree');
        }

        $flags = self::scanSource((string)file_get_contents($path));
        $flags['asks'] = self::bootstrapTargets($file, (string)file_get_contents($path));

        return $flags;
    }

    /**
     * The gate scan, extracted so it can be driven with synthetic sources:
     * a green run over the real tree proves nothing about the scanner.
     *
     * @return array{auth: list<string>, csrf: list<string>, managed: list<string>, write: bool}
     */
    private static function scanSource(string $source): array
    {
        $authNames = self::classNames($source, 'Auth');
        $csrfNames = self::classNames($source, 'Csrf');
        $managedNames = self::classNames($source, 'ManagedMode');

        $tokens = self::meaningfulTokens($source);
        $auth = [];
        $csrf = [];
        $managed = [];
        $write = false;
        $n = count($tokens);

        for ($i = 0; $i + 2 < $n; $i++) {
            [$classId, $classText] = $tokens[$i];
            if (!in_array($classId, [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED], true)) {
                continue;
            }
            if ($tokens[$i + 1][0] !== T_DOUBLE_COLON) {
                continue;
            }
            $member = $tokens[$i + 2][1];
            $short = self::lastSegment($classText);

            if (in_array($short, $authNames, true) && !in_array($member, $auth, true)) {
                $auth[] = $member;
            } elseif (in_array($short, $csrfNames, true) && !in_array($member, $csrf, true)) {
                $csrf[] = $member;
            } elseif (in_array($short, $managedNames, true) && !in_array($member, $managed, true)) {
                $managed[] = $member;
            }
        }

        foreach ($tokens as [$id, $text]) {
            if ($id === T_CONSTANT_ENCAPSED_STRING
                && in_array(trim($text, "'\""), self::WRITE_METHODS, true)) {
                $write = true;
                break;
            }
        }

        return ['auth' => $auth, 'csrf' => $csrf, 'managed' => $managed, 'write' => $write];
    }

    /**
     * `Auth` plus every `use … as <alias>` name that stands for it.
     *
     * @return list<string>
     */
    private static function classNames(string $source, string $class): array
    {
        $names = [$class];
        if (preg_match_all(
            '/\buse\s+(?:\\\\?\w+\\\\)*' . $class . '\s+as\s+([A-Za-z_]\w*)\s*;/i',
            $source,
            $m
        )) {
            foreach ($m[1] as $alias) {
                if (!in_array($alias, $names, true)) {
                    $names[] = $alias;
                }
            }
        }

        return $names;
    }

    /**
     * Tokens without whitespace and comments — the level a rename or a moved
     * comment cannot sneak past.
     *
     * @return list<array{0: int, 1: string}>
     */
    private static function meaningfulTokens(string $source): array
    {
        $skip = [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT];
        $out = [];
        foreach (token_get_all($source) as $t) {
            if (is_array($t)) {
                if (in_array($t[0], $skip, true)) {
                    continue;
                }
                $out[] = [$t[0], $t[1]];
            } else {
                $out[] = [0, $t];
            }
        }

        return $out;
    }

    private static function lastSegment(string $name): string
    {
        $parts = explode('\\', $name);

        return (string)end($parts);
    }

    /**
     * What a file asks to include through `__DIR__`, resolved to repo-relative
     * paths WITHOUT touching the disk — a wrong path must be reportable even
     * though nothing exists at it.
     *
     * @return list<string>
     */
    private static function bootstrapTargets(string $file, string $source): array
    {
        $dir = dirname($file) === '.' ? '' : dirname($file);
        $targets = [];
        if (preg_match_all("/__DIR__\s*\.\s*(['\"])([^'\"]*)\\1/", $source, $m)) {
            foreach ($m[2] as $part) {
                $targets[] = self::normalizePath($dir . '/' . ltrim($part, '/'));
            }
        }

        return array_values(array_unique($targets));
    }

    private static function normalizePath(string $path): string
    {
        $out = [];
        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }
            if ($segment === '..') {
                array_pop($out);
                continue;
            }
            $out[] = $segment;
        }

        return implode('/', $out);
    }

    // ==================================================================
    // Violation measurement + allow-list diff
    // ==================================================================

    /** @return list<string> */
    private static function measureBootstrapGaps(): array
    {
        $gaps = [];
        foreach (self::endpointFiles() as $file) {
            if ($file === self::BOOTSTRAP) {
                continue;
            }
            $asks = self::scanFile($file)['asks'];
            if (!in_array(self::BOOTSTRAP, $asks, true)) {
                $gaps[] = $file . ' loads ' . (self::describeAsks($asks)) . ', not api/bootstrap.php';
            }
        }
        sort($gaps);

        return $gaps;
    }

    private static function describeAsks(array $asks): string
    {
        return $asks === [] ? 'no __DIR__ include at all' : implode(' or ', $asks);
    }

    /** @return list<string> */
    private static function measureAuthGaps(): array
    {
        $gaps = [];
        foreach (self::endpointFiles() as $file) {
            $auth = self::scanFile($file)['auth'];
            $gated = array_intersect($auth, self::AUTH_GATE_METHODS);
            if ($gated === []) {
                $gaps[] = $file . ' has no Auth::require* gate (calls: '
                    . ($auth === [] ? 'none' : implode(', ', $auth)) . ')';
            }
        }
        sort($gaps);

        return $gaps;
    }

    /** @return list<string> */
    private static function measureCsrfGaps(): array
    {
        $gaps = [];
        foreach (self::endpointFiles() as $file) {
            $flags = self::scanFile($file);
            $csrf = array_intersect($flags['csrf'], self::CSRF_GATE_METHODS);
            if ($flags['write'] && $csrf === []) {
                $gaps[] = $file . ' names a write method but has no Csrf:: gate (calls: '
                    . ($flags['csrf'] === [] ? 'none' : implode(', ', $flags['csrf'])) . ')';
            }
        }
        sort($gaps);

        return $gaps;
    }

    /** @return list<string> */
    private static function measureManagedGaps(): array
    {
        $gaps = [];
        foreach (self::endpointFiles() as $file) {
            $inStructure = in_array($file, self::MANAGED_STRUCTURE_FILES, true);
            foreach (self::MANAGED_STRUCTURE_DIRS as $dir) {
                if (str_starts_with($file, $dir)) {
                    $inStructure = true;
                    break;
                }
            }
            if (!$inStructure) {
                continue;
            }

            $managed = array_intersect(self::scanFile($file)['managed'], self::MANAGED_GATE_METHODS);
            if ($managed !== []) {
                continue; // Gated — operator surface.
            }

            // Not gated: measured either way, the diff tells the two apart —
            // a file on MANAGED_READS is exempt, and a MANAGED_READS entry
            // that gains the gate or vanishes goes stale (the list only
            // shrinks, exactly as rules 2/3 measure the ungated files).
            $gaps[] = $file . ' is a structure surface with no ManagedMode::requireOff() gate';
        }
        sort($gaps);

        return $gaps;
    }

    /**
     * @param list<string> $measured
     * @param array<string, mixed> $allowed keyed by file, the first word of a violation
     * @return array{unknown: list<string>, stale: list<string>}
     */
    private static function diffViolations(array $measured, array $allowed): array
    {
        $unknown = array_values(array_filter(
            $measured,
            static fn (string $v): bool => !isset($allowed[self::fileOf($v)])
        ));
        $stale = array_values(array_filter(
            array_keys($allowed),
            static fn (string $file): bool => !in_array($file, array_map([self::class, 'fileOf'], $measured), true)
        ));
        sort($unknown);
        sort($stale);

        return ['unknown' => $unknown, 'stale' => $stale];
    }

    /** A violation string is '<file> <what is missing>' — the file is its key. */
    private static function fileOf(string $violation): string
    {
        return explode(' ', $violation, 2)[0];
    }

    /** @return array<string, array{expires: string, why: string}> */
    private static function allowList(string $rule): array
    {
        return $rule === 'auth' ? self::PUBLIC_ENDPOINTS : self::CSRF_EXEMPT;
    }

    // ==================================================================
    // Tests — the four rules
    // ==================================================================

    public function testEveryEndpointLoadsTheApiBootstrap(): void
    {
        $this->assertSame(
            [],
            self::measureBootstrapGaps(),
            "an endpoint file includes something other than api/bootstrap.php — the bootstrap is where\n"
                . "the session starts and the class aliases come from, so an endpoint that loads the wrong\n"
                . "path has no gate no matter how it spells Auth:: and Csrf::. No allow-list: there is no\n"
                . "legitimate endpoint that does not load it."
        );
    }

    public function testEveryEndpointCarriesAnAuthGateOrIsAPublicEntryPoint(): void
    {
        $diff = self::diffViolations(self::measureAuthGaps(), self::PUBLIC_ENDPOINTS);

        $this->assertSame(
            [],
            $diff['unknown'],
            "endpoints without an Auth::require* gate and outside PUBLIC_ENDPOINTS — a fifth public\n"
                . "endpoint is a decision, not a side effect of writing a route:\n  "
                . implode("\n  ", $diff['unknown'])
        );
    }

    public function testEveryMutatingEndpointCarriesACsrfGate(): void
    {
        $diff = self::diffViolations(self::measureCsrfGaps(), self::CSRF_EXEMPT);

        $this->assertSame(
            [],
            $diff['unknown'],
            "mutating endpoints without a Csrf:: gate and outside CSRF_EXEMPT — every api/ file is the\n"
                . "unit of routing, so it is also the unit that must refuse a cross-site request:\n  "
                . implode("\n  ", $diff['unknown'])
        );
    }

    public function testEveryStructureEndpointIsGatedOrANamedRead(): void
    {
        $diff = self::diffViolations(self::measureManagedGaps(), self::MANAGED_READS);

        $this->assertSame(
            [],
            $diff['unknown'],
            "structure surfaces without ManagedMode::requireOff() and outside MANAGED_READS — Decision 0060's\n"
                . "promise is about every structure act; a new endpoint that changes structure or updates the\n"
                . "installation joins MANAGED_GATED (and the gate), a read joins MANAGED_READS with a reason:\n  "
                . implode("\n  ", $diff['unknown'])
        );
        $this->assertSame(
            [],
            $diff['stale'],
            "MANAGED_READS entries that no longer measure as ungated reads — the list only shrinks: a read\n"
                . "that gained the gate, or a file that vanished, corrects the list in the same PR:\n  "
                . implode("\n  ", $diff['stale'])
        );
    }

    public function testThePinnedOperatorSurfaceCarriesTheManagedGate(): void
    {
        // The pinned list is the review record: a listed file that loses
        // ManagedMode::requireOff() fails here, and a listed file that is no
        // longer tracked fails through scanFile().
        $ungated = [];
        foreach (array_keys(self::MANAGED_GATED) as $file) {
            $managed = array_intersect(self::scanFile($file)['managed'], self::MANAGED_GATE_METHODS);
            if ($managed === []) {
                $ungated[] = $file;
            }
        }

        $this->assertSame(
            [],
            $ungated,
            "MANAGED_GATED entries without ManagedMode::requireOff() — the mode is not a role, the gate\n"
                . "refuses admin too; restoring the check is the only repair:\n  "
                . implode("\n  ", $ungated)
        );
    }

    // ==================================================================
    // Tests — the scanner itself
    // ==================================================================

    public function testTheScannerSeesAGateMethodNameThatIsAKeyword(): void
    {
        // `require` is a reserved word: PHP tokenizes Csrf::require() as
        // T_REQUIRE, not T_STRING. A scanner matching T_STRING members only
        // would report this whole tree as ungated — a false CLEAN is worse than
        // a false red, so the trap is pinned here and not in a comment.
        $flags = self::scanSource("<?php\nAuth::require();\nCsrf::require();\nif (\$r->method() === 'POST') {}\n");

        $this->assertSame(['require'], $flags['auth'], 'Auth::require() was not seen — reserved-word token');
        $this->assertSame(['require'], $flags['csrf'], 'Csrf::require() was not seen — reserved-word token');
        $this->assertTrue($flags['write'], "'POST' literal did not classify the file as mutating");
    }

    public function testTheScannerSeesTheManagedGateAcrossSpellings(): void
    {
        // Rule 4's detection rides the same token scan as rules 2/3: the
        // short name, the fully qualified name and a `use … as` alias are
        // all the gate; a ManagedMode call that is not requireOff is not.
        $flags = self::scanSource("<?php\nuse gestalt\\ManagedMode as M;\nManagedMode::requireOff();\nM::requireOff();\n\\gestalt\\ManagedMode::requireOff();\nManagedMode::enabled();\n");

        $this->assertSame(
            ['requireOff', 'enabled'],
            $flags['managed'],
            'the managed-gate scan mis-read the call spellings'
        );
    }

    /** @return array<string, array{0: string, 1: list<string>}> */
    public static function gateSpellings(): array
    {
        return [
            'permission gate' => ["<?php\nAuth::requirePermission('entry.edit');\n", ['requirePermission']],
            'fully qualified' => ["<?php\n\\gestalt\\Auth::requireRole('admin');\n", ['requireRole']],
            'use alias' => ["<?php\nuse gestalt\\Auth as A;\nA::require();\n", ['require']],
            'not a gate' => ["<?php\nAuth::user();\n", ['user']],
        ];
    }

    /** @param list<string> $expected */
    #[DataProvider('gateSpellings')]
    public function testTheScannerRecordsTheAuthCallAcrossSpellings(string $source, array $expected): void
    {
        $this->assertSame(
            $expected,
            self::scanSource($source)['auth'],
            'the scanner mis-read the auth call in this spelling: ' . trim(str_replace("\n", ' ', $source)),
        );
    }

    public function testTheBootstrapRuleResolvesTheSpellingNotTheString(): void
    {
        // api/ files include the bootstrap three different ways (measured
        // 2026-12-07): '/bootstrap.php', '/../bootstrap.php' and
        // '/../api/bootstrap.php'. All three resolve to the same file and all
        // three must pass; the rule is about the target, not the wording.
        $asks = self::bootstrapTargets('api/nested/deep/show.php', "<?php\nrequire_once __DIR__ . '/../bootstrap.php';\n");
        $this->assertSame(['api/nested/bootstrap.php'], $asks, 'a ../../-deep file asks for its parent directory');

        $asks = self::bootstrapTargets('api/show.php', "<?php\nrequire_once __DIR__ . '/bootstrap.php';\n");
        $this->assertSame(['api/bootstrap.php'], $asks);

        $asks = self::bootstrapTargets('api/update/schedule.php', "<?php\nrequire_once __DIR__ . '/../../bootstrap.php';\n");
        $this->assertSame(['bootstrap.php'], $asks, 'the two-level path must surface as the root, not silently match');
    }

    public function testTheMutatingSetIsNotVacuous(): void
    {
        // A scanner that classified nothing would pass rule 3 for free. The
        // count and a named member keep the rule honest.
        $mutating = [];
        foreach (self::endpointFiles() as $file) {
            if (self::scanFile($file)['write']) {
                $mutating[] = $file;
            }
        }

        $this->assertContains('api/collections/create.php', $mutating, 'a known mutating endpoint is not classified');
        $this->assertGreaterThanOrEqual(40, count($mutating), 'fewer than 40 mutating endpoints — the scanner broke');
    }

    public function testTheDeclaredClassificationGapIsStillTheMeasuredOne(): void
    {
        foreach (self::DECLARED_CLASSIFICATION_GAP as $file => $entry) {
            $this->assertNotSame('', $entry['why'], $file . ' declares no reason for the gap');
            $flags = self::scanFile($file);
            $this->assertFalse($flags['write'], $file . ' is now classified mutating — the declared gap entry must go');
            $this->assertNotEmpty(
                array_intersect($flags['csrf'], self::CSRF_GATE_METHODS),
                $file . ' no longer carries a Csrf gate at all — the declared gap was about a conditional one'
            );
        }
    }

    // ==================================================================
    // Tests — the allow-list machinery
    // ==================================================================

    public function testTheAllowListsCarryNoFixedEntry(): void
    {
        foreach (['auth' => self::PUBLIC_ENDPOINTS, 'csrf' => self::CSRF_EXEMPT] as $rule => $list) {
            $measured = $rule === 'auth' ? self::measureAuthGaps() : self::measureCsrfGaps();
            $diff = self::diffViolations($measured, $list);
            $this->assertSame(
                [],
                $diff['stale'],
                "allow-list entries for a file that is no longer violating the {$rule} rule — the exemption\n"
                    . 'expired and nobody noticed, which is how "temporary" becomes permanent:\n  '
                    . implode("\n  ", $diff['stale'])
            );
        }
    }

    public function testAllowListEntriesNameTheirReasonAndExpiry(): void
    {
        foreach (['auth' => self::PUBLIC_ENDPOINTS, 'csrf' => self::CSRF_EXEMPT] as $rule => $list) {
            foreach ($list as $file => $entry) {
                $this->assertArrayHasKey('why', $entry, "{$rule} allow-list['{$file}'] must say why");
                $this->assertNotSame('', $entry['why'], "{$rule} allow-list['{$file}'] carries an empty reason");
                $this->assertArrayHasKey('expires', $entry, "{$rule} allow-list['{$file}'] must state its expiry");

                if ($entry['expires'] === 'permanent') {
                    continue;
                }
                // Task boards are no longer part of this tree, so a stated expiry
                // can no longer be proven against a board row; the self-contained
                // ratchet keeps the "expiry is not a fiction" intent — a non-permanent
                // expiry is a concrete date, checkable without any board.
                $this->assertMatchesRegularExpression(
                    '/^\d{4}-\d{2}-\d{2}$/',
                    (string) $entry['expires'],
                    "{$rule} allow-list['{$file}'] expiry must be 'permanent' or a YYYY-MM-DD date, got '{$entry['expires']}'"
                );
            }
        }
    }

    public function testTheAllowListDiffBitesInBothDirections(): void
    {
        // Both lists are measured non-empty, but the machinery is proven with
        // synthetic data so a green run never rests on the real tree alone.
        $allowed = ['api/known.php' => ['expires' => 'permanent', 'why' => 'synthetic']];
        $diff = self::diffViolations(
            ['api/known.php has no Auth::require* gate (calls: none)', 'api/new.php has no Auth::require* gate (calls: none)'],
            $allowed
        );
        $this->assertSame(
            ['api/new.php has no Auth::require* gate (calls: none)'],
            $diff['unknown'],
            'a violation outside the allow-list slipped through the diff'
        );

        $diff = self::diffViolations([], $allowed);
        $this->assertSame(
            ['api/known.php'],
            $diff['stale'],
            'an allow-list entry with no matching violation was not reported as stale'
        );
    }

    public function testADeliberateOmissionFailsTheGateNamingItsFile(): void
    {
        // The board's DoD, proven in the scanner: take a real mutating endpoint,
        // drop its Csrf::require() line, and the violation must name the file.
        $file = 'api/collections/update.php';
        $path = self::repoRoot() . '/' . $file;
        $source = (string)file_get_contents($path);
        $stripped = preg_replace('/^\s*Csrf::require\(\);\s*$\n/m', '', $source, 1);
        $this->assertNotSame($source, $stripped, $file . ' no longer carries a bare Csrf::require() line');

        $flags = self::scanSource($stripped);
        $violations = self::csrfViolationsFor($file, $flags);
        $this->assertSame(
            [$file . ' names a write method but has no Csrf:: gate (calls: none)'],
            $violations,
            'removing the CSRF gate did not produce a violation naming ' . $file
        );
    }

    /**
     * The CSRF violation key for one scanned file, extracted for the omission
     * proof (the measured set is built by `measureCsrfGaps`).
     *
     * @param array{auth: list<string>, csrf: list<string>, write: bool} $flags
     * @return list<string>
     */
    private static function csrfViolationsFor(string $file, array $flags): array
    {
        if ($file === self::BOOTSTRAP) {
            return [];
        }
        if (!$flags['write'] || array_intersect($flags['csrf'], self::CSRF_GATE_METHODS) !== []) {
            return [];
        }

        return [$file . ' names a write method but has no Csrf:: gate (calls: '
            . ($flags['csrf'] === [] ? 'none' : implode(', ', $flags['csrf'])) . ')'];
    }
}
