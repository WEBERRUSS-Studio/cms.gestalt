<?php

declare(strict_types=1);

namespace gestalt\tests\core\cli;

use gestalt\CLI\Commands;
use gestalt\CLI\Console;
use gestalt\tests\TestCase;

/**
 * The update:* family — the operator-side update path (OPR-03, Decision 0060
 * E5). These commands drive the same applier the web updater uses; the tests
 * pin the operator's switches and the refusal paths, never a real apply (the
 * suite's default config has update.enabled off, so applyUpdate() is never
 * reached — Decision 0014: scratch paths only).
 */
final class UpdateCommandTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        require_once BASE_PATH . '/cli/bootstrap.php';
    }

    public function testStatusReportsTheVersionAndTheSwitch(): void
    {
        [$exit, $out] = $this->runCli('update:status');

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('Version:', $out);
        $this->assertStringContainsString('update.enabled:', $out);
        $this->assertStringContainsString('Self-update:', $out);
    }

    public function testApplyWithoutAVersionIsAUsageError(): void
    {
        [$exit, , $err] = $this->runCli('update:apply');

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('Usage: update:apply', $err);
    }

    public function testApplyIsBlockedWhenTheSwitchIsOff(): void
    {
        // The suite's default config leaves update.enabled off, so the
        // operator switch refuses before the applier (and any channel) is
        // touched — the CLI surfaces the reason, the applier never runs.
        [$exit, , $err] = $this->runCli('update:apply', '99.99.99');

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('blocked', $err);
    }

    public function testRollbackWithoutABackupReportsCleanly(): void
    {
        // A scratch install has no backups; the rollback refuses with a
        // message rather than failing opaquely.
        [$exit, , $err] = $this->runCli('update:rollback');

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('Rollback failed', $err);
    }

    public function testApplyDownloadsBeforeItApplies(): void
    {
        // REL-03 rehearsal defect: the applier applies STAGED bytes, and the
        // CLI never fetched them — a fresh install answered "Download it
        // first" with no door to do the download. The CLI leg itself cannot
        // run here (this tree IS a git checkout — the block the command
        // correctly reports; the fresh non-git install of the drill measured
        // the full download → verify → swap instead). The seam pinned here is
        // that the operator's download door exists and answers a refusal in
        // words when the platform is unreachable.
        $updater = \gestalt\Updater::instance();

        $result = $updater->downloadUpdate('99.99.99');

        $this->assertFalse($result['success']);
        $this->assertStringNotContainsString('Download it first', $result['message']);
    }

    /** @return array{0: int, 1: string, 2: string} */
    private function runCli(string ...$argv): array
    {
        $out = fopen('php://memory', 'r+');
        $err = fopen('php://memory', 'r+');

        $commands = new Commands();
        foreach ([
            new \gestalt\CLI\UpdateStatusCommand(),
            new \gestalt\CLI\UpdateCheckCommand(),
            new \gestalt\CLI\UpdateApplyCommand(),
            new \gestalt\CLI\UpdateRollbackCommand(),
        ] as $command) {
            $commands->register($command);
        }

        $exit = (new Console($commands, $out, $err))->run(array_merge(['gestalt'], $argv));
        rewind($out);
        rewind($err);
        $outText = (string) stream_get_contents($out);
        $errText = (string) stream_get_contents($err);
        fclose($out);
        fclose($err);
        return [$exit, $outText, $errText];
    }
}
