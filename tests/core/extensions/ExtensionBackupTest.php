<?php

declare(strict_types=1);

namespace gestalt\tests\core\extensions;

use gestalt\ExtensionBackup;
use gestalt\tests\TestCase;

/**
 * The backup/tree seam of extension deletion, split out of
 * `ExtensionManager` (QUALITY-08 split #1 — pure move, no behaviour change).
 *
 * The seam was chosen by COHESION, not size: these four private methods changed
 * only for deletion reasons (backup layout, retention, tree walking), carried
 * only one dependency (`extensionsDir` for path derivation), and had exactly
 * one caller (`delete()`). `ExtensionDeleteTest` already pins the observable
 * delete behaviour end to end — that test runs UNCHANGED across the move and
 * is the characterization net; this file covers the seam directly so the
 * moved code has a home with named tests.
 */
final class ExtensionBackupTest extends TestCase
{
    private string $root = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = TESTS_DIR . '/tmp/q08-backup-' . uniqid();
        mkdir($this->root . '/extensions/demo-ext/nested', 0777, true);
        file_put_contents($this->root . '/extensions/demo-ext/extension.json', '{"slug":"demo-ext"}');
        file_put_contents($this->root . '/extensions/demo-ext/nested/deep.php', "<?php\n");
    }

    protected function tearDown(): void
    {
        $this->removeDir($this->root);
        parent::tearDown();
    }

    public function testBackupDirectoryHangsOffTheInstallRootNotTheExtensionsDir(): void
    {
        // The 2026 behaviour: `.backups/extensions` at BASE_PATH level, so a
        // web-served extensions/ tree never contains its own backups.
        $this->assertSame(
            $this->root . '/.backups/extensions',
            str_replace(DIRECTORY_SEPARATOR, '/', ExtensionBackup::directory($this->root . '/extensions'))
        );
    }

    public function testCreateLeavesATimestampedCopyWithIdenticalContent(): void
    {
        $path = ExtensionBackup::create(
            $this->root . '/extensions',
            'demo-ext',
            $this->root . '/extensions/demo-ext'
        );

        $this->assertStringContainsString('/demo-ext_', str_replace(DIRECTORY_SEPARATOR, '/', $path));
        $this->assertFileExists($path . '/extension.json');
        $this->assertStringEqualsFile($path . '/nested/deep.php', "<?php\n");
    }

    public function testCreateSurvivesAMissingSourceAndReportsTheIntendedPath(): void
    {
        // Deletion must not be blocked by a failed backup — the shipped shape
        // logs and continues. The path is still the intended one so the log
        // line points at where the backup WOULD be.
        $path = ExtensionBackup::create(
            $this->root . '/extensions',
            'gone-ext',
            $this->root . '/extensions/gone-ext'
        );

        $this->assertStringContainsString('gone-ext_', $path);
        clearstatcache();
        $this->assertFileDoesNotExist($path, 'a failed copy must not leave a partial tree the caller might trust');
    }

    public function testCopyTreeAndDeleteTreeRoundTrip(): void
    {
        $dest = $this->root . '/copied';
        $this->assertTrue(ExtensionBackup::copyTree($this->root . '/extensions/demo-ext', $dest));
        $this->assertStringEqualsFile($dest . '/nested/deep.php', "<?php\n");

        $this->assertTrue(ExtensionBackup::deleteTree($dest));
        clearstatcache();
        $this->assertDirectoryDoesNotExist($dest);

        $this->assertFalse(ExtensionBackup::deleteTree($dest . '/nothing'), 'deleting what is not there is false, not fatal');
        $this->assertFalse(ExtensionBackup::copyTree($dest, $this->root . '/nope'), 'copying what is not there is false');
    }

    public function testCleanupTrimsOldBackupsToTheRetentionCount(): void
    {
        $dir = ExtensionBackup::directory($this->root . '/extensions');
        mkdir($dir, 0777, true);
        for ($i = 1; $i <= 14; $i++) {
            mkdir(sprintf('%s/demo-ext_2026-01-%02d_00-00-00', $dir, $i), 0777, true);
        }

        ExtensionBackup::cleanup($this->root . '/extensions');

        $kept = array_values(array_filter(scandir($dir) ?: [], static fn (string $e): bool => $e !== '.' && $e !== '..'));
        // BackupCleanup's own retention is tested in BackupCleanupTest; this
        // pins that the seam calls it against THIS directory with a real cap.
        $this->assertLessThanOrEqual(10, count($kept), 'cleanup must trim toward the retention count');
        $this->assertNotEmpty($kept, 'cleanup must not empty the backup set entirely');
    }

    private function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        ) as $item) {
            $item->isDir() ? @rmdir($item->getPathname()) : @unlink((string) $item->getPathname());
        }
        @rmdir($dir);
    }
}
