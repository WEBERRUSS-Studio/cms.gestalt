<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use gestalt\tests\TestCase;

/**
 * The SCA baseline ratchet (SEC-08, assessment F9): `bin/sca-baseline.sh`.
 *
 * F9 measured: the audit gate (bin/security-audit.sh) skips when the runner
 * has no egress, and no CI job scanned advisories at all — one cron line on
 * the operator host was the only scheduled leg. This adds the leg that
 * cannot skip (a dedicated CI job with egress) and the tolerance model
 * that comes with it: a shrink-only baseline under tests/baselines/, where
 * a NEW advisory reddens and a STALE entry reddens too.
 *
 * The fixture tests re-implement nothing: they feed the REAL script canned
 * `composer audit --format=json` / `npm audit --json` shapes, measured on the
 * real tools (Composer: advisories is a MAP package => list of objects with
 * packageName/advisoryId/severity — a flat list with a "package" key is the
 * shape that silently produced composer|?|? lines until the planted-lockfile
 * mutation caught it; npm: vulnerabilities maps a name to an object with
 * severity). Fixtures below carry exactly those shapes, offline hooks.
 * The egress-gated leg audits the real lockfiles when the network allows.
 */
final class ScaBaselineGateTest extends TestCase
{
    private string $dir = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = TESTS_DIR . '/tmp/sec08-sca-' . uniqid();
        mkdir($this->dir, 0777, true);
    }

    protected function tearDown(): void
    {
        $this->removeDir($this->dir);
        parent::tearDown();
    }

    private function scriptPath(): string
    {
        return dirname(__DIR__, 2) . '/bin/sca-baseline.sh';
    }

    /** @return array{exit:int, out:string} */
    private function runScript(string $composerJson, string $npmJson, string $baseline): array
    {
        $cmd = implode(' ', array_map('escapeshellarg', [
            'bash', $this->scriptPath(),
            '--composer-json=' . $composerJson,
            '--npm-json=' . $npmJson,
            '--baseline=' . $baseline,
        ]));
        exec($cmd . ' 2>&1', $lines, $exit);

        return ['exit' => $exit, 'out' => implode("\n", $lines)];
    }

    private function write(string $name, string $contents): string
    {
        $path = $this->dir . '/' . $name;
        file_put_contents($path, $contents);

        return $path;
    }

    private const CLEAN_COMPOSER = '{"advisories":[],"abandoned":[]}';
    private const CLEAN_NPM = '{"vulnerabilities":{}}';

    public function testTheScriptIsRealAndTheBaselineExists(): void
    {
        $script = $this->scriptPath();
        $this->assertFileExists($script);
        $this->assertTrue(is_executable($script), 'runnable as bin/sca-baseline.sh');
        $source = (string) file_get_contents($script);
        $this->assertStringContainsString('set -u', $source);
        $this->assertStringContainsString(
            'composer: high, critical or NO severity',
            $source,
            'the floor is stated where the gate lives (the drift SecurityAuditGateTest warns of)'
        );

        $baseline = dirname(__DIR__, 2) . '/tests/baselines/sca-advisories.txt';
        $this->assertFileExists($baseline, 'the ratchet starts at an empty baseline — nothing tolerated');
    }

    public function testTheBaselineCarriesOnlyGrammarLinesAndNoDuplicates(): void
    {
        $path = dirname(__DIR__, 2) . '/tests/baselines/sca-advisories.txt';
        $this->assertStringContainsString('composer|<package>|<advisoryId>|<severity>',
            (string) file_get_contents($path),
            'the grammar is documented where the entries live');
        $lines = file($path, FILE_IGNORE_NEW_LINES) ?: [];
        $entries = [];
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            $this->assertMatchesRegularExpression(
                '/^(composer\|[^\|]+\|[^\|]+\|[^\|]+|npm\|[^\|]+\|(high|critical))$/',
                $line,
                'every baseline entry names the ecosystem, the package and the severity (a bare name would age silently)'
            );
            $this->assertNotContains($line, $entries, 'duplicate baseline entries hide a shrink');
            $entries[] = $line;
        }
    }

    public function testNothingAdvisoryPassesAnEmptyBaseline(): void
    {
        $r = $this->runScript(
            $this->write('composer.json', self::CLEAN_COMPOSER),
            $this->write('npm.json', self::CLEAN_NPM),
            $this->write('baseline.txt', "# empty: nothing tolerated\n")
        );
        $this->assertSame(0, $r['exit'], $r['out']);
        $this->assertStringContainsString('0 blocking', $r['out'], 'the vacuity guard: the count is printed');
    }

    public function testANewHighAdvisoryRedsNamingIt(): void
    {
        // The planted-dependency proof, kept deterministic: a phpunit advisory
        // line with a real-shaped PKSA id, high severity, no baseline entry.
        $composer = $this->write('composer.json', json_encode(['advisories' => [
            'phpunit/phpunit' => [
                ['packageName' => 'phpunit/phpunit', 'advisoryId' => 'PKSA-TEST-HIGH', 'severity' => 'high'],
            ],
        ]]));

        $r = $this->runScript(
            $composer,
            $this->write('npm.json', self::CLEAN_NPM),
            $this->write('baseline.txt', "# empty\n")
        );

        $this->assertSame(1, $r['exit'], $r['out']);
        $this->assertStringContainsString('composer|phpunit/phpunit|PKSA-TEST-HIGH|high', $r['out'],
            'the failure names the exact line the baseline would have to carry');
    }

    public function testABaselinedAdvisoryPassesAndStaleEntriesRed(): void
    {
        $composer = $this->write('composer.json', json_encode(['advisories' => [
            'phpunit/phpunit' => [
                ['packageName' => 'phpunit/phpunit', 'advisoryId' => 'PKSA-TEST-HIGH', 'severity' => 'high'],
            ],
        ]]));
        $baseline = $this->write('baseline.txt', "composer|phpunit/phpunit|PKSA-TEST-HIGH|high\n");

        $r = $this->runScript($composer, $this->write('npm.json', self::CLEAN_NPM), $baseline);
        $this->assertSame(0, $r['exit'], $r['out']);

        // Shrink-only: with the advisory gone, the entry itself reddens.
        $r = $this->runScript(
            $this->write('composer-clean.json', self::CLEAN_COMPOSER),
            $this->write('npm-clean.json', self::CLEAN_NPM),
            $baseline
        );
        $this->assertSame(1, $r['exit'], $r['out']);
        $this->assertStringContainsString('STALE', $r['out']);
    }

    public function testUnratedComposerAdvisoriesBlockLowAndMediumDoNot(): void
    {
        // The stated policy of bin/security-audit.sh, kept identical here:
        // "not rated" blocks — it is not "rated low".
        $composer = $this->write('composer.json', json_encode(['advisories' => [
            'vendor/pkg' => [
                ['packageName' => 'vendor/pkg', 'advisoryId' => 'PKSA-NORATED', 'severity' => null],
            ],
        ]]));
        $r = $this->runScript($composer, $this->write('npm.json', self::CLEAN_NPM), $this->write('baseline.txt', ''));
        $this->assertSame(1, $r['exit'], $r['out']);
        $this->assertStringContainsString('|unrated', $r['out']);

        $composer = $this->write('composer-low.json', json_encode(['advisories' => [
            'vendor/pkg' => [
                ['packageName' => 'vendor/pkg', 'advisoryId' => 'PKSA-LOW', 'severity' => 'low'],
            ],
            'vendor/other' => [
                ['packageName' => 'vendor/other', 'advisoryId' => 'PKSA-MED', 'severity' => 'medium'],
            ],
        ]]));
        $r = $this->runScript($composer, $this->write('npm-med.json', '{"vulnerabilities":{"x":{"name":"x","severity":"moderate"}}}'), $this->write('baseline-clean.txt', ''));
        $this->assertSame(0, $r['exit'], $r['out']);
    }

    public function testNpmHighRedsAndModerateReportsNot(): void
    {
        // npm floor measured at audit-level high: moderate stays out of the
        // baseline (this tree measured 18 moderate on 2026-12-14 — the floor
        // keeps them report-only, the baseline is for what the job blocks on).
        $r = $this->runScript(
            $this->write('composer.json', self::CLEAN_COMPOSER),
            $this->write('npm.json', json_encode(['vulnerabilities' => [
                'jest' => ['name' => 'jest', 'severity' => 'high'],
            ]])),
            $this->write('baseline.txt', '')
        );
        $this->assertSame(1, $r['exit'], $r['out']);
        $this->assertStringContainsString('npm|jest|high', $r['out']);
    }

    public function testAMissingBaselineFailsLoudlyNotVacuously(): void
    {
        $cmd = implode(' ', array_map('escapeshellarg', [
            'bash', $this->scriptPath(),
            '--composer-json=' . $this->write('composer.json', self::CLEAN_COMPOSER),
            '--npm-json=' . $this->write('npm.json', self::CLEAN_NPM),
            '--baseline=' . $this->dir . '/nope.txt',
        ]));
        exec($cmd . ' 2>&1', $lines, $exit);
        $this->assertSame(2, $exit);
        $this->assertStringContainsString('baseline file missing', implode("\n", $lines));
    }

    public function testUnparseableAuditOutputRefusesToPassVacuously(): void
    {
        // The mutation that caught the original bug: composer audit has no
        // --json flag, the command errored, and an unchecked empty read made
        // the composer side pass vacuously. Unparseable input must exit 2.
        $r = $this->runScript(
            $this->write('composer.json', 'not json at all'),
            $this->write('npm.json', self::CLEAN_NPM),
            $this->write('baseline.txt', '')
        );
        $this->assertSame(2, $r['exit'], $r['out']);
        $this->assertStringContainsString('no parseable JSON', $r['out']);
    }

    public function testTheCiCarriesTheScaJobThatCannotSkip(): void
    {
        // F9's whole point: the PHPUnit-side audit skips
        // offline; the CI job is the leg that runs anyway. The pin keeps the
        // job from quietly disappearing from the workflow.
        $workflow = (string) file_get_contents(dirname(__DIR__, 2) . '/.github/workflows/ci.yml');
        $this->assertStringContainsString('run: bash bin/sca-baseline.sh', $workflow,
            'the sca job runs the real script — not a hand-duplicated command list');
        $this->assertMatchesRegularExpression('/^  sca:$/m', $workflow);
        $this->assertStringContainsString(
            'uses: actions/checkout@11bd71901bbe5b1630ceea73d27597364c9af683',
            $workflow,
            'same action pin as every other job (house pinning rule)'
        );
    }

    public function testTheRealLockfilesPassTheRealBaseline(): void
    {
        if (!$this->advisorySourcesReachable()) {
            $this->markTestSkipped('no egress to packagist/npm — the CI sca job is the leg that runs anyway');
        }

        exec('bash ' . escapeshellarg($this->scriptPath()) . ' 2>&1', $lines, $exit);
        $this->assertSame(0, $exit, implode("\n", $lines));
    }

    private function removeDir(string $dir): void
    {
        foreach (glob($dir . '/*') ?: [] as $entry) {
            unlink($entry);
        }
        @rmdir($dir);
    }

    private function advisorySourcesReachable(): bool
    {
        $context = stream_context_create(['http' => ['timeout' => 5], 'ssl' => ['timeout' => 5]]);

        foreach (['https://packagist.org/packages.json', 'https://registry.npmjs.org/jest'] as $url) {
            $handle = @fopen($url, 'r', false, $context);
            if ($handle === false) {
                return false;
            }
            fclose($handle);
        }

        return true;
    }
}
