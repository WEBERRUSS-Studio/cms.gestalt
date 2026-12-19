<?php

declare(strict_types=1);

namespace gestalt\tests\core\update;

use gestalt\UpdateBackup;
use gestalt\Updater;
use gestalt\tests\TestCase;

/**
 * The backup-seam behaviour, pinned through Updater's PUBLIC API (plus the
 * createBackup helper — see below) — the characterisation net
 * QUALITY-08 split 7 needs before the backup tree ops move (row subtask 2:
 * coverage here is zero, measured — no test reached createBackup,
 * restoreBackup, rollback or getBackups before this file). Written FIRST and
 * green on the untouched main; after the move the net is unchanged except the
 * createBackup helper's retarget to the store — it predicted exactly this
 * ("After the split this helper lands on UpdateBackup"). The manager's
 * private delegator went with the apply side (QUALITY-08 apply-side cut: its
 * only caller moved), and the store's method is public, so the helper calls
 * it directly — the reflection that ARCH-01-era code needed is gone.
 *
 * What is pinned, and why it is safe on a live installation:
 *  - the snapshot layout (what a backup carries: the software tree, the
 *    version file, the config when one exists);
 *  - the round trip: a backed-up file that is then modified comes back —
 *    the promise the whole seam exists for;
 *  - the rollback orchestration: latest backup wins, the event is logged,
 *    and the guard answers when there is nothing to roll back to.
 *
 * The seeded backup directories are EMPTY on purpose: rollback/restore walk
 * them and copy nothing (the live tree is untouched), which is what makes
 * the rollback tests safe without a BASE_PATH sandbox — there is none
 * (measured: TestEnvironment sandboxes content dirs, not BASE_PATH).
 *
 * Ambient-state pins, the QUALITY-26 lesson: the update log is saved and
 * restored per test (the file is ambient and gitignored), the backup
 * directories are uniquely named and removed after, and the
 * "no backup exists" guard is deterministic because .backups/ carries a
 * tracked .htaccess and nothing else in every checkout. The round-trip's
 * write target (core/version.php) is saved and restored per test as well —
 * a failed or interrupted run must not leave its marker in the tree
 * (measured once: it did, and the next run then pinned the dirtied world).
 * Since SEC-13 the round-trip's restore also re-writes the backup's root
 * files (index.php, .htaccess, nginx.conf, composer.json) into the live
 * checkout — measured inert: the checkout carries exactly those files, and
 * the restore copies the tree's own bytes back byte-identical (git status
 * clean after the suite, verified at the SEC-13 branch).
 */
class UpdateBackupBehaviourTest extends TestCase
{
    private string $baseDir;
    private string $backupRoot;

    /** @var list<string> backup directories this test created, removed after */
    private array $createdBackups = [];

    /** @var string|null the log file's content before the test, null = absent */
    private ?string $savedLog = null;

    /** @var string|null the round-trip target's content before the test */
    private ?string $savedVersionFile = null;

    /** @var list<string> files a restore wrote into the live tree, removed after */
    private array $restoredMarkers = [];

    private string $logFile;

    private string $versionFile;

    protected function setUp(): void
    {
        parent::setUp();

        $this->baseDir = defined('BASE_PATH') ? BASE_PATH : dirname(__DIR__, 3);
        $this->backupRoot = $this->baseDir . DIRECTORY_SEPARATOR . '.backups';
        $this->logFile = $this->baseDir . DIRECTORY_SEPARATOR . '.logs' . DIRECTORY_SEPARATOR . 'updates.json';
        $this->versionFile = $this->baseDir . DIRECTORY_SEPARATOR . 'core' . DIRECTORY_SEPARATOR . 'version.php';

        $this->savedLog = is_file($this->logFile) ? (string) file_get_contents($this->logFile) : null;
        $this->savedVersionFile = is_file($this->versionFile)
            ? (string) file_get_contents($this->versionFile)
            : null;

        if (!is_dir($this->backupRoot)) {
            @mkdir($this->backupRoot, 0755, true);
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->createdBackups as $dir) {
            $this->removeTree($dir);
        }
        $this->createdBackups = [];

        if ($this->savedLog === null) {
            @unlink($this->logFile);
        } else {
            file_put_contents($this->logFile, $this->savedLog);
        }

        // The round-trip test writes to the live tree by design — a failed or
        // interrupted run must not leave the marker behind (measured: it did,
        // once, via a typo'd assertion that died between write and restore,
        // and the next run then faithfully pinned the dirtied world). The
        // target is restored unconditionally, so the net is hermetic.
        if ($this->savedVersionFile !== null) {
            file_put_contents($this->versionFile, $this->savedVersionFile);
        }

        // Same logic for the rollback test's observable markers: a restore
        // that wrote them into the live tree leaves no trace, failed or not.
        foreach ($this->restoredMarkers as $marker) {
            @unlink($marker);
        }
        $this->restoredMarkers = [];

        parent::tearDown();
    }

    public function testCreateBackupSnapshotsTheSoftwareTree(): void
    {
        $path = $this->createBackup();

        self::assertIsString($path, 'a backup of a valid tree returns its path');
        $this->createdBackups[] = $path;
        self::assertStringStartsWith($this->backupRoot . DIRECTORY_SEPARATOR . 'backup_', (string) $path);

        // The layout: the software tree, dir by dir.
        foreach (['core', 'api', 'panel', 'site'] as $dir) {
            self::assertDirectoryExists(
                $path . DIRECTORY_SEPARATOR . $dir,
                "the backup must carry $dir/"
            );
        }

        // The version file is tracked, so it exists in every checkout: it must
        // be in the backup. The config file is gitignored (ambient): its copy
        // is pinned only where the file exists — the branch is measured, the
        // assertion is conditional on purpose.
        self::assertFileExists($path . DIRECTORY_SEPARATOR . 'core' . DIRECTORY_SEPARATOR . 'version.php');
        if (is_file($this->baseDir . DIRECTORY_SEPARATOR . 'site' . DIRECTORY_SEPARATOR . 'config.php')) {
            self::assertFileExists($path . DIRECTORY_SEPARATOR . 'site' . DIRECTORY_SEPARATOR . 'config.php');
        }

        // The backup tree must never carry the backups themselves.
        self::assertDirectoryDoesNotExist($path . DIRECTORY_SEPARATOR . '.backups');

        // The root files a release also swaps: in the scope, or a rollback
        // after the swap restores a version mix (SEC-13).
        foreach (['index.php', '.htaccess', 'nginx.conf', 'composer.json'] as $rootFile) {
            self::assertFileExists(
                $path . DIRECTORY_SEPARATOR . $rootFile,
                "the backup must carry {$rootFile} — the rollback restores the whole swap, not half of it"
            );
        }
    }

    public function testTheRoundTripRestoresWhatTheBackupTook(): void
    {
        // The promise the seam exists for: modify what was backed up, restore,
        // the file comes back byte-identical. The target is core/version.php —
        // the constant it defines is already loaded, so the modification is
        // inert for the running process, and the restore puts it back.
        $path = $this->createBackup();
        $this->createdBackups[] = $path;

        $target = $this->versionFile;
        $before = hash_file('sha256', $target);
        self::assertIsString($before);

        $content = (string) file_get_contents($target);
        file_put_contents($target, $content . "\n// update-backup-net marker\n");
        self::assertNotSame($before, hash_file('sha256', $target), 'the marker must land for the test to mean anything');

        self::assertTrue(Updater::instance()->restoreBackup($path));
        self::assertSame($before, hash_file('sha256', $target), 'the restore must bring the file back byte-identical');
    }

    public function testRestoreRefusesAMissingBackupAndAcceptsAnEmptyOne(): void
    {
        self::assertFalse(
            Updater::instance()->restoreBackup($this->backupRoot . DIRECTORY_SEPARATOR . 'no-such-' . uniqid()),
            'a missing backup path is refused, never a silent success'
        );

        // An empty backup directory: the walk finds nothing to copy and the
        // restore still succeeds (the live tree is untouched — nothing is
        // copied FROM the empty directories).
        $empty = $this->seedBackupDir('2099-01-01_00-00-00');
        self::assertTrue(Updater::instance()->restoreBackup($empty));
    }

    public function testRollbackPicksTheLatestBackupAndLogsIt(): void
    {
        // Two seeded backups, each carrying a MARKER in its core/ tree; the
        // lexicographically greatest name is the latest (rsort on the names) —
        // 2099 sorts above any real timestamp, so the pick is deterministic
        // against whatever else lives in .backups/ on this machine. The marker
        // makes the pick OBSERVABLE: the latest backup's marker lands in the
        // tree, the older one's does not (an empty-backup pick would restore
        // nothing and prove nothing).
        $this->seedBackupDir('2099-01-01_00-00-00', 'older');
        $latest = $this->seedBackupDir('2099-01-02_00-00-00', 'latest');

        // Both marker paths are registered for cleanup up front: whichever
        // backup the restore picks, the marker it writes into the live tree
        // is removed after the test (a wrong pick must not leave a trace).
        foreach (['older', 'latest'] as $which) {
            $this->restoredMarkers[] = $this->baseDir . DIRECTORY_SEPARATOR . 'core'
                . DIRECTORY_SEPARATOR . "rollback-$which-marker.txt";
        }

        $result = Updater::instance()->rollback('9.9.9-net-test');

        self::assertTrue($result['success']);
        self::assertSame('Rolled back successfully.', $result['message']);

        // The latest backup was the one restored — its marker is in the tree.
        self::assertFileExists(
            $this->baseDir . DIRECTORY_SEPARATOR . 'core' . DIRECTORY_SEPARATOR . 'rollback-latest-marker.txt',
            'the latest backup is the one restored'
        );
        self::assertFileDoesNotExist(
            $this->baseDir . DIRECTORY_SEPARATOR . 'core' . DIRECTORY_SEPARATOR . 'rollback-older-marker.txt'
        );

        // The event is recorded: the log's last entry is this rollback.
        $log = Updater::instance()->getUpdateLog();
        $last = $log[count($log) - 1] ?? null;
        self::assertIsArray($last);
        self::assertSame('rollback', $last['status']);
        self::assertSame('9.9.9-net-test', $last['version']);

        // The seeded backup directories are untouched by the restore.
        self::assertDirectoryExists($latest);
    }

    public function testTheRollbackGuardAnswersWhenNoBackupExists(): void
    {
        // Deterministic in every checkout: .backups/ carries a tracked
        // .htaccess and no backup_* entry (measured), and this file's seeded
        // dirs are removed after each test.
        $result = Updater::instance()->rollback('9.9.9-net-test');

        self::assertFalse($result['success']);
        self::assertSame('No backups available for rollback.', $result['message']);
    }

    public function testGetBackupsListsNewestFirst(): void
    {
        $older = $this->seedBackupDir('2099-01-01_00-00-00');
        $newer = $this->seedBackupDir('2099-01-03_00-00-00');

        $backups = Updater::instance()->getBackups();

        self::assertContains($newer, $backups);
        self::assertContains($older, $backups);
        // The whole list is sorted descending — the contract the panel reads.
        $sorted = $backups;
        rsort($sorted);
        self::assertSame($sorted, $backups);
    }

    // ── helpers ───────────────────────────────────────────────────────────

    /**
     * createBackup() lives on the store — UpdateBackup, the seam split 7
     * extracted; the manager's private delegator went with the apply side
     * (QUALITY-08 apply-side cut: its only caller, applyUpdate, moved to
     * UpdateApplier, which owns the store). This helper predicted the
     * retarget: "After the split this helper lands on UpdateBackup". The
     * store's method is public, so the net calls it directly — no
     * reflection, and the derivation is the same one the manager used
     * (BASE_PATH/.backups, UpdateBackup's constructor).
     */
    private function createBackup(): string|false
    {
        return (new UpdateBackup())->createBackup();
    }

    /**
     * A uniquely named backup directory under .backups/. With a marker, the
     * directory carries core/<marker>-marker.txt — the rollback test needs a
     * backup whose restore is OBSERVABLE (an empty backup restores nothing
     * visible, so it cannot prove which one was picked).
     */
    private function seedBackupDir(string $timestamp, ?string $marker = null): string
    {
        $dir = $this->backupRoot . DIRECTORY_SEPARATOR . 'backup_' . $timestamp . '_' . substr(uniqid(), -6);
        mkdir($dir, 0755, true);
        if ($marker !== null) {
            mkdir($dir . DIRECTORY_SEPARATOR . 'core', 0755, true);
            file_put_contents($dir . DIRECTORY_SEPARATOR . 'core' . DIRECTORY_SEPARATOR . "rollback-$marker-marker.txt", $marker);
        }
        $this->createdBackups[] = $dir;
        return $dir;
    }

    private function removeTree(string $dir): void
    {
        if (!is_dir($dir)) {
            @unlink($dir);
            return;
        }
        foreach (array_diff(scandir($dir) ?: [], ['.', '..']) as $entry) {
            $path = $dir . DIRECTORY_SEPARATOR . $entry;
            is_dir($path) && !is_link($path) ? $this->removeTree($path) : @unlink($path);
        }
        @rmdir($dir);
    }
}
