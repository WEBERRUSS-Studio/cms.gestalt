<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use PHPUnit\Framework\TestCase;

/**
 * Guards the one list that decides what goes into the install ZIP —
 * bin/publish-paths.txt — and the tree side of that decision.
 *
 * Why this test exists: two release defects came from the build asking the
 * filesystem instead of a decided list (a build host's gate credential in a
 * public download; an install that booted and showed nothing). The list is an
 * ALLOWLIST because a denylist cannot work here — measured 2026-11-30 against
 * this repository's own history: 150 distinct top-level paths have existed,
 * among them a 40 MB editor tool cache, another CMS's complete source tree
 * under a proprietary licence, and a customer's photography.
 *
 * Since the single-public-history cutover (Decision 0048) the file has ONE
 * reader — bin/build-release.sh, the install ZIP. The list still has to name
 * every tracked path, in either scope: a tracked top-level that appears
 * unnamed has had nobody decide whether it belongs in an installation, and
 * the direction that drifts silently is the widening one.
 *
 * As in ReleaseArtifactTest, every guard is asserted in both directions: a
 * check that only looks for forbidden paths passes happily on an empty set.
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
            self::markTestSkipped('bin/publish-paths.txt is missing — the release boundary is undefined');
        }

        self::$scopes = self::parsePathsFile();
    }

    /**
     * Every line carries a known scope, and no path is named twice.
     *
     * An unknown scope would be silently ignored by a `case` in the reader,
     * turning a path someone meant to release into one that never ships — a
     * defect whose only symptom is a missing file in every install made from
     * the artifact.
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
                    'bin/publish-paths.txt line %d has unknown scope "%s" — scopes are release, public, -',
                    $number + 1,
                    $scope
                ));
            }

            $scopeKey = $scope === '-' ? '-' : $scope;

            if (isset($seen[$path])) {
                self::fail(sprintf(
                    'bin/publish-paths.txt names %s twice (%s and %s) — one decision per path',
                    $path,
                    $seen[$path],
                    $scopeKey
                ));
            }

            $seen[$path] = $scopeKey;
            $scopes[$key][] = $path;
        }

        if ($scopes['release'] === []) {
            self::fail('bin/publish-paths.txt names no release path — there is nothing to build.');
        }

        return $scopes;
    }

    /** @return list<string> tracked paths matching the pathspecs, empty-safe */
    private static function trackedUnder(array $pathspecs): array
    {
        if ($pathspecs === []) {
            return [];
        }

        $args = array_map('escapeshellarg', $pathspecs);
        $out = [];
        exec('git -C ' . escapeshellarg(self::$repoRoot) . ' ls-files -- ' . implode(' ', $args) . ' 2>/dev/null', $out);

        return $out;
    }

    public function testEveryNamedReleasePathIsTracked(): void
    {
        // A directory line that matches nothing is a typo — and a release that
        // quietly stops carrying an area is the defect class this whole file
        // exists to prevent (site/components once rendered nothing, exit 0).
        $empty = [];

        foreach (self::$scopes['release'] as $path) {
            if (self::trackedUnder([$path]) === []) {
                $empty[] = $path;
            }
        }

        $this->assertSame([], $empty, 'a release path names no tracked file — a typo here is an install that boots and shows nothing');
    }

    public function testEveryTrackedPathIsNamedByAScope(): void
    {
        $named = array_merge(self::$scopes['release'], self::$scopes['public'], self::$scopes['exclude']);
        $all = self::trackedUnder(['.']);

        // Prefix match on the named pathspecs: a tracked file is covered when
        // it is the path itself or sits under a named directory. (Git could
        // resolve the pathspecs, but exclude-only specs answer empty — the
        // plain prefix rule is the same decision, stated.)
        $unnamed = array_values(array_filter(
            $all,
            static function (string $file) use ($named): bool {
                foreach ($named as $path) {
                    if ($file === $path || str_starts_with($file, rtrim($path, '/') . '/')) {
                        return false;
                    }
                }

                return true;
            }
        ));

        $this->assertSame(
            [],
            $unnamed,
            'tracked paths named by no scope in bin/publish-paths.txt — every new top-level path needs a decision'
        );
    }

    public function testReleasedAreasExcludeNoUntrackedOrAbsentPath(): void
    {
        // An exclude line for a path that is not tracked is dead weight that
        // reads like a live guard — the subtraction list rots exactly like the
        // denylist this design replaced, so it is pinned here.
        $dead = [];

        foreach (self::$scopes['exclude'] as $path) {
            if (self::trackedUnder([$path]) === []) {
                $dead[] = $path;
            }
        }

        $this->assertSame([], $dead, 'an exclude line names no tracked file — delete it, a dead guard reads as a live one');
    }

    public function testTheBuildReadsTheOneList(): void
    {
        // The single reader (Decision 0048) must actually read this file;
        // a build with its own hardcoded include list is Decision 0025's
        // drift story again.
        $build = (string) file_get_contents(self::$repoRoot . '/bin/build-release.sh');

        $this->assertStringContainsString('publish-paths.txt', $build);
    }

    public function testTheReleaseSetCarriesNoInstanceState(): void
    {
        // In the LIST, not only in the build guard: a live site config or a
        // committed gate credential named as a release path is the defect that
        // shipped a public password hash (measured 2026-11-26).
        $instancePatterns = [
            '#^site/config\.php$#',
            '#(^|/)runtime/#',
            '#(^|/)\.settings\.json$#',
            '#\.env$#',
            '#(^|/)api_tokens\.json$#',
            '#(^|/)\.backups/#',
            '#\.(key|pem)$#',
        ];

        $files = self::trackedUnder(self::$scopes['release']);
        $offenders = [];

        foreach ($files as $path) {
            foreach ($instancePatterns as $pattern) {
                if (preg_match($pattern, $path) === 1) {
                    $offenders[] = $path;
                    break;
                }
            }
        }

        $this->assertSame([], $offenders, 'the release scope would carry instance state: ' . implode(', ', $offenders));
    }

    public function testThePublicSetCarriesNoInstanceStateOrHostMedia(): void
    {
        $files = self::trackedUnder(self::$scopes['public']);
        $offenders = [];

        // A real uploads/ tree under a public docs area was once measured in
        // this repository's history; docs/examples keeps its worked-example
        // media under an "example" path, so the rule here is the host-shape
        // one: an uploads directory inside the public set must be example
        // fixture, never this host's media at the release shape.
        foreach ($files as $path) {
            if (preg_match('#(^|/)uploads/(?!.*example)#', $path) === 1
                && !str_contains($path, 'docs/examples/')) {
                $offenders[] = $path . ' — this host\'s uploaded media';
            }

            foreach (['#\.env$#', '#(^|/)\.backups/#', '#(^|/)runtime/#'] as $pattern) {
                if (preg_match($pattern, $path) === 1) {
                    $offenders[] = $path . ' — instance state';
                }
            }
        }

        $this->assertSame([], $offenders, 'the public set would carry: ' . implode(', ', $offenders));
    }
}
