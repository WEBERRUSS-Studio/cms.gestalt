<?php

declare(strict_types=1);

namespace gestalt\tests\core\utils;

use gestalt\BackupCleanup;
use PHPUnit\Framework\TestCase;

/**
 * C21: the retention contract of BackupCleanup, measured.
 *
 * Two promises the implementation did not keep:
 *  - `maxCount` is documented as per type, but was counted across the whole
 *    directory. In the extension-delete backup path one directory holds one
 *    type per
 *    extension, so a busy extension's churn deleted another extension's last restore
 *    point.
 *  - a delete that failed halfway left a partial husk under the ORIGINAL backup
 *    name, reported as neither deleted nor kept. A backup that is neither
 *    restorable nor gone is the worst state this utility can produce.
 */
class BackupCleanupTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/gestalt-backup-cleanup-' . uniqid();
        mkdir($this->dir, 0777, true);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*') ?: [] as $top) {
            if (is_dir($top)) {
                @chmod($top, 0700);
                self::deleteTree($top);
            } else {
                @unlink($top);
            }
        }
        @rmdir($this->dir);
    }

    private function deleteTree(string $path): void
    {
        foreach (array_diff(scandir($path), ['.', '..']) ?: [] as $item) {
            $full = $path . '/' . $item;
            if (is_dir($full)) {
                @chmod($full, 0700);
                self::deleteTree($full);
            } else {
                @unlink($full);
            }
        }
        @rmdir($path);
    }

    /** Create a backup directory that matches the expected name format. */
    private function makeBackup(string $name, int $ageSeconds = 0): string
    {
        $path = $this->dir . '/' . $name;
        mkdir($path, 0777, true);
        file_put_contents($path . '/payload.txt', $name);
        // mtime decides the order, so set it last.
        touch($path, time() - $ageSeconds);
        return $path;
    }

    public function testMaxCountRetainsPerTypeNotPerDirectory(): void
    {
        for ($i = 1; $i <= 3; $i++) {
            $this->makeBackup("alpha_2026-01-0{$i}_10-00-00", 300 - $i * 60);
            $this->makeBackup("beta_2026-01-0{$i}_11-00-00", 300 - $i * 60);
        }

        $result = BackupCleanup::cleanupBackups($this->dir, 2, 3650);

        $kept = array_map('basename', $result['kept']);
        sort($kept);
        $this->assertSame(
            [
                'alpha_2026-01-02_10-00-00',
                'alpha_2026-01-03_10-00-00',
                'beta_2026-01-02_11-00-00',
                'beta_2026-01-03_11-00-00',
            ],
            $kept,
            'maxCount=2 must retain the two newest of EVERY type, not the two newest in the directory'
        );
        $this->assertCount(2, $result['deleted']);
        $this->assertSame([], $result['errors']);
    }

    public function testTheNewestBackupOfEveryTypeSurvivesAnAgeSweep(): void
    {
        $this->makeBackup('alpha_2026-01-01_10-00-00', 400 * 86400);
        $this->makeBackup('beta_2026-01-02_10-00-00', 400 * 86400);

        $result = BackupCleanup::cleanupBackups($this->dir, 10, 30);

        $kept = array_map('basename', $result['kept']);
        sort($kept);
        $this->assertSame(
            ['alpha_2026-01-01_10-00-00', 'beta_2026-01-02_10-00-00'],
            $kept,
            'at least one backup per type must survive, otherwise a type can be wiped entirely'
        );
    }

    public function testAFailedDeleteLeavesNothingHalfGoneUnderTheOriginalName(): void
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            $this->markTestSkipped('chmod cannot block a delete for root');
        }

        // Two backups: the older one is the delete candidate.
        $victim = $this->makeBackup('alpha_2026-01-01_10-00-00', 600);
        // A subdirectory that refuses unlink() inside it.
        mkdir($victim . '/locked', 0777, true);
        file_put_contents($victim . '/locked/data.bin', 'do not lose me');
        chmod($victim . '/locked', 0500); // r-x: unlink inside is refused
        // Adding content moved the victim's mtime — put it back, or it becomes the
        // newest backup and is never a delete candidate.
        touch($victim, time() - 600);
        $this->makeBackup('alpha_2026-01-02_10-00-00', 10);

        $result = BackupCleanup::cleanupBackups($this->dir, 1, 3650);

        $this->assertNotEmpty($result['errors'], 'a blocked delete must be reported');
        $this->assertDirectoryDoesNotExist(
            $victim,
            'the original backup name must be gone before any byte of it is removed'
        );

        $markers = array_values(array_filter(
            glob($this->dir . '/*') ?: [],
            static fn (string $p): bool => (bool) preg_match('/\.removing-[\d-]+$/', $p)
        ));
        $this->assertCount(1, $markers, 'the remainder must live under a removal marker, not under the backup name');
        $this->assertFileExists(
            $markers[0] . '/locked/data.bin',
            'the part that could not be deleted must still be there'
        );
        $this->assertStringContainsString(basename($markers[0]), $result['errors'][0]);
    }

    public function testARemovalMarkerFromAnEarlierRunIsSweptLater(): void
    {
        $marker = $this->dir . '/alpha_2026-01-01_10-00-00.removing-123';
        mkdir($marker, 0777, true);
        file_put_contents($marker . '/leftover.txt', 'x');

        BackupCleanup::cleanupBackups($this->dir, 10, 3650);

        $this->assertDirectoryDoesNotExist($marker, 'a leftover marker must be retried, not accumulated');
    }

    public function testNamesOutsideTheBackupFormatAreNeverTouched(): void
    {
        $stray = $this->dir . '/not-a-backup';
        mkdir($stray, 0777, true);
        file_put_contents($stray . '/keep.txt', 'keep');

        $result = BackupCleanup::cleanupBackups($this->dir, 0, 0);

        $this->assertDirectoryExists($stray);
        $this->assertSame([], $result['deleted']);
    }
}
