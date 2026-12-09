<?php

declare(strict_types=1);

namespace gestalt\tests\core\update;

use gestalt\tests\TestCase;
use gestalt\UpdateBackup;
use gestalt\Updater;

/**
 * The backup seam, red-first: written against UpdateBackup before the class
 * existed (QUALITY-08 split 7 — every test below failed with "Class not
 * found" before the implementation). The behaviour net
 * (UpdateBackupBehaviourTest) pins the same contracts through Updater's
 * public API and must stay unchanged across the move; this file pins the
 * store's OWN surface — including the directory accessor the rollback guard
 * reads — and that the manager's public names delegate to it.
 *
 * The store writes where the manager wrote: the default backup directory is
 * BASE_PATH/.backups, derived exactly as Updater derived it (pure move). The
 * seeded/created backup directories are removed after each test, so the
 * rollback guard's world stays deterministic (tracked .htaccess only).
 */
class UpdateBackupTest extends TestCase
{
    private string $backupRoot;

    /** @var list<string> backup directories this test created, removed after */
    private array $createdBackups = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->backupRoot = (defined('BASE_PATH') ? BASE_PATH : dirname(__DIR__, 3))
            . DIRECTORY_SEPARATOR . '.backups';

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

        parent::tearDown();
    }

    public function testTheDirectoryIsTheBackupDirectoryTheManagerUsed(): void
    {
        // The derivation moved with the code — same BASE_PATH/.backups the
        // manager derived in its constructor (pure move, split 7).
        self::assertSame($this->backupRoot, (new UpdateBackup())->directory());
    }

    public function testTheStoreCreatesBackupAndListsItNewestFirst(): void
    {
        $store = new UpdateBackup();

        $path = $store->createBackup();
        $this->createdBackups[] = (string) $path;

        self::assertIsString($path);
        self::assertStringStartsWith($this->backupRoot . DIRECTORY_SEPARATOR . 'backup_', (string) $path);
        self::assertDirectoryExists($path . DIRECTORY_SEPARATOR . 'core');

        $older = $this->seedBackupDir('2099-01-01_00-00-00');
        $newer = $this->seedBackupDir('2099-01-03_00-00-00');

        $backups = $store->getBackups();

        self::assertContains($newer, $backups);
        self::assertContains($older, $backups);
        $sorted = $backups;
        rsort($sorted);
        self::assertSame($sorted, $backups, 'the list contract the panel reads: newest first');
    }

    public function testTheStoreRefusesAMissingBackupPath(): void
    {
        self::assertFalse(
            (new UpdateBackup())->restoreBackup($this->backupRoot . DIRECTORY_SEPARATOR . 'no-such-' . uniqid()),
            'a missing backup path is refused, never a silent success'
        );
    }

    public function testTheManagerDelegatesTheBackupNames(): void
    {
        // The public names stay on Updater — every call site (api/update/log.php,
        // api/update/rollback.php) reads through them — and they answer what
        // the store answers. One shared world, one agreement.
        $this->seedBackupDir('2099-01-02_00-00-00');

        self::assertSame(
            (new UpdateBackup())->getBackups(),
            Updater::instance()->getBackups(),
            'the manager lists what the store lists'
        );

        self::assertFalse(
            Updater::instance()->restoreBackup($this->backupRoot . DIRECTORY_SEPARATOR . 'no-such-' . uniqid()),
            'the manager refuses what the store refuses'
        );
    }

    /** A uniquely named, EMPTY backup directory under .backups/. */
    private function seedBackupDir(string $timestamp): string
    {
        $dir = $this->backupRoot . DIRECTORY_SEPARATOR . 'backup_' . $timestamp . '_' . substr(uniqid(), -6);
        mkdir($dir, 0755, true);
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
