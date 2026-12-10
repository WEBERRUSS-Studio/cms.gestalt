<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use PHPUnit\Framework\TestCase;

/**
 * ARCH-01 — the static-analysis gate (PHPStan).
 *
 * The architecture is enforced by tests, not by the type system; the
 * ContentProvider docblock records the consequence in its own words — a
 * provider returning a non-conforming object is not a load-time error but a
 * runtime Call to undefined method at the seam. This test is the gate's
 * presence inside the suite: it runs the analyser (config + baseline), and
 * it proves the analyser bites with the row's own example — a broken
 * provider contract in a scratch fixture must fail the run.
 *
 * The ratchet is phpstan's own baseline semantics, measured before trust:
 * a new error is not in the baseline and fails the run (exit 1); a baseline
 * entry whose error is gone fails the run too ("was not matched in reported
 * errors", exit 1) — so every fix must remove its line, and the baseline
 * only ever shrinks. What the baseline does NOT ratchet: a second instance
 * of an error already listed at the same path (matching is identifier +
 * message + path, count is metadata) — recorded as the known boundary;
 * tightening it means counting raw output per entry, a follow-up if the
 * debt ever demands it.
 *
 * Skip shape (QUALITY-09's): the ci-php image bakes vendor/ at build time,
 * so on a runner whose image predates composer.lock there is no phpstan —
 * the test says so and skips instead of pretending. The CI job carries the
 * same posture; the image rebuild is the operator act the lock change
 * needs anyway.
 */
final class StaticAnalysisGateTest extends TestCase
{
    private const PHPSTAN = BASE_PATH . '/vendor/bin/phpstan';

    public function testTheConfigCarriesTheBaseline(): void
    {
        $neon = file_get_contents(BASE_PATH . '/phpstan.neon.dist');
        $this->assertIsString($neon, 'phpstan.neon.dist must exist');
        $this->assertStringContainsString(
            'phpstan-baseline.neon',
            $neon,
            'the config must include the baseline — without it every listed error fails the run'
        );
        $this->assertFileExists(BASE_PATH . '/phpstan-baseline.neon');
    }

    public function testTheApiSurfaceIsInsideTheAnalysedPaths(): void
    {
        // ARCH-11/Decision 0038 kept `api/` out of the analysis because the
        // endpoints resolve classes through the runtime alias seam, which no
        // static config could see. The seam is declared in exactly one place
        // (api/bootstrap.php), so the analyser can be given that same
        // declaration instead of a copy that drifts.
        $neon = (string) file_get_contents(BASE_PATH . '/phpstan.neon.dist');

        $this->assertMatchesRegularExpression(
            '/paths:\n(?:\s*-\s+\S.*\n)*\s*-\s+api\n/',
            $neon,
            "api/ is the only executable URL surface and it is analysed like everything else —\n"
                . "the endpoints' wire shape is pinned by the Playwright suite, their types by this gate."
        );

        $this->assertStringContainsString(
            'phpstan-api-aliases.php',
            $neon,
            'the alias seam must reach the analyser through the file that reads api/bootstrap.php — a mirrored list would drift'
        );
    }

    public function testTheAnalyserSeesTheSameSeamAsTheBoundaryGate(): void
    {
        // The analyser's seam reader and the boundary gate's seam reader must
        // agree. If the declaration changes shape and one reader stops seeing
        // names, that is a silent loss of analysis — refused here, loudly.
        define('GESTALT_ALIAS_READER_ONLY', true);
        require_once BASE_PATH . '/phpstan-api-aliases.php';

        $forAnalyser = \gestaltPhpstanAliasNames();
        $forGate = CoreBoundaryTest::aliasSeam();
        sort($forAnalyser);

        $this->assertNotSame([], $forAnalyser, 'the analyser-side seam reader found nothing');
        $this->assertSame(
            $forGate,
            $forAnalyser,
            'the analyser and ApiAliasSeamTest disagree about the seam — one of the two readers is blind'
        );
    }

    public function testTheGateRunsCleanOnTheTree(): void
    {
        if (!file_exists(self::PHPSTAN)) {
            $this->markTestSkipped(
                'PHPStan not vendored — the runner image predates composer.lock; '
                . 'rebuild ci/php-ci.Dockerfile (ARCH-01). The gate runs wherever phpstan is present.'
            );
        }

        $result = $this->runPhpstan([]);
        $this->assertSame(
            0,
            $result['exit'],
            "phpstan must pass with the baseline — a new error fails, and a stale baseline entry fails too:\n"
                . $result['output']
        );
    }

    public function testSuppressionRunsThroughTheBaselineNotInlineIgnores(): void
    {
        // Subtask 5's policy, as a gate and not as prose: the baseline is
        // the only suppression mechanism — it is the tracked, shrinking debt
        // list, and every entry says what it suppresses. An inline ignore
        // comment hides the same decision inside the file it suppresses,
        // where no ratchet sees it; the policy refuses it. The needle is
        // built at runtime so this file does not carry the literal it
        // forbids — the slice tripwires caught their own migrations'
        // comments that way, and a guard should not fail on its own
        // documentation.
        $needle = '@phpstan' . '-ignore';
        $offenders = [];
        $dirs = ['core', 'modules', 'extensions', 'api', 'site', 'panel', 'tests'];
        foreach ($dirs as $dir) {
            $it = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator(BASE_PATH . '/' . $dir)
            );
            foreach ($it as $file) {
                if ($file->isDir() || !str_ends_with($file->getFilename(), '.php')) {
                    continue;
                }
                if (str_contains(file_get_contents($file->getPathname()), $needle)) {
                    $offenders[] = $file->getPathname();
                }
            }
        }
        $this->assertSame([], $offenders, 'inline ignores are not the suppression mechanism — the baseline is');
    }

    public function testTheGateIsNotVacuousABrokenProviderContractFailsIt(): void
    {
        if (!file_exists(self::PHPSTAN)) {
            $this->markTestSkipped(
                'PHPStan not vendored — the runner image predates composer.lock; '
                . 'rebuild ci/php-ci.Dockerfile (ARCH-01).'
            );
        }

        // The row's own example, as a scratch fixture: a class that answers
        // the interface's name but not its contract — `page()` returns a
        // string where the interface promises a ProviderPage. The defect the
        // docblock names ("a runtime Call to undefined method at the seam")
        // is exactly what the analyser must refuse at analysis time. No fake
        // module under tracked modules/ (the ModuleHookDeclarationTest shape).
        $dir = BASE_PATH . '/tests/tmp/phpstan-nonvacuity-' . uniqid();
        $src = $dir . '/modules/broken-provider/src';
        mkdir($src, 0o777, true);
        file_put_contents(
            $src . '/provider.php',
            <<<'PHP'
                <?php

                declare(strict_types=1);

                namespace gestalt;

                /** A provider that answers the interface's shape but not its contract. */
                class BrokenProvider implements ContentProvider
                {
                    public function site(): object
                    {
                        return new \stdClass();
                    }

                    public function collectionByName(string $name): ?ProviderCollection
                    {
                        return null;
                    }

                    public function hasContentFile(string $directory): bool
                    {
                        return false;
                    }

                    public function page(string $directory, string $slug, ?string $locale): string
                    {
                        return 'not a ProviderPage';
                    }
                }
                PHP
        );

        try {
            $result = $this->runPhpstan([$src . '/provider.php']);
            $this->assertNotSame(
                0,
                $result['exit'],
                "a broken provider contract must fail the analyser:\n" . $result['output']
            );
            $this->assertMatchesRegularExpression(
                '/ProviderPage|ContentProvider|page\(\)/',
                $result['output'],
                'the failure must name the contract it broke'
            );
        } finally {
            foreach (glob($src . '/*') ?: [] as $file) {
                unlink($file);
            }
            rmdir($src);
            rmdir($dir . '/modules/broken-provider');
            rmdir($dir . '/modules');
            rmdir($dir);
        }
    }

    /**
     * @param list<string> $args extra phpstan arguments (an explicit path
     *                           overrides the config's paths)
     * @return array{exit: int, output: string}
     */
    private function runPhpstan(array $args): array
    {
        $cmd = array_merge(
            ['php', self::PHPSTAN, 'analyse', '--no-progress', '--memory-limit=512M'],
            $args
        );
        $output = [];
        $exit = 0;
        exec(implode(' ', array_map('escapeshellarg', $cmd)), $output, $exit);
        return ['exit' => $exit, 'output' => implode("\n", $output)];
    }
}