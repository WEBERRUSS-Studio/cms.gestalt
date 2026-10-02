<?php

declare(strict_types=1);

namespace gestalt\tests\core\update;

use gestalt\Updater;
use gestalt\tests\TestCase;

/**
 * Self-Update-Guards: Git-Checkouts und update.enabled=false dürfen sich
 * niemals selbst updaten (Dev-Umgebung / git-basierte Deploys).
 */
class UpdaterGuardTest extends TestCase
{
    private string $tmpDir = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->tmpDir = sys_get_temp_dir() . '/gestalt-updater-guard-' . uniqid();
        mkdir($this->tmpDir, 0777, true);
    }

    protected function tearDown(): void
    {
        $this->removeTree($this->tmpDir);
        parent::tearDown();
    }

    /**
     * Fixtures are nested on purpose (repository above an installation), so
     * cleanup walks down before it removes.
     */
    private function removeTree(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $dir . '/' . $entry;
            if (is_dir($path)) {
                $this->removeTree($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }

    /**
     * Build a fixture tree, e.g. fixture('repo/www') under tmpDir.
     */
    private function fixture(string $relative): string
    {
        $path = $this->tmpDir . '/' . $relative;
        mkdir($path, 0777, true);

        return $path;
    }

    public function testGitCheckoutBlocksSelfUpdate(): void
    {
        mkdir($this->tmpDir . '/.git');

        $reason = Updater::instance()->selfUpdateBlockedReason($this->tmpDir, true);

        $this->assertNotNull($reason);
        $this->assertStringContainsString('git', $reason);
    }

    public function testConfigDisabledBlocksSelfUpdate(): void
    {
        $reason = Updater::instance()->selfUpdateBlockedReason($this->tmpDir, false);

        $this->assertNotNull($reason);
        $this->assertStringContainsString('update.enabled', $reason);
    }

    public function testCleanInstallationAllowsSelfUpdate(): void
    {
        $this->assertNull(
            Updater::instance()->selfUpdateBlockedReason($this->tmpDir, true)
        );
    }

    public function testGitCheckoutWinsOverEnabledFlag(): void
    {
        mkdir($this->tmpDir . '/.git');

        // Even with update.enabled = true, a git checkout must stay blocked
        $this->assertNotNull(
            Updater::instance()->selfUpdateBlockedReason($this->tmpDir, true)
        );
    }

    public function testThisDevEnvironmentIsBlocked(): void
    {
        // The repository this suite runs in IS a git checkout — the real-world
        // default path must resolve to "blocked". If this test ever fails, the
        // dev environment could update (and overwrite) itself.
        $this->assertNotNull(Updater::instance()->selfUpdateBlockedReason());
    }

    public function testApplyUpdateRefusesWhenBlocked(): void
    {
        // In this git checkout, applyUpdate must refuse before doing anything
        $result = Updater::instance()->applyUpdate('99.99.99');

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('git', $result['message']);
    }

    public function testDownloadUpdateRefusesWhenBlocked(): void
    {
        $result = Updater::instance()->downloadUpdate('99.99.99');

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('git', $result['message']);
    }

    public function testInstallationTrackedByARepositoryAboveIsBlocked(): void
    {
        // The weberruss.studio shape: the core lives in www/ inside a project
        // repository. There is no .git in www/ — the repository is one level up.
        $repo = $this->fixture('repo');
        mkdir($repo . '/.git');
        $install = $this->fixture('repo/www');

        $reason = Updater::instance()->selfUpdateBlockedReason($install, true);

        $this->assertNotNull($reason, 'a committed copy of the core inside a repository is a git-based deploy');
        $this->assertStringContainsString('git', $reason);
        $this->assertStringContainsString(realpath($repo), $reason, 'the message names the repository that owns the files');
    }

    public function testWorktreeStyleGitFileAboveCounts(): void
    {
        // A git worktree writes .git as a file ("gitdir: ..."), not a directory.
        $repo = $this->fixture('wt');
        file_put_contents($repo . '/.git', 'gitdir: /somewhere/.git/worktrees/wt\n');
        $install = $this->fixture('wt/www');

        $this->assertNotNull(Updater::instance()->selfUpdateBlockedReason($install, true));
    }

    public function testRepositoryBeyondTheHopLimitIsNotTreatedAsCheckout(): void
    {
        // The guard answers "is this directory under version control", not "does
        // this machine have a repository somewhere" — so the walk is bounded.
        $install = $this->fixture('a/b/c/d/e/f');

        mkdir($this->tmpDir . '/a/.git');

        $this->assertNull(
            Updater::instance()->selfUpdateBlockedReason($install, true),
            'a repository further above the bound must not decide this installation'
        );
    }

    public function testReleaseInstallationOutsideAnyRepositoryAllowsSelfUpdate(): void
    {
        // A release ZIP deployed with no repository around it keeps the opt-in path.
        $install = $this->fixture('var/www/weberruss.studio');

        $this->assertNull(Updater::instance()->selfUpdateBlockedReason($install, true));
        $this->assertStringContainsString(
            'update.enabled',
            (string) Updater::instance()->selfUpdateBlockedReason($install, false)
        );
    }

    public function testDownloadUpdateNamesAGuardInThisInstallation(): void
    {
        // The two environment-bound tests used to assume "this suite runs in a git
        // checkout". True for the core repository, and — with the ancestor rule —
        // also true for a snapshot that ships the core as a committed directory.
        $result = Updater::instance()->downloadUpdate('99.99.99');

        $this->assertFalse($result['success']);
        $this->assertMatchesRegularExpression('/git|update\.enabled/', $result['message']);
    }
}
