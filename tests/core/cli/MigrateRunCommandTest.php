<?php

declare(strict_types=1);

namespace gestalt\tests\core\cli;

use gestalt\CLI\Commands;
use gestalt\CLI\Console;
use gestalt\CLI\DoctorChecks;
use PHPUnit\Framework\TestCase;

/**
 * The git-deploy path's migration door (UPDATE-03, Decision 0086).
 *
 * The assessment measured the dead promise: the core Migrator's one call
 * site is the ZIP applier's finish step, which refuses git installs — yet
 * the runbook and the developer guide promised the same Migrator runs after
 * a git pull. The decision takes both doors: `migrate:run` is the named act
 * (exit 0 converged / 1 failed, OPR-08's truthfulness discipline), the doctor
 * gate is the truth, and `update:status` names the debt before it runs.
 *
 * The pending rule converges the record to the tree: after a pull the
 * pre-pull version is unrecoverable, so pending(0, currentCode) expresses
 * "no known anchor" and the migration convention (idempotent,
 * record-after-success) is the control that makes convergence safe. The
 * fixtures pin the rule's three edges — a migration inside the window runs
 * and records, one above the installed version code never runs, and a
 * failure stops the chain with the ones before it recorded.
 */
final class MigrateRunCommandTest extends TestCase
{
    /** @var resource */
    private $out;

    /** @var resource */
    private $err;

    private string $root = '';

    protected function setUp(): void
    {
        require_once BASE_PATH . '/cli/bootstrap.php';
        $this->out = fopen('php://memory', 'r+');
        $this->err = fopen('php://memory', 'r+');

        $this->root = sys_get_temp_dir() . '/gestalt-cli-migrate-' . uniqid('', true);
        mkdir($this->root . '/core/migrations', 0777, true);
        mkdir($this->root . '/content', 0777, true);
    }

    protected function tearDown(): void
    {
        fclose($this->out);
        fclose($this->err);
        $this->removeDir($this->root);
    }

    // --- the act: migrate:run -------------------------------------------------

    public function testRunAppliesPendingMigrationsAndRecordsThem(): void
    {
        $this->plantMigration('50_to_60-fixture-marker.php');

        [$exit, $out] = $this->runCli('migrate:run', '--root=' . $this->root);

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('50_to_60-fixture-marker', $out);
        $this->assertFileExists($this->root . '/content/marker.txt', 'the migration itself ran');
        $record = json_decode((string) file_get_contents($this->root . '/content/.migrations.json'), true);
        $this->assertIsArray($record);
        $this->assertArrayHasKey('50_to_60-fixture-marker', $record['applied'] ?? []);
    }

    public function testRunIsIdempotentThroughTheRecord(): void
    {
        $this->plantMigration('50_to_60-fixture-marker.php');

        [$exit1] = $this->runCli('migrate:run', '--root=' . $this->root);
        [$exit2, $out2] = $this->runCli('migrate:run', '--root=' . $this->root);

        $this->assertSame(0, $exit1);
        $this->assertSame(0, $exit2);
        $this->assertStringContainsString('nothing pending', $out2);
        // The fixture appends — one line proves the migration ran exactly once.
        $lines = array_filter(explode("\n", (string) file_get_contents($this->root . '/content/marker.txt')));
        $this->assertCount(1, $lines, 'the recorded migration never runs again');
    }

    public function testRunSkipsMigrationsAboveTheInstalledVersion(): void
    {
        // The suite runs GESTALT_VERSION_CODE 100 (0.1.0): a migration whose
        // target sits above it belongs to a future pull and must stay inert —
        // the shipped reference migration's 10200→10201 window is the same
        // shape on the 0.x line (measured, its own docblock says so).
        $this->plantMigration('150_to_160-fixture-future.php');

        [$exit, $out] = $this->runCli('migrate:run', '--root=' . $this->root);

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('nothing pending', $out);
        $this->assertFileDoesNotExist($this->root . '/content/future-marker.txt');
        $this->assertFileDoesNotExist($this->root . '/content/.migrations.json');
    }

    public function testRunStopsAtTheFirstFailureAndNamesIt(): void
    {
        $this->plantMigration('50_to_60-fixture-marker.php');
        $this->plantMigration('70_to_80-fixture-fail.php');

        [$exit, $out, $err] = $this->runCli('migrate:run', '--root=' . $this->root);

        $this->assertSame(1, $exit, 'a failed migration is a non-zero answer, never a green lie');
        $this->assertStringContainsString('70_to_80-fixture-fail', $out . $err);
        $record = json_decode((string) file_get_contents($this->root . '/content/.migrations.json'), true);
        $applied = $record['applied'] ?? [];
        $this->assertArrayHasKey('50_to_60-fixture-marker', $applied, 'the ones before the failure stay recorded');
        $this->assertArrayNotHasKey('70_to_80-fixture-fail', $applied, 'the failed one stays unrecorded');
    }

    public function testCorruptRecordIsNamedLoudlyAndConverges(): void
    {
        // QUALITY-75's posture on the door: the record is unreadable — the
        // doubt is named, idempotence is the control, the run still converges.
        $this->plantMigration('50_to_60-fixture-marker.php');
        file_put_contents($this->root . '/content/.migrations.json', 'not json at all');

        [$exit, $out] = $this->runCli('migrate:run', '--root=' . $this->root);

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('not readable as JSON', $out);
        $this->assertStringContainsString('50_to_60-fixture-marker', $out);
        $record = json_decode((string) file_get_contents($this->root . '/content/.migrations.json'), true);
        $this->assertArrayHasKey('50_to_60-fixture-marker', $record['applied'] ?? []);
    }

    public function testRunOnAMissingRootIsARefusal(): void
    {
        [$exit, , $err] = $this->runCli('migrate:run', '--root=' . $this->root . '/does-not-exist');

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('does not exist', $err);
    }

    // --- the truth: the shared predicate --------------------------------------

    public function testMigrationStateNamesPendingIdsAndFailsTheGate(): void
    {
        $this->plantMigration('50_to_60-fixture-marker.php');

        $state = DoctorChecks::migrationState($this->root);

        $this->assertFalse($state['ok'], 'an install whose record lags its tree is not healthy');
        $this->assertSame(['50_to_60-fixture-marker'], $state['pending']);
        $this->assertStringContainsString('50_to_60-fixture-marker', implode(' ', $state['lines']));
        $this->assertStringContainsString('migrate:run', implode(' ', $state['lines']), 'the line names the repair');
    }

    public function testMigrationStateAnswersOKWhenTheRecordMatches(): void
    {
        $state = DoctorChecks::migrationState($this->root);

        $this->assertTrue($state['ok']);
        $this->assertSame([], $state['pending']);
    }

    // --- the debt seen before the act: update:status ---------------------------

    public function testStatusNamesTheMigrationState(): void
    {
        // The suite root's own state, read-only: the shipped reference
        // migration's window (10200→10201) sits above the 0.x codes, so the
        // install it stands on answers "none pending" — the line exists and
        // tells the truth either way.
        [$exit, $out] = $this->runCli('update:status');

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('Migrations:', $out);
    }

    // --- fixtures ---------------------------------------------------------------

    /**
     * Plant a migration file in the scratch root. The three shapes the row's
     * tests need: marker (appends — the idempotence witness), future (target
     * above the installed code), fail (throws — the chain stops).
     */
    private function plantMigration(string $name): void
    {
        $body = <<<'PHP'
<?php

return function (string $basePath): void {
    $marker = $basePath . DIRECTORY_SEPARATOR . 'content' . DIRECTORY_SEPARATOR . '%MARKER%';
    $existing = is_file($marker) ? (string) file_get_contents($marker) : '';
    file_put_contents($marker, $existing . "applied\n");
};

PHP;
        if ($name === '70_to_80-fixture-fail.php') {
            $body = <<<'PHP'
<?php

return function (string $basePath): void {
    throw new \RuntimeException('fixture failure — the chain must stop here');
};

PHP;
        }

        $marker = str_contains($name, 'future') ? 'future-marker.txt' : 'marker.txt';
        file_put_contents(
            $this->root . '/core/migrations/' . $name,
            str_replace('%MARKER%', $marker, $body)
        );
    }

    /** @return array{0: int, 1: string, 2: string} */
    private function runCli(string ...$argv): array
    {
        rewind($this->out);
        rewind($this->err);
        ftruncate($this->out, 0);
        ftruncate($this->err, 0);

        $commands = new Commands();
        foreach ([
            new \gestalt\CLI\MigrateRunCommand(),
            new \gestalt\CLI\UpdateStatusCommand(),
        ] as $command) {
            $commands->register($command);
        }

        $exit = (new Console($commands, $this->out, $this->err))->run(array_merge(['gestalt'], $argv));
        rewind($this->out);
        rewind($this->err);
        $outText = (string) stream_get_contents($this->out);
        $errText = (string) stream_get_contents($this->err);
        return [$exit, $outText, $errText];
    }

    private function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $entries = scandir($dir) ?: [];
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $dir . '/' . $entry;
            is_dir($path) && !is_link($path) ? $this->removeDir($path) : @unlink($path);
        }
        @rmdir($dir);
    }
}
