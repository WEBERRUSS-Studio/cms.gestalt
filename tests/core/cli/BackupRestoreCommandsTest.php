<?php

declare(strict_types=1);

namespace gestalt\tests\core\cli;

use gestalt\CLI\Commands;
use gestalt\CLI\Console;
use PHPUnit\Framework\TestCase;

/**
 * backup and restore — one policy, two doors.
 *
 * The backup policy of this product is `bin/backup.sh` (rotation, off-site
 * remote, lock/cache exclusion — all pinned by BackupScriptTest). The CLI
 * does NOT grow a second archiver: `gestalt backup <target>` runs the
 * shipped script. `restore` is the documented drill turned into a checked
 * act: the archive is listed first, and extraction needs an explicit
 * --yes because it writes over an install.
 */
final class BackupRestoreCommandsTest extends TestCase
{
    /** @var resource */
    private $out;
    /** @var resource */
    private $err;

    private string $dir;
    private array $envBackup = [];

    protected function setUp(): void
    {
        // The command classes live next to the entry point (cli/commands/) and
        // load through the same bootstrap the binary uses.
        require_once BASE_PATH . '/cli/bootstrap.php';
        $this->out = fopen('php://memory', 'r+');
        $this->err = fopen('php://memory', 'r+');
        $this->dir = sys_get_temp_dir() . '/gestalt-clibackup-' . uniqid('', true);
        mkdir($this->dir . '/app/content/collections/news', 0755, true);
        mkdir($this->dir . '/app/uploads', 0755, true);
        mkdir($this->dir . '/app/site', 0755, true);
        file_put_contents($this->dir . '/app/content/collections/news/one.md', "---\ntitle: One\n---\n");
        file_put_contents($this->dir . '/app/uploads/photo.jpg', 'x');
        file_put_contents($this->dir . '/app/site/config.php', "<?php\nreturn [];\n");
    }

    protected function tearDown(): void
    {
        fclose($this->out);
        fclose($this->err);
        foreach ($this->envBackup as $key => $value) {
            if ($value === false) {
                putenv($key);
            } else {
                putenv($key . '=' . $value);
            }
        }
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    private function runCli(string ...$argv): array
    {
        $commands = new Commands();
        $commands->register(new \gestalt\CLI\BackupCommand());
        $commands->register(new \gestalt\CLI\RestoreCommand());
        $exit = (new Console($commands, $this->out, $this->err))->run(array_merge(['gestalt'], $argv));
        rewind($this->out);
        rewind($this->err);
        return [$exit, (string) stream_get_contents($this->out), (string) stream_get_contents($this->err)];
    }

    private function putenvScratch(string $key, string $value): void
    {
        if (!array_key_exists($key, $this->envBackup)) {
            $this->envBackup[$key] = getenv($key);
        }
        putenv($key . '=' . $value);
    }

    public function testBackupProducesAnArchiveThroughTheShippedScript(): void
    {
        $this->putenvScratch('GESTALT_BACKUP_APP_DIR', $this->dir . '/app');
        $this->putenvScratch('GESTALT_BACKUP_STATUS_DIR', $this->dir . '/status');

        [$exit] = $this->runCli('backup', $this->dir . '/backups');

        $this->assertSame(0, $exit);
        $archives = glob($this->dir . '/backups/daily/*.tar.gz');
        $this->assertNotCount(0, $archives, 'the script must leave a daily archive');
    }

    public function testBackupWithoutATargetIsRefused(): void
    {
        [$exit, , $err] = $this->runCli('backup');

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('target', $err);
    }

    public function testRestoreWithoutTheYesFlagWritesNothing(): void
    {
        $archive = $this->makeArchive();
        $into = $this->dir . '/restore-target';
        mkdir($into, 0755, true);

        [$exit, , $err] = $this->runCli('restore', '--archive=' . $archive, '--into=' . $into);

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('--yes', $err);
        $this->assertSame([], scandir($into) === ['.', '..'] ? [] : array_diff(scandir($into), ['.', '..']));
    }

    public function testRestoreWithTheYesFlagExtractsTheArchive(): void
    {
        $archive = $this->makeArchive();
        $into = $this->dir . '/restore-target';
        mkdir($into, 0755, true);

        [$exit, $out] = $this->runCli('restore', '--archive=' . $archive, '--into=' . $into, '--yes');

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('hello.txt', $out);
        $this->assertFileExists($into . '/hello.txt');
        $this->assertSame('content', file_get_contents($into . '/hello.txt'));
    }

    public function testAMissingArchiveIsRefusedBeforeAnyQuestion(): void
    {
        [$exit, , $err] = $this->runCli('restore', '--archive=' . $this->dir . '/nope.tar.gz', '--yes');

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('not found', $err);
    }

    private function makeArchive(): string
    {
        $stage = $this->dir . '/stage';
        mkdir($stage, 0755, true);
        file_put_contents($stage . '/hello.txt', 'content');
        $archive = $this->dir . '/fixture.tar.gz';
        exec('tar -czf ' . escapeshellarg($archive) . ' -C ' . escapeshellarg($stage) . ' hello.txt');
        return $archive;
    }
}
