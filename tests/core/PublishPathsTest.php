<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use PHPUnit\Framework\TestCase;

/**
 * Guards the boundary between what is public and what stays in the private
 * repository — the one list that decides it, bin/publish-paths.txt.
 *
 * Why this test exists: cms.gestalt is published to a public source repository
 * (github.com) while its development continues in a private one (Gitea). The
 * boundary is an ALLOWLIST, because a denylist cannot work here — measured
 * 2026-11-30 against this repository's own history: 150 distinct top-level paths
 * have existed, among them a 40 MB editor tool cache, another CMS's complete source
 * tree under a proprietary licence, a customer's photography under an area that is
 * otherwise released (~20 MB), real user media under uploads/, and end-to-end test
 * traces that record panel network traffic. Nobody keeps that list current. The
 * allowlist never has to know what the past contained.
 *
 * Two tools read the same list, and that is the second invariant: bin/build-release.sh
 * (the install ZIP) and bin/publish-github.sh (the public repository). Decision
 * 0025 already named what two hand-maintained lists do — they drift, and one of
 * them ships a credential.
 *
 * As in ReleaseArtifactTest, every guard is asserted in both directions: a check
 * that only looks for forbidden paths passes happily on an empty public set.
 */
class PublishPathsTest extends TestCase
{
    private static string $repoRoot;
    private static string $pathsFile;

    /** @var array{release: list<string>, public: list<string>, exclude: list<string>} */
    private static array $scopes;

    public static function setUpBeforeClass(): void
    {
        self::$repoRoot = dirname(__DIR__, 2);
        self::$pathsFile = self::$repoRoot . '/bin/publish-paths.txt';

        if (!is_file(self::$pathsFile)) {
            self::markTestSkipped('bin/publish-paths.txt is missing — the public boundary is undefined');
        }

        self::$scopes = self::parsePathsFile();
    }

    /**
     * Every line carries a known scope, and no path is named twice.
     *
     * An unknown scope would be silently ignored by a `case` in the readers,
     * turning a path someone meant to publish into a private one — a defect whose
     * only symptom is a missing file in a repository nobody can diff against.
     *
     * @return array{release: list<string>, public: list<string>, exclude: list<string>}
     */
    private static function parsePathsFile(): array
    {
        $scopes = ['release' => [], 'public' => [], 'exclude' => []];
        $seen = [];

        foreach (file(self::$pathsFile, FILE_IGNORE_NEW_LINES) as $number => $line) {
            if (preg_match('/^\s*(#|$)/', $line) === 1) {
                continue;
            }

            $fields = preg_split('/\s+/', trim($line));
            if (count($fields) !== 2) {
                self::fail(sprintf(
                    'bin/publish-paths.txt line %d must be "<scope> <path>", got: %s',
                    $number + 1,
                    $line
                ));
            }

            [$scope, $path] = $fields;
            $key = $scope === '-' ? 'exclude' : $scope;
            if (!isset($scopes[$key])) {
                self::fail(sprintf(
                    'bin/publish-paths.txt line %d has unknown scope "%s" — known: release, public, -',
                    $number + 1,
                    $scope
                ));
            }

            if (isset($seen[$scope . "\0" . $path])) {
                self::fail(sprintf('bin/publish-paths.txt names "%s %s" more than once', $scope, $path));
            }
            $seen[$scope . "\0" . $path] = true;
            $scopes[$key][] = $path;
        }

        if ($scopes['release'] === []) {
            self::fail('bin/publish-paths.txt names no release path — the ZIP would be empty');
        }

        return $scopes;
    }

    /**
     * Tracked paths of a scope set, resolved exactly the way both tools resolve it.
     *
     * @param list<string> $includes
     * @param list<string> $excludes
     * @return list<string>
     */
    private static function trackedUnder(array $includes, array $excludes): array
    {
        $spec = '';
        foreach ($includes as $path) {
            $spec .= ' ' . escapeshellarg($path);
        }
        foreach ($excludes as $path) {
            $spec .= ' ' . escapeshellarg(':(exclude)' . $path);
        }

        $out = [];
        $exit = 0;
        exec('git -C ' . escapeshellarg(self::$repoRoot) . ' ls-files --' . $spec . ' 2>/dev/null', $out, $exit);
        if ($exit !== 0) {
            self::fail('git cannot list the tracked paths of ' . self::$repoRoot);
        }

        return array_values(array_filter(array_map('trim', $out), static fn (string $p): bool => $p !== ''));
    }

    /** @return list<string> every path the public source repository would carry */
    private static function publicSet(): array
    {
        return self::trackedUnder(
            array_merge(self::$scopes['release'], self::$scopes['public']),
            self::$scopes['exclude']
        );
    }

    /**
     * The private areas appear in no scope line, and no tracked file of theirs
     * reaches the public set.
     *
     * Both halves matter. A scope line naming `.agents` is a mistake someone can
     * type; a private file slipping in under a broader area (a `site/` line would
     * have carried site/assets and site/config.php) is a mistake someone cannot
     * see in the list at all.
     */
    public function testThePrivateAreasStayOutOfThePublicSet(): void
    {
        $private = [
            '.agents' => 'task boards, audits, decisions — internal process',
            'design' => 'the Figcraft design source and measurement dumps',
            'bin' => 'release signing, backups, maintenance scripts',
            'AGENTS.md' => 'internal agent instructions, dev hosts, worktree mechanics',
            'SYSTEM.md' => 'internal workflow and credential handling notes',
            'RELEASE_PLAN.md' => 'internal release scope notes',
            'wt-pilot.json' => 'this machine\'s worktree layout',
            'penpot-sync.config.json' => 'design-tool session configuration',
            '.gitea' => 'the private forge\'s CI definitions',
            '.github/hooks' => 'this machine\'s editor hooks',
            '.backups' => 'backups',
        ];

        foreach ($private as $area => $why) {
            foreach (self::$scopes as $scope => $paths) {
                if (in_array($area, $paths, true) || in_array(rtrim($area, '/') . '/', $paths, true)) {
                    $this->fail(sprintf('the private area "%s" (%s) is named in scope "%s"', $area, $why, $scope));
                }
            }
        }

        $leaked = [];
        foreach (self::publicSet() as $path) {
            foreach (array_keys($private) as $area) {
                if ($path === $area || str_starts_with($path, rtrim($area, '/') . '/')) {
                    $leaked[] = $path;
                }
            }
        }

        $this->assertSame([], $leaked, "private files in the public set:\n  " . implode("\n  ", $leaked));
    }

    /**
     * Instance state, host media and test traces must not be public — including
     * under an area that is public, which is what the subtraction lines are for.
     */
    public function testThePublicSetCarriesNoInstanceStateOrHostMedia(): void
    {
        $forbidden = [
            '@(^|/)\.env$@' => 'environment overrides including passwords',
            '@(^|/)site/config\.php$@' => 'the live site config with the panel users',
            '@(^|/)extensions/\.settings\.json$@' => 'extension activation state of this host',
            '@(^|/)extensions/[^/]+/runtime/@' => "extension runtime config (holds this host's gate credential)",
            '@(^|/)content/api_tokens\.json$@' => 'issued API token hashes',
            '@(^|/)core/cache/rate_limits/@' => "this host's rate-limit state",
            '@(^|/)vendor/@' => 'dependencies come from composer install',
            '@(^|/)node_modules/@' => 'dependencies come from npm ci',
            // not secrets, but not public goods either: traces record panel
            // network traffic (session cookies), and the studio photography is a
            // customer's work, not the CMS's
            '@(^|/)\.e2e-artifacts/@' => 'Playwright trace: screenshots and network traffic',
            '@(^|/)playwright-report/@' => 'Playwright report',
            '@(^|/)site/assets/@' => 'the agency frontpage\'s customer photography',
            '@(^|/)uploads/(?!\.htaccess$)@' => "this host's uploaded media",
        ];

        $offenders = [];
        foreach (self::publicSet() as $path) {
            foreach ($forbidden as $pattern => $why) {
                if (preg_match($pattern, $path) === 1) {
                    $offenders[] = sprintf('%s — %s', $path, $why);
                }
            }
        }

        $this->assertSame([], $offenders, "the public set would carry:\n  " . implode("\n  ", $offenders));
    }

    /**
     * The public set is the software *and* the means to check it.
     *
     * The reason tests/ and ci/ are public is not decoration: a public source
     * repository whose suite cannot be run is a brochure. The release set is
     * checked the same way, and ReleaseArtifactTest already proves the ZIP boots.
     */
    public function testThePublicSetCarriesTheSoftwareAndTheMeansToCheckIt(): void
    {
        $public = self::publicSet();
        $required = [
            'index.php',
            'core/autoloader.php',
            'panel/index.php',
            'site/config.example.php',
            'README.md',
            'LICENSE',
            'composer.json',
            'phpunit.xml.dist',
            'jest.config.js',
            'tests/core/ReleaseArtifactTest.php',
            'tests/e2e/playwright.config.js',
        ];

        $missing = array_values(array_filter($required, static fn (string $p): bool => !in_array($p, $public, true)));

        $this->assertSame([], $missing, 'a public repository missing these cannot be installed or verified: '
            . implode(', ', $missing));

        foreach (['tests/', 'ci/', '.github/workflows/'] as $area) {
            $count = count(array_filter($public, static fn (string $p): bool => str_starts_with($p, $area)));
            $this->assertGreaterThan(0, $count, "the public set carries no path under {$area}");
        }
    }

    /**
     * `--list` answers with the same set this test computes — two independent
     * implementations of the prefix rule (the shell's is_allowed/is_subtracted
     * and the filter here), compared rather than both trusted.
     *
     * Why it matters: --list exists so a human can review a publish without
     * building one. A boundary tool whose answer differs from the answer the
     * build enforces is worse than no tool — the review would certify a set the
     * gate never used. Resolved against HEAD, so an uncommitted working tree
     * cannot make the comparison lie.
     */
    public function testTheListModeAnswersTheSameSetAsThisTest(): void
    {
        $script = self::$repoRoot . '/bin/publish-github.sh';
        $this->assertFileExists($script);

        $out = [];
        $exit = 0;
        exec('bash ' . escapeshellarg($script) . ' --list HEAD 2>/dev/null', $out, $exit);
        $this->assertSame(0, $exit, 'bin/publish-github.sh --list HEAD failed');

        $listed = array_values(array_filter(array_map('trim', $out), static fn (string $p): bool => $p !== ''));

        // The same tree, filtered by the same rule, implemented here in PHP.
        $atHead = [];
        exec('git -C ' . escapeshellarg(self::$repoRoot) . ' ls-tree -r --name-only HEAD 2>/dev/null', $atHead);
        $expected = [];
        foreach ($atHead as $path) {
            $path = trim($path);
            if ($path === '') {
                continue;
            }
            if (!self::covered($path, array_merge(self::$scopes['release'], self::$scopes['public']))
                || self::covered($path, self::$scopes['exclude'])) {
                continue;
            }
            $expected[] = $path;
        }

        sort($listed);
        sort($expected);
        $this->assertNotSame([], $expected, 'the list resolves to no path at HEAD');
        $this->assertSame($expected, $listed, sprintf(
            '--list carries %d paths, the guard computes %d — the review tool and the'
            . ' build must answer with one set',
            count($listed),
            count($expected)
        ));
    }

    /**
     * The prefix rule, stated once: a directory line covers everything under it,
     * which is what both shipped readers do with a bare path.
     *
     * @param list<string> $areas
     */
    private static function covered(string $path, array $areas): bool
    {
        foreach ($areas as $area) {
            if ($path === $area || str_starts_with($path, rtrim($area, '/') . '/')) {
                return true;
            }
        }

        return false;
    }

    /**
     * One list, two readers — the invariant Decision 0025 established for the ZIP
     * extended to the published repository.
     */
    public function testBothReadersReadTheOneList(): void
    {
        foreach (['bin/build-release.sh', 'bin/publish-github.sh'] as $tool) {
            $file = self::$repoRoot . '/' . $tool;
            $this->assertFileExists($file, "{$tool} is missing — nothing reads the public boundary");
            $this->assertStringContainsString(
                'publish-paths.txt',
                (string) file_get_contents($file),
                "{$tool} must read bin/publish-paths.txt instead of carrying its own list"
            );
        }

        // A second list would drift, and the drift of one of them was measured to
        // be a credential in a public download (Decision 0025).
        $build = (string) file_get_contents(self::$repoRoot . '/bin/build-release.sh');
        $this->assertDoesNotMatchRegularExpression(
            '/INCLUDE=\(\s*\n\s*\w/',
            $build,
            'bin/build-release.sh carries an inline include list next to bin/publish-paths.txt'
        );
    }
}
