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
        if (is_dir($this->tmpDir . '/.git')) {
            rmdir($this->tmpDir . '/.git');
        }
        if (is_dir($this->tmpDir)) {
            rmdir($this->tmpDir);
        }
        parent::tearDown();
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
}
