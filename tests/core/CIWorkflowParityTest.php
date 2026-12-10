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
 * `actions/checkout` is pinned to the same SHA in every job of the **mirror**,
 * while the **canonical** fetches `${{ github.sha }}` from the forge itself —
 * both sides still land on the event commit, and a dedicated assertion pins
 * that difference rather than letting it drift (see
 * {@see testTheCanonicalFetchesItsTreeFromTheForgeAndTheMirrorPinsItsAction()}:
 * the forge runner clones every `uses:` action from github.com per job, which
 * is the failure QUALITY-22 recorded).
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
        // act_runner (Gitea 1.27.2) cannot do the v4 chunked artifact upload API (PR #53, run 863),
        // and a remote action costs a github.com clone per job (QUALITY-22) — so the forge runs a
        // vendored copy of the pinned v3 (decision 0046) while GitHub runs the official v4.
        ['phpunit-coverage', 'Upload coverage artifact', 'uses: ./.github/actions/upload-artifact', 'uses: actions/upload-artifact@50769540e7f4bd5e21e526ee35c689e35e0d6874', 'forge resolves the pinned action from the repository (no job-time fetch); GitHub-hosted runners use the official v4 action'],
        ['jest', 'Set up Node', null, 'uses: actions/setup-node@1d0ff469b7ec7b3cb9d8673fde0c81c44821de2a with: node-version: \'20\' cache: npm', 'GitHub runners need Node; the ci-php image ships it'],
        ['e2e', 'Set up Node', null, 'uses: actions/setup-node@1d0ff469b7ec7b3cb9d8673fde0c81c44821de2a with: node-version: \'20\' cache: npm', 'GitHub runners need Node'],
        ['e2e', 'Set up PHP', null, 'uses: shivammathur/setup-php@eb7c497e18156a6bbabfef1d3a82760b9eda3962 with: php-version: \'8.4\' extensions: mbstring, dom, simplexml, json, curl', 'the E2E instance needs a PHP CLI; the ci-php image ships it'],

        ['e2e', 'Upload the trace and the report on failure', null, 'if: failure() uses: actions/upload-artifact@50769540e7f4bd5e21e526ee35c689e35e0d6874 with: name: playwright-e2e-failure path: tests/e2e/.e2e-artifacts/ tests/.e2e/playwright-report/ retention-days: 7', 'GitHub keeps failed-run traces as artifacts; the forge reads job logs directly'],

        // Checkout: the two hosts fetch the gated tree differently, on purpose
        // (QUALITY-22). act_runner clones every `uses:` action from github.com at
        // job start; job networks lose that TLS handshake, and a persisted
        // /root/.cache/act volume does not save it (measured 2026-12-09: the
        // action is re-fetched for every job). The canonical therefore fetches
        // `${{ github.sha }}` from its own forge with the runner's token; the
        // mirror keeps the pinned action, where the fetch costs nothing.
        // Nine entries because the gate compares step payloads per kind.
        ['phpunit', 'Checkout',
            'run: base="${{ github.server_url }}" ; repo="${{ github.repository }}" ; scheme="${base%%://*}" ; host=$(printf \'%s\' "$base" | cut -d/ -f3) ; origin_url="${scheme}://oauth2:${GITHUB_TOKEN}@${host}/${repo}.git" ; echo "checkout at ${{ github.sha }} from ${base}" ; git init -q . ; git remote add origin "$origin_url" ; git fetch -q --depth=1 origin "${{ github.sha }}" ; git checkout -q --force FETCH_HEAD ; git log --oneline -1',
            null,
            'forge fetches the tree itself vs the pinned action on GitHub runners (QUALITY-22: act_runner clones the action from github.com per job and job networks die on that TLS handshake)'],
        ['phpunit', 'Checkout',
            null,
            'uses: actions/checkout@11bd71901bbe5b1630ceea73d27597364c9af683',
            'forge fetches the tree itself vs the pinned action on GitHub runners (QUALITY-22: act_runner clones the action from github.com per job and job networks die on that TLS handshake)'],
        ['phpstan', 'Checkout',
            'run: base="${{ github.server_url }}" ; repo="${{ github.repository }}" ; scheme="${base%%://*}" ; host=$(printf \'%s\' "$base" | cut -d/ -f3) ; origin_url="${scheme}://oauth2:${GITHUB_TOKEN}@${host}/${repo}.git" ; echo "checkout at ${{ github.sha }} from ${base}" ; git init -q . ; git remote add origin "$origin_url" ; git fetch -q --depth=1 origin "${{ github.sha }}" ; git checkout -q --force FETCH_HEAD ; git log --oneline -1',
            null,
            'forge fetches the tree itself vs the pinned action on GitHub runners (QUALITY-22: act_runner clones the action from github.com per job and job networks die on that TLS handshake)'],
        ['phpstan', 'Checkout',
            null,
            'uses: actions/checkout@11bd71901bbe5b1630ceea73d27597364c9af683',
            'forge fetches the tree itself vs the pinned action on GitHub runners (QUALITY-22: act_runner clones the action from github.com per job and job networks die on that TLS handshake)'],
        ['phpunit-coverage', 'Checkout',
            'run: base="${{ github.server_url }}" ; repo="${{ github.repository }}" ; scheme="${base%%://*}" ; host=$(printf \'%s\' "$base" | cut -d/ -f3) ; origin_url="${scheme}://oauth2:${GITHUB_TOKEN}@${host}/${repo}.git" ; echo "checkout at ${{ github.sha }} from ${base}" ; git init -q . ; git remote add origin "$origin_url" ; git fetch -q --depth=1 origin "${{ github.sha }}" ; git checkout -q --force FETCH_HEAD ; git log --oneline -1',
            null,
            'forge fetches the tree itself vs the pinned action on GitHub runners (QUALITY-22: act_runner clones the action from github.com per job and job networks die on that TLS handshake)'],
        ['phpunit-coverage', 'Checkout',
            null,
            'uses: actions/checkout@11bd71901bbe5b1630ceea73d27597364c9af683',
            'forge fetches the tree itself vs the pinned action on GitHub runners (QUALITY-22: act_runner clones the action from github.com per job and job networks die on that TLS handshake)'],
        ['jest', 'Checkout',
            'run: base="${{ github.server_url }}" ; repo="${{ github.repository }}" ; scheme="${base%%://*}" ; host=$(printf \'%s\' "$base" | cut -d/ -f3) ; origin_url="${scheme}://oauth2:${GITHUB_TOKEN}@${host}/${repo}.git" ; echo "checkout at ${{ github.sha }} from ${base}" ; git init -q . ; git remote add origin "$origin_url" ; git fetch -q --depth=1 origin "${{ github.sha }}" ; git checkout -q --force FETCH_HEAD ; git log --oneline -1',
            null,
            'forge fetches the tree itself vs the pinned action on GitHub runners (QUALITY-22: act_runner clones the action from github.com per job and job networks die on that TLS handshake)'],
        ['jest', 'Checkout',
            null,
            'uses: actions/checkout@11bd71901bbe5b1630ceea73d27597364c9af683',
            'forge fetches the tree itself vs the pinned action on GitHub runners (QUALITY-22: act_runner clones the action from github.com per job and job networks die on that TLS handshake)'],
        ['e2e', 'Checkout',
            'run: base="${{ github.server_url }}" ; repo="${{ github.repository }}" ; scheme="${base%%://*}" ; host=$(printf \'%s\' "$base" | cut -d/ -f3) ; origin_url="${scheme}://oauth2:${GITHUB_TOKEN}@${host}/${repo}.git" ; echo "checkout at ${{ github.sha }} from ${base}" ; git init -q . ; git remote add origin "$origin_url" ; git fetch -q --depth=1 origin "${{ github.sha }}" ; git checkout -q --force FETCH_HEAD ; git log --oneline -1',
            null,
            'forge fetches the tree itself vs the pinned action on GitHub runners (QUALITY-22: act_runner clones the action from github.com per job and job networks die on that TLS handshake)'],
        ['e2e', 'Checkout',
            null,
            'uses: actions/checkout@11bd71901bbe5b1630ceea73d27597364c9af683',
            'forge fetches the tree itself vs the pinned action on GitHub runners (QUALITY-22: act_runner clones the action from github.com per job and job networks die on that TLS handshake)'],
        ['e2e', 'Ensure the Chromium build this Playwright version expects',
            'run: loc=$(npx playwright install --dry-run chromium 2>/dev/null | awk \'/Install location:/ { print $3; exit }\') ; if [ -n "$loc" ] && [ -d "$loc" ]; then ; echo "chromium present at $loc — baked in the image, no download" ; else ; echo "::warning::no baked chromium for this Playwright revision (expected $loc) — downloading" ; npx playwright install --with-deps chromium ; fi',
            'run: npx playwright install --with-deps chromium',
            'forge fetches the tree itself vs the pinned action on GitHub runners (QUALITY-22: act_runner clones the action from github.com per job and job networks die on that TLS handshake)'],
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

    /**
     * The checkout step feeds the other four, so the two pipelines must end up
     * on the same tree — and they now get there differently, on purpose.
     *
     * The mirror runs on GitHub-hosted runners, where `actions/checkout` costs
     * nothing. The canonical runs on this forge's act_runner, which clones every
     * `uses:` action from github.com **at job start**: measured 2026-12-08/09,
     * that fetch killed 8 jobs in a day (`Get
     * "https://github.com/actions/checkout/info/refs?service=git-upload-pack":
     * net/http: TLS handshake timeout`), and a persisted `/root/.cache/act`
     * volume does not help — act_runner re-fetches per job (observed: “Unable to
     * pull refs/heads/<sha>: worktree contains unstaged changes”, then “Cloned”).
     * So the canonical fetches the event commit from its own forge with the
     * token the runner already hands the job, and no third-party code is
     * downloaded to decide which tree the gate runs on.
     */
    public function testTheCanonicalFetchesItsTreeFromTheForgeAndTheMirrorPinsItsAction(): void
    {
        $mirrorUses = $this->extractUses((string) file_get_contents(self::MIRROR));
        $mirrorCheckouts = array_values(array_filter($mirrorUses, static fn (string $u): bool => str_starts_with($u, 'actions/checkout@')));
        $this->assertCount(5, $mirrorCheckouts, 'mirror: every one of the five jobs must pin actions/checkout');
        $this->assertCount(1, array_unique($mirrorCheckouts), 'mirror: all checkout pins must be one and the same SHA');

        $canonicalSource = (string) file_get_contents(self::CANONICAL);
        $canonicalUses = $this->extractUses($canonicalSource);
        $this->assertSame(
            [],
            array_values(array_filter($canonicalUses, static fn (string $u): bool => str_starts_with($u, 'actions/checkout@'))),
            'canonical: no job may fetch its tree through a github.com action (QUALITY-22)'
        );

        // Every job still checks out the event commit, from the forge, with the
        // runner-provided token — five jobs, five fetches of github.sha (the phpstan job
        // joined main after this branch was cut; the merge gave it the same step).
        preg_match_all('/git fetch [^\n]*\$\{\{ github\.sha \}\}/', $canonicalSource, $fetches);
        $this->assertCount(5, $fetches[0], 'canonical: all five jobs must fetch ${{ github.sha }} from the forge');
        $this->assertSame(5, substr_count($canonicalSource, 'GITHUB_TOKEN: ${{ github.token }}'), 'canonical: each fetch must authenticate with the runner token, not a stored credential');

        // Zero remote action references on the canonical side: the tree is fetched from the
        // forge above, and the one action the jobs still need (the artifact upload act_runner has
        // no substitute for) is resolved from the repository itself — a vendored pinned copy,
        // decision 0046. Anything remote that appears here is a github.com clone in every job and
        // fails the gate; the message names the exact remedy.
        $this->assertSame(
            ['./.github/actions/upload-artifact'],
            array_values(array_unique($canonicalUses)),
            'canonical: the only `uses:` allowed is the vendored local action — vendor it or replace it, a remote action is a github.com clone per job (QUALITY-22, decision 0046)'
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

    /**
     * One run per ref, the newest wins.
     *
     * Measured 2026-12-09: of 24 active runs, 9 were queued for commit SHAs that
     * no pull request points at any more — every force-push and amendment leaves a
     * full 4-job run in the queue, and this Gitea build exposes **no cancel API**
     * (`POST …/actions/runs/{id}/cancel` → 404, while `/rerun` → 400, so the route
     * is simply not there). Those runs prove nothing about any current head and
     * each one costs the queue ~4 jobs.
     *
     * The fix has to be declarative, so both files carry the same concurrency
     * group keyed by ref with `cancel-in-progress: true`. Which host honors it is
     * measured, not assumed: the canonical side is verified by this repository's
     * own runs (a superseded run shows as cancelled), and if the forge ignores the
     * key, this test stays green while the row records that — the assertion here is
     * that both sides declare the same posture, so neither host is silently asked
     * for something the other never mentions.
     */
    public function testBothFilesDeclareOneRunPerRefCancellingSupersededRuns(): void
    {
        foreach ([self::CANONICAL => 'canonical', self::MIRROR => 'mirror'] as $file => $label) {
            $source = (string) file_get_contents($file);
            $this->assertMatchesRegularExpression(
                '/^concurrency:$/m',
                $source,
                "$label: the workflow must declare a concurrency group (superseded runs cannot be cancelled by API in this Gitea build)"
            );
            $this->assertMatchesRegularExpression('/^\s+cancel-in-progress: true$/m', $source, "$label: cancel-in-progress must be true");
            $this->assertMatchesRegularExpression('/group: .*github\\.ref/', $source, "$label: the group must be keyed by ref, so a new push supersedes the run of the same ref");
        }
    }


    /**
     * The vendored copy is the pinned upstream artifact, unmodified and intact.
     *
     * Three things are pinned, because a vendored dependency fails in three different ways:
     * - **the bundle exists** — `.gitignore` carries a global `dist/` rule, and a vendored action
     *   whose bundle is silently untracked resolves at job start and then cannot run;
     * - **the bytes are the upstream bytes** — the SHA-256 pair below is upstream
     *   `v3.1.3 / a8a3f3ad30e3422c9c7b888a15615d19a852ae32`; a local "improvement" to third-party
     *   code is invisible unless it is pinned;
     * - **the provenance stays written down** — the tag and commit in `VENDORED.md`, so the next
     *   session can update it deliberately instead of guessing what this copy is.
     */
    public function testTheVendoredActionIsThePinnedUnmodifiedUpstreamCopy(): void
    {
        $dir = '.github/actions/upload-artifact';
        $expected = [
            // sha256 of the upstream file at v3.1.3 (a8a3f3ad30e3422c9c7b888a15615d19a852ae32)
            'action.yml' => '6ccc3dbcea3c748a1bd499c9fe85daa442dcc244b76e096b902f178fe6fb18dd',
            'dist/index.js' => '1c3b2131d387502c4be2edbd88108bf6796cbc8fb6c91157727d31a818b62c52',
        ];
        foreach ($expected as $file => $sha) {
            $path = "$dir/$file";
            $this->assertFileExists($path, "vendored action is missing $file — the global `dist/` ignore rule is the usual cause (see .gitignore)");
            $this->assertSame($sha, hash_file('sha256', $path), "vendored $file differs from upstream v3.1.3 — update the pin and VENDORED.md together, or revert");
        }

        $action = (string) file_get_contents("$dir/action.yml");
        $this->assertStringContainsString("using: 'node16'", $action, 'vendored action.yml must keep its upstream runtimes block');
        $this->assertStringContainsString("main: 'dist/index.js'", $action, 'vendored action.yml must point at the bundle that is tracked here');

        $note = (string) file_get_contents("$dir/VENDORED.md");
        $this->assertStringContainsString('a8a3f3ad30e3422c9c7b888a15615d19a852ae32', $note, 'VENDORED.md must name the pinned upstream commit');
        $this->assertStringContainsString('v3.1.3', $note, 'VENDORED.md must name the pinned upstream tag');
        $this->assertStringContainsString('MIT', $note, 'VENDORED.md must state the license of the vendored copy');
        $this->assertFileExists("$dir/LICENSE", 'the MIT license file must travel with the vendored copy');
    }

    /**
     * The gitignore exception is load-bearing: without it `dist/index.js` is untracked and the
     * coverage job fails at the step, not at the tests.
     */
    public function testTheVendoredBundleIsTrackableDespiteTheGlobalDistIgnoreRule(): void
    {
        $gitignore = (string) file_get_contents('.gitignore');
        // Line-anchored on purpose: a *commented-out* exception still contains the text, and a
        // substring assert would call that green (measured — the first version of this test
        // passed against a commented-out rule, which is the QUALITY-16 defect class exactly).
        $this->assertMatchesRegularExpression(
            '/^!\.github\/actions\/upload-artifact\/dist\/$/m',
            $gitignore,
            '.gitignore must carry an un-commented exception exempting the vendored bundle from the global `dist/` rule'
        );

        $out = shell_exec('git ls-files -- .github/actions/upload-artifact/dist/index.js 2>/dev/null');
        if (is_string($out)) {
            // git ran: an empty answer means the bundle is not tracked, which is precisely the
            // silent failure this guard exists for. No git available => no claim either way.
            $this->assertSame(
                '.github/actions/upload-artifact/dist/index.js',
                trim($out),
                'the vendored bundle must be tracked — a job resolves the action and then cannot run it'
            );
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
