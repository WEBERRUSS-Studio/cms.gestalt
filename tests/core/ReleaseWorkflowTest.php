<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use PHPUnit\Framework\TestCase;

/**
 * The release workflow resolves no third-party code over the network —
 * QUALITY-22 subtask 3b, the last `actions/checkout` on the forge side.
 *
 * `.gitea/workflows/release.yml` is forge-only (there is no GitHub mirror of
 * it), so `CIWorkflowParityTest` does not see it; without this test the
 * release job could drift back to a remote `uses:` unnoticed. The rule is
 * decision 0046's, applied to the file it did not cover: a `uses:` is allowed
 * only as a vendored local path (`./…`), never a remote fetch — act_runner
 * clones every remote action from github.com at job start, and that handshake
 * is the failure mode QUALITY-22 recorded (eight jobs lost on 2026-12-08).
 *
 * The checkout that replaces the action must carry **full history and tags**,
 * unlike the gate jobs' shallow fetch: the job's own gate runs
 * `git describe --tags --exact-match HEAD` (needs the tag ref) and
 * `git merge-base --is-ancestor HEAD origin/main` (needs the graph). Two pins
 * guard that: the fetch shape, and the absence of a `--depth` on the main
 * fetch — a shallow re-fetch would truncate a full clone and could cut the
 * merge-base path for a tag older than the depth bound, refusing a valid
 * release with a green-looking ancestry failure.
 *
 * Non-vacuity (measured when this test landed): run against the pre-change
 * release.yml, testNoRemoteAction… and testTheCheckout… are red (the old file
 * pins `actions/checkout` and fetches nothing), and the depth pin is red on
 * the old `--depth=200` line.
 */
final class ReleaseWorkflowTest extends TestCase
{
    private const RELEASE = __DIR__ . '/../../.gitea/workflows/release.yml';

    public function testNoRemoteActionIsResolvedAtJobTime(): void
    {
        $yml = (string) file_get_contents(self::RELEASE);
        $remote = [];
        foreach (preg_split('/\R/', $yml) as $line) {
            if (preg_match('/^\s*uses:\s*(\S+)/', $line, $m) === 1 && !str_starts_with($m[1], './')) {
                $remote[] = $m[1];
            }
        }
        $this->assertSame(
            [],
            $remote,
            'the release job must resolve no remote action (decision 0046 / QUALITY-22 3b): '
            . 'act_runner clones every remote uses: from github.com at job start'
        );
    }

    public function testTheCheckoutFetchesItsTreeFromTheForge(): void
    {
        $yml = (string) file_get_contents(self::RELEASE);
        $this->assertStringContainsString(
            'GITHUB_TOKEN: ${{ github.token }}',
            $yml,
            'the forge fetch needs the token the runner hands the job'
        );
        $this->assertStringContainsString(
            'git fetch -q --tags origin main',
            $yml,
            'full history plus tags: the tag gate needs the tag ref and the graph'
        );
        $this->assertStringContainsString(
            'git checkout -q --force "${{ github.sha }}"',
            $yml,
            'the job must gate the event commit, not whatever ref the fetch landed on'
        );
    }

    public function testTheAncestryGateSurvivesTheCheckoutAndStaysUnshallowed(): void
    {
        $yml = (string) file_get_contents(self::RELEASE);
        $this->assertStringContainsString(
            'git merge-base --is-ancestor HEAD origin/main',
            $yml,
            'the tag-must-sit-on-main gate is the reason this job checks out at all'
        );
        $this->assertStringNotContainsString(
            '--depth',
            $yml,
            'a --depth fetch would re-shallow the full clone and could cut the '
            . 'merge-base path for a tag older than the bound — a valid release '
            . 'refused as "not on main"'
        );
    }
}
