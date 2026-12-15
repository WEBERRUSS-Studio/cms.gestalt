<?php

declare(strict_types=1);

namespace gestalt\tests\core\cli;

use gestalt\CLI\Commands;
use gestalt\CLI\Console;
use PHPUnit\Framework\TestCase;

/**
 * mcp:audit-prune — the MCP audit retention act (OPR-11, Decision 0091).
 *
 * The row's second acceptance: a retention/deletion door for the audit
 * surfaces — "a config-retention posture or a `cli/gestalt` act — the row
 * decides which, not silence." Decision 0091 §2 takes both: the configured
 * retention posture (the extension's settings home — the webhooks config
 * pattern: committed defaults + machine-local runtime override) applied by
 * a named act, the BackupCleanup precedent (config-driven age/count).
 *
 * The tension the decision names rather than hides: the recorder stays
 * append-only; the act is an explicit operator act that filters the file —
 * the one writer that rewrites it. The read-modify-write window is named
 * in the command's docblock.
 *
 * The activity feed's door is NOT here: it is derived (revisions/trash/
 * pages) — no independent store to prune; its door is the content lifecycle
 * (the docs note says so). This suite pins the JSONL act only.
 */
final class McpAuditPruneCommandTest extends TestCase
{
    /** @var resource */
    private $out;

    /** @var resource */
    private $err;

    private string $root = '';

    private string $auditFile = '';

    protected function setUp(): void
    {
        require_once BASE_PATH . '/cli/bootstrap.php';
        $this->out = fopen('php://memory', 'r+');
        $this->err = fopen('php://memory', 'r+');

        $this->root = sys_get_temp_dir() . '/gestalt-cli-audit-prune-' . uniqid('', true);
        mkdir($this->root . '/content', 0777, true);
        mkdir($this->root . '/extensions/mcp', 0777, true);
        $this->auditFile = $this->root . '/content/mcp_audit.jsonl';
    }

    protected function tearDown(): void
    {
        fclose($this->out);
        fclose($this->err);
        $this->removeDir($this->root);
    }

    // --- the age lever ---------------------------------------------------------

    public function testAgePruneDropsOldRecordsAndKeepsRecent(): void
    {
        $this->writeConfig(['audit_retention_days' => 30]);
        $this->plantAudit([
            $this->record(100),  // old — prunes
            $this->record(45),   // old — prunes
            $this->record(10),   // recent — stays
            $this->record(0),    // now — stays
        ]);

        [$exit, $out] = $this->runCli('mcp:audit-prune', '--root=' . $this->root);

        $this->assertSame(0, $exit);
        $lines = $this->auditLines();
        $this->assertCount(2, $lines, 'only the recent records stay');
        $this->assertStringContainsString('2', $out, 'the act names what it pruned');
        foreach ($lines as $line) {
            $record = json_decode($line, true);
            $this->assertIsArray($record);
            $this->assertGreaterThan(time() - 31 * 86400, strtotime((string) $record['ts']));
        }
    }

    public function testRetentionDaysZeroKeepsEverything(): void
    {
        $this->writeConfig(['audit_retention_days' => 0]);
        $this->plantAudit([$this->record(400), $this->record(1)]);

        [$exit, $out] = $this->runCli('mcp:audit-prune', '--root=' . $this->root);

        $this->assertSame(0, $exit);
        $this->assertCount(2, $this->auditLines(), 'days=0 is the keep-everything posture');
        $this->assertStringContainsString('kept 2', $out);
    }

    // --- the count lever --------------------------------------------------------

    public function testCountCapKeepsTheNewestRecords(): void
    {
        $this->writeConfig(['audit_retention_days' => 0, 'audit_retention_max' => 3]);
        $this->plantAudit([$this->record(9), $this->record(8), $this->record(7), $this->record(6), $this->record(5)]);

        [$exit] = $this->runCli('mcp:audit-prune', '--root=' . $this->root);

        $this->assertSame(0, $exit);
        $lines = $this->auditLines();
        $this->assertCount(3, $lines, 'the cap keeps the newest records');
        // Append order is chronological: the last three planted records stay.
        $this->assertSame($this->record(7), json_decode($lines[0], true));
        $this->assertSame($this->record(5), json_decode($lines[2], true));
    }

    public function testBothLeversRunTogether(): void
    {
        $this->writeConfig(['audit_retention_days' => 30, 'audit_retention_max' => 2]);
        $this->plantAudit([
            $this->record(100), // age-prunes
            $this->record(60),  // age-prunes
            $this->record(20),  // recent — but beyond the cap
            $this->record(10),  // recent — cap keeps
            $this->record(1),   // recent — cap keeps
        ]);

        [$exit] = $this->runCli('mcp:audit-prune', '--root=' . $this->root);

        $this->assertSame(0, $exit);
        $this->assertCount(2, $this->auditLines(), 'age first, then the cap');
    }

    // --- the honest edges -------------------------------------------------------

    public function testAMissingAuditFileIsNotAnError(): void
    {
        $this->writeConfig(['audit_retention_days' => 30]);

        [$exit, $out] = $this->runCli('mcp:audit-prune', '--root=' . $this->root);

        $this->assertSame(0, $exit, 'a file that was never written has nothing to prune');
        $this->assertStringContainsString('No audit file', $out);
        $this->assertFileDoesNotExist($this->auditFile, 'the act never creates the file it prunes');
    }

    /**
     * The act does not judge what it cannot read: a line that is not a
     * record rides through both levers (the store's own stance — a hand-edit
     * or a truncated write must not take the review surface down, and the
     * reader already skips such lines).
     */
    public function testUnparseableLinesRideThrough(): void
    {
        $this->writeConfig(['audit_retention_days' => 30]);
        $this->plantAuditRaw([
            'not json at all',
            json_encode($this->record(100)),
            '{"ts": "yesterday-ish", "actor": "u"}',
            json_encode($this->record(5)),
        ]);

        [$exit] = $this->runCli('mcp:audit-prune', '--root=' . $this->root);

        $this->assertSame(0, $exit);
        $lines = $this->auditLines();
        $this->assertCount(3, $lines, 'the old record prunes; the two unreadable lines ride');
        $this->assertContains('not json at all', $lines);
    }

    public function testTheRuntimeConfigOverridesTheCommittedDefaults(): void
    {
        $this->writeConfig(['audit_retention_days' => 90]);
        mkdir($this->root . '/extensions/mcp/runtime', 0777, true);
        file_put_contents(
            $this->root . '/extensions/mcp/runtime/config.json',
            (string) json_encode(['audit_retention_days' => 7])
        );
        $this->plantAudit([$this->record(30), $this->record(1)]);

        [$exit] = $this->runCli('mcp:audit-prune', '--root=' . $this->root);

        $this->assertSame(0, $exit);
        $this->assertCount(1, $this->auditLines(), 'the machine-local override is the posture');
    }

    public function testTheFileKeepsItsConfidentialPosture(): void
    {
        $this->writeConfig(['audit_retention_days' => 30]);
        $this->plantAudit([$this->record(100), $this->record(1)]);

        [$exit] = $this->runCli('mcp:audit-prune', '--root=' . $this->root);

        $this->assertSame(0, $exit);
        $this->assertSame('0600', sprintf('%04o', fileperms($this->auditFile) & 0777),
            'the recorder chmods 0600; the act keeps the posture');
    }

    public function testPruneIsIdempotent(): void
    {
        $this->writeConfig(['audit_retention_days' => 30]);
        $this->plantAudit([$this->record(100), $this->record(10)]);

        [$exit1] = $this->runCli('mcp:audit-prune', '--root=' . $this->root);
        [$exit2, $out2] = $this->runCli('mcp:audit-prune', '--root=' . $this->root);

        $this->assertSame(0, $exit1);
        $this->assertSame(0, $exit2);
        $this->assertCount(1, $this->auditLines());
        $this->assertStringContainsString('Nothing to prune', $out2);
    }

    // --- harness ----------------------------------------------------------------

    /** @param array<string,mixed> $record */
    private function record(int $ageDays): array
    {
        return [
            'ts' => date('c', time() - $ageDays * 86400),
            'actor' => 'u' . $ageDays,
            'tool' => 'list_entries',
            'target' => ['collection' => 'news'],
            'result' => 'ok',
        ];
    }

    /** @param list<array<string,mixed>> $records */
    private function plantAudit(array $records): void
    {
        $this->plantAuditRaw(array_map(
            static fn(array $record): string => (string) json_encode($record, JSON_UNESCAPED_SLASHES),
            $records
        ));
    }

    /** @param list<string> $lines */
    private function plantAuditRaw(array $lines): void
    {
        file_put_contents($this->auditFile, implode("\n", $lines) . "\n");
        chmod($this->auditFile, 0600);
    }

    /** @param array<string,mixed> $config */
    private function writeConfig(array $config): void
    {
        file_put_contents(
            $this->root . '/extensions/mcp/config.json',
            (string) json_encode($config)
        );
    }

    /** @return list<string> */
    private function auditLines(): array
    {
        if (!is_file($this->auditFile)) {
            return [];
        }

        return array_values(array_filter(
            explode("\n", (string) file_get_contents($this->auditFile)),
            static fn(string $line): bool => trim($line) !== ''
        ));
    }

    /** @return array{0:int, 1:string, 2:string} */
    private function runCli(string ...$argv): array
    {
        rewind($this->out);
        rewind($this->err);
        ftruncate($this->out, 0);
        ftruncate($this->err, 0);

        $commands = new Commands();
        $commands->register(new \gestalt\CLI\McpAuditPruneCommand());

        $exit = (new Console($commands, $this->out, $this->err))->run(array_merge(['gestalt'], $argv));
        rewind($this->out);
        rewind($this->err);

        return [$exit, (string) stream_get_contents($this->out), (string) stream_get_contents($this->err)];
    }

    private function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $dir . '/' . $entry;
            is_dir($path) && !is_link($path) ? $this->removeDir($path) : unlink($path);
        }
        rmdir($dir);
    }
}