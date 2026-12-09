<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use PHPUnit\Framework\TestCase;

/**
 * The two CI files are one gate, pinned against drift — QUALITY-06.
 *
 * `.gitea/workflows/ci.yml` is the canonical run (the forge executes it);
 * `.github/workflows/ci.yml` is the public mirror. Both carry the same four
 * jobs, and until this test nothing failed when one file changed alone — the
 * same failure class `HtaccessSyntaxTest` closes for the two shipped server
 * configs: two hand-maintained copies, drift invisible to CI, one side quietly
 * no longer the gate it claims to be (Decision 0021: one tracked config list).
 *
 * The comparison is step-level and comment-free: comments and blank lines are
 * prose per host and never the gate, so the pin compares job keys, `needs`,
 * `runs-on`, step names, `uses:` pins, `run:` bodies and `with:` payloads.
 * Every real difference is an explicit `HOST_DELTA` entry with a reason — the
 * allow-list bites both ways like `ApiGateCoverageTest`'s: a difference not
 * listed fails, and a listed difference that no longer exists fails as stale.
 *
 * `actions/checkout` is pinned to the same SHA in every job of both files by
 * a dedicated assertion, because it is the step that feeds the other four:
 * if the two pipelines ever check out different trees, the mirror stopped
 * proving what the source proved.
 *
 * Non-vacuity (measured when this test landed): adding `--watch` to the
 * mirror's `npx jest --ci` failed with a named drift, and deleting one
 * HOST_DELTA entry failed as stale — both reverted afterwards.
 */
final class CIWorkflowParityTest extends TestCase
{
    private const CANONICAL = __DIR__ . '/../../.gitea/workflows/ci.yml';
    private const MIRROR = __DIR__ . '/../../.github/workflows/ci.yml';

    /**
     * The complete set of intentional differences between canonical and mirror.
     * Each entry: [job, step ('' = job level), canonical side, mirror side, why].
     * `null` means "the step/line does not exist on that side".
     *
     * @var list<array{0: string, 1: string, 2: ?string, 3: ?string, 4: string}>
     */
    private const HOST_DELTA = [
        // The forge runner has the vendor tree baked into its job image
        // (job networks cannot reach api.github.com); GitHub-hosted runners
        // install from composer.lock instead.
        ['phpunit', '', 'runs-on: [ci-php]', 'runs-on: ubuntu-latest', 'self-hosted ci-php runner vs GitHub-hosted runner'],
        ['phpunit-coverage', '', 'runs-on: [ci-php]', 'runs-on: ubuntu-latest', 'self-hosted ci-php runner vs GitHub-hosted runner'],
        ['jest', '', 'runs-on: [ci-php]', 'runs-on: ubuntu-latest', 'self-hosted ci-php runner vs GitHub-hosted runner'],
        ['e2e', '', 'runs-on: [ci-php]', 'runs-on: ubuntu-latest', 'self-hosted ci-php runner vs GitHub-hosted runner'],
        ['phpstan', '', 'runs-on: [ci-php]', 'runs-on: ubuntu-latest', 'self-hosted ci-php runner vs GitHub-hosted runner'],
        ['phpunit', '', 'name: PHPUnit (PHP 8.4)', 'name: PHPUnit (PHP ${{ matrix.php }})', 'mirror runs a 8.2/8.4 matrix, the forge runs its single 8.4 runner'],

        // Host-only setup steps (rendered whole: if/uses/with/run order).
        ['phpunit', 'Set up PHP', null, 'uses: shivammathur/setup-php@eb7c497e18156a6bbabfef1d3a82760b9eda3962 with: php-version: ${{ matrix.php }} extensions: mbstring, dom, simplexml, json, curl coverage: pcov tools: composer:v2', 'GitHub runners need a PHP install; the ci-php image ships PHP and pcov'],
        ['phpunit', 'Install dependencies', null, 'run: composer install --no-interaction --prefer-dist --no-progress', 'GitHub runners install from the lock file; the forge verifies the baked vendor'],
        ['phpunit', 'Restore vendor cache', 'run: cp -a /opt/cms-vendor ./vendor', null, 'baked vendor of the ci-php image (api.github.com unreachable from job networks)'],
        ['phpunit', 'Verify dependencies', 'run: composer install --no-interaction --prefer-dist --no-progress', null, 'forge-side check that the baked vendor matches the lock file'],
        ['phpunit-coverage', 'Set up PHP', null, 'uses: shivammathur/setup-php@eb7c497e18156a6bbabfef1d3a82760b9eda3962 with: php-version: \'8.4\' extensions: mbstring, dom, simplexml, json, curl coverage: pcov tools: composer:v2', 'GitHub runners need a PHP install; the ci-php image ships PHP and pcov'],
        ['phpunit-coverage', 'Install dependencies', null, 'run: composer install --no-interaction --prefer-dist --no-progress', 'GitHub runners install from the lock file'],
        ['phpunit-coverage', 'Restore vendor cache', 'run: cp -a /opt/cms-vendor ./vendor', null, 'baked vendor of the ci-php image'],
        // act_runner (Gitea 1.27.2) cannot do the v4 chunked artifact upload API (PR #53, run 863).
        ['phpunit-coverage', 'Upload coverage artifact', 'uses: actions/upload-artifact@a8a3f3ad30e3422c9c7b888a15615d19a852ae32', 'uses: actions/upload-artifact@50769540e7f4bd5e21e526ee35c689e35e0d6874', 'v3 on the forge (act_runner cannot do the v4 chunked upload API), v4 on GitHub-hosted runners'],
        ['jest', 'Set up Node', null, 'uses: actions/setup-node@1d0ff469b7ec7b3cb9d8673fde0c81c44821de2a with: node-version: \'20\' cache: npm', 'GitHub runners need Node; the ci-php image ships it'],
        ['e2e', 'Set up Node', null, 'uses: actions/setup-node@1d0ff469b7ec7b3cb9d8673fde0c81c44821de2a with: node-version: \'20\' cache: npm', 'GitHub runners need Node'],
        ['e2e', 'Set up PHP', null, 'uses: shivammathur/setup-php@eb7c497e18156a6bbabfef1d3a82760b9eda3962 with: php-version: \'8.4\' extensions: mbstring, dom, simplexml, json, curl', 'the E2E instance needs a PHP CLI; the ci-php image ships it'],
        ['e2e', 'Upload the trace and the report on failure', null, 'if: failure() uses: actions/upload-artifact@50769540e7f4bd5e21e526ee35c689e35e0d6874 with: name: playwright-e2e-failure path: tests/e2e/.e2e-artifacts/ tests/.e2e/playwright-report/ retention-days: 7', 'GitHub keeps failed-run traces as artifacts; the forge reads job logs directly'],
        // ARCH-01's job: the mirror installs from the lock file (it has
        // egress), the forge restores the baked vendor. The Run PHPStan step
        // itself is identical on both sides — the probe is host-agnostic —
        // so it needs no delta.
        ['phpstan', 'Set up PHP', null, 'uses: shivammathur/setup-php@eb7c497e18156a6bbabfef1d3a82760b9eda3962 with: php-version: \'8.4\' extensions: mbstring, dom, simplexml, json, curl tools: composer:v2', 'GitHub runners need a PHP install; the ci-php image ships it'],
        ['phpstan', 'Install dependencies', null, 'run: composer install --no-interaction --prefer-dist --no-progress', 'GitHub runners install from the lock file'],
        ['phpstan', 'Restore vendor cache', 'run: cp -a /opt/cms-vendor ./vendor', null, 'baked vendor of the ci-php image'],
    ];

    public function testBothWorkflowFilesExistWithTheSameJobsInOrder(): void
    {
        $canonical = $this->parse(self::CANONICAL);
        $mirror = $this->parse(self::MIRROR);

        $this->assertSame(array_keys($canonical), array_keys($mirror), 'the two CI files must gate the same jobs in the same order');
        $this->assertSame(['phpunit', 'phpunit-coverage', 'phpstan', 'jest', 'e2e'], array_keys($canonical));

        foreach ($canonical as $job => $data) {
            $this->assertSame($data['needs'], $mirror[$job]['needs'], "job '$job': needs must match");
            $this->assertSame($data['timeout'], $mirror[$job]['timeout'], "job '$job': timeout-minutes must match");
        }
    }

    public function testEveryDifferenceIsAListedHostDeltaAndEveryListedDeltaStillExists(): void
    {
        $canonical = $this->parse(self::CANONICAL);
        $mirror = $this->parse(self::MIRROR);

        $unlisted = [];   // drift found in the files
        $used = [];       // which HOST_DELTA entries matched something

        foreach (array_keys($canonical) as $job) {
            $cName = $canonical[$job]['name'];
            $mName = $mirror[$job]['name'];
            if ($cName !== $mName) {
                $this->consumeDelta($used, $job, '', 'name: ' . $cName, 'name: ' . $mName, $unlisted);
            }

            $cRuns = $canonical[$job]['runs_on'];
            $mRuns = $mirror[$job]['runs_on'];
            if ($cRuns !== $mRuns) {
                $this->consumeDelta($used, $job, '', 'runs-on: ' . $cRuns, 'runs-on: ' . $mRuns, $unlisted);
            }

            $cSteps = $canonical[$job]['steps'];
            $mSteps = $mirror[$job]['steps'];

            // Pair by step name; unpaired steps must be named by the allow-list.
            $names = array_values(array_unique(array_merge(array_keys($cSteps), array_keys($mSteps))));
            foreach ($names as $stepName) {
                if (!isset($cSteps[$stepName]) || !isset($mSteps[$stepName])) {
                    $cPayload = isset($cSteps[$stepName]) ? $this->renderStep($cSteps[$stepName]) : null;
                    $mPayload = isset($mSteps[$stepName]) ? $this->renderStep($mSteps[$stepName]) : null;
                    $this->consumeDelta($used, $job, $stepName, $cPayload, $mPayload, $unlisted);
                    continue;
                }

                foreach (['uses', 'run', 'with', 'if'] as $kind) {
                    $cVal = $cSteps[$stepName][$kind] ?? null;
                    $mVal = $mSteps[$stepName][$kind] ?? null;
                    if ($cVal === $mVal) {
                        continue;
                    }
                    $this->consumeDelta($used, $job, $stepName, $this->render($kind, $cVal), $this->render($kind, $mVal), $unlisted);
                }
            }
        }

        $this->assertSame(
            [],
            $unlisted,
            "CI files drifted — every difference needs a reason in HOST_DELTA:\n" . implode("\n", $unlisted)
        );

        $stale = [];
        foreach (self::HOST_DELTA as $i => $delta) {
            if (!isset($used[$i])) {
                $stale[] = sprintf('%s / %s : %s vs %s (%s)', $delta[0], $delta[1], $delta[2] ?? '—', $delta[3] ?? '—', $delta[4]);
            }
        }
        $this->assertSame([], $stale, "HOST_DELTA entries no longer present in the files are stale and must go:\n" . implode("\n", $stale));
    }

    public function testCheckoutIsPinnedToTheSameShaInEveryJobOfBothFiles(): void
    {
        foreach ([self::CANONICAL => 'canonical', self::MIRROR => 'mirror'] as $file => $label) {
            $uses = $this->extractUses((string) file_get_contents($file));
            $checkouts = array_values(array_filter($uses, static fn (string $u): bool => str_starts_with($u, 'actions/checkout@')));
            $this->assertCount(5, $checkouts, "$label: every one of the five jobs must pin actions/checkout");
            $this->assertCount(1, array_unique($checkouts), "$label: all checkout pins must be one and the same SHA");
        }

        $canonical = $this->extractUses((string) file_get_contents(self::CANONICAL));
        $mirror = $this->extractUses((string) file_get_contents(self::MIRROR));
        $this->assertSame(
            array_unique(array_filter($canonical, static fn (string $u): bool => str_starts_with($u, 'actions/checkout@'))),
            array_unique(array_filter($mirror, static fn (string $u): bool => str_starts_with($u, 'actions/checkout@'))),
            'both pipelines must check out with the same pinned action — otherwise the mirror proves a different tree'
        );
    }

    public function testBothFilesDeclareTheSameTriggers(): void
    {
        foreach ([self::CANONICAL, self::MIRROR] as $file) {
            $source = (string) file_get_contents($file);
            $this->assertStringContainsString("push:\n    branches: [main]", $source);
            $this->assertStringContainsString("pull_request:\n", $source . "\n");
        }
    }

    public function testBothFilesNameTheCanonicalSideOnTheirFirstLines(): void
    {
        $canonical = (string) file_get_contents(self::CANONICAL);
        $mirror = (string) file_get_contents(self::MIRROR);
        $this->assertStringContainsString('CANONICAL CI workflow', $canonical, 'the canonical file must say it is canonical');
        $this->assertStringContainsString('mirror of .gitea/workflows/ci.yml', $mirror, 'the mirror must name its source');
        $this->assertStringContainsString('CIWorkflowParityTest', $mirror, 'the mirror must point at the drift gate');
    }

    /**
     * @param array<string,bool> $used
     * @param list<string> $unlisted
     */
    private function consumeDelta(array &$used, string $job, string $step, ?string $canonicalVal, ?string $mirrorVal, array &$unlisted): void
    {
        foreach (self::HOST_DELTA as $i => $delta) {
            if ($delta[0] === $job && $delta[1] === $step && $delta[2] === $canonicalVal && $delta[3] === $mirrorVal) {
                $used[$i] = true;
                return;
            }
        }
        $unlisted[] = sprintf(
            '  job %s / step %s: canonical [%s] vs mirror [%s]',
            $job,
            $step === '' ? '(job level)' : $step,
            $canonicalVal ?? 'absent',
            $mirrorVal ?? 'absent'
        );
    }

    private function render(string $kind, ?string $value): ?string
    {
        return $value === null ? null : $kind . ': ' . $value;
    }

    /**
     * One comparable string for a whole step, in a fixed key order, so a
     * step that exists on only one host is one allow-list entry, not four.
     *
     * @param array<string, string> $payload
     */
    private function renderStep(array $payload): string
    {
        $parts = [];
        foreach (['if', 'uses', 'with', 'run'] as $kind) {
            if (isset($payload[$kind])) {
                $parts[] = $kind . ': ' . $payload[$kind];
            }
        }
        return implode(' ', $parts);
    }

    /**
     * Parse the workflow into jobs. Comments and blank lines are stripped —
     * prose per host is not the gate; structure is.
     *
     * @return array<string, array{name: string, needs: ?string, timeout: ?string, runs_on: string, steps: array<string, array<string, string>>}>
     */
    private function parse(string $path): array
    {
        $lines = preg_split('/\R/', (string) file_get_contents($path)) ?: [];
        $clean = [];
        foreach ($lines as $line) {
            $stripped = preg_replace('/#.*$/', '', $line) ?? $line;
            if (trim($stripped) === '') {
                continue;
            }
            $clean[] = rtrim($stripped);
        }

        $jobs = [];
        $current = null;
        $step = null;
        $inJobs = false;
        $count = count($clean);

        for ($i = 0; $i < $count; $i++) {
            $line = $clean[$i];
            if ($line === 'jobs:') {
                $inJobs = true;
                continue;
            }
            if (!$inJobs) {
                continue;
            }
            // top-level keys after jobs end the section
            if (preg_match('/^[a-zA-Z]/', $line)) {
                break;
            }

            if (preg_match('/^  ([a-z][a-z0-9-]*):$/', $line, $m)) {
                $current = $m[1];
                $jobs[$current] = ['name' => '', 'needs' => null, 'timeout' => null, 'runs_on' => '', 'steps' => []];
                $step = null;
                continue;
            }
            if ($current === null) {
                continue;
            }

            if (preg_match('/^    name: (.*)$/', $line, $m)) {
                $jobs[$current]['name'] = trim($m[1]);
                continue;
            }
            if (preg_match('/^    needs: (.*)$/', $line, $m)) {
                $jobs[$current]['needs'] = trim($m[1]);
                continue;
            }
            if (preg_match('/^    timeout-minutes: (.*)$/', $line, $m)) {
                $jobs[$current]['timeout'] = trim($m[1]);
                continue;
            }
            if (preg_match('/^    runs-on: (.*)$/', $line, $m)) {
                $jobs[$current]['runs_on'] = trim($m[1]);
                continue;
            }
            if (preg_match('/^      - name: (.*)$/', $line, $m)) {
                $step = trim($m[1]);
                $jobs[$current]['steps'][$step] = [];
                continue;
            }
            if ($step === null) {
                continue;
            }

            if (preg_match('/^        (uses|if): (.*)$/', $line, $m)) {
                $jobs[$current]['steps'][$step][$m[1]] = trim($m[2]);
                continue;
            }
            if (preg_match('/^        with:$/', $line)) {
                $with = [];
                while ($i + 1 < $count && preg_match('/^          ([a-zA-Z0-9_-]+): ?(.*)$/', $clean[$i + 1], $wm)) {
                    $key = $wm[1];
                    $value = trim($wm[2]);
                    $i++;
                    if ($value === '|') {
                        // literal block scalar (e.g. the mirror's artifact paths)
                        $block = [];
                        while ($i + 1 < $count && preg_match('/^            /', $clean[$i + 1])) {
                            $block[] = trim($clean[$i + 1]);
                            $i++;
                        }
                        $value = implode(' ', $block);
                    }
                    $with[] = $key . ': ' . $value;
                }
                $jobs[$current]['steps'][$step]['with'] = implode(' ', $with);
                continue;
            }
            if (preg_match('/^        run: \|$/', $line)) {
                $body = [];
                while ($i + 1 < $count && preg_match('/^          /', $clean[$i + 1])) {
                    $body[] = trim(preg_replace('/\s+/', ' ', $clean[$i + 1]) ?? '');
                    $i++;
                }
                $jobs[$current]['steps'][$step]['run'] = implode(' ; ', $body);
                continue;
            }
            if (preg_match('/^        run: (.*)$/', $line, $m)) {
                $jobs[$current]['steps'][$step]['run'] = trim($m[1]);
                continue;
            }
        }

        return $jobs;
    }

    /**
     * @return list<string> every `uses: <action>` value in file order
     */
    private function extractUses(string $source): array
    {
        preg_match_all('/^\s*uses:\s*(\S+)/m', $source, $m);
        return $m[1];
    }
}
