<?php

declare(strict_types=1);

namespace gestalt\tests\core\cli;

use gestalt\CLI\Commands;
use gestalt\CLI\Console;
use PHPUnit\Framework\TestCase;

/**
 * The `content:migrate` door (FORMAT-03, Decision 0050 plan § 4).
 *
 * The door only assembles — the converter does the work: flags in, the
 * converter over --dir (default CONTENT_DIR), one report line per file, a
 * summary after. The import door's pattern holds: validate before the first
 * write, a refusal exits 1 carrying the reason, the Iron Loop holds a
 * failed migration as an error, never a stack trace.
 */
final class ContentMigrateCommandTest extends TestCase
{
    /** @var resource */
    private $out;

    /** @var resource */
    private $err;

    private string $dir = '';

    protected function setUp(): void
    {
        require_once BASE_PATH . '/cli/bootstrap.php';
        $this->out = fopen('php://memory', 'r+');
        $this->err = fopen('php://memory', 'r+');

        $this->dir = sys_get_temp_dir() . '/gestalt-cli-migrate-' . uniqid('', true);
        mkdir($this->dir . '/collections/news', 0777, true);
        mkdir($this->dir . '/01.home', 0777, true);
        file_put_contents($this->dir . '/collections/news/post.md', "=== title\nHello\n\n=== content\nBody.\n\n");
        file_put_contents($this->dir . '/01.home/index.md', "=== title\nHome\n\n=== content\nHome body.\n\n");
    }

    protected function tearDown(): void
    {
        fclose($this->out);
        fclose($this->err);
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    private function runCli(string ...$args): array
    {
        $commands = new Commands();
        $commands->register(new \gestalt\CLI\ContentMigrateCommand());
        $exit = (new Console($commands, $this->out, $this->err))
            ->run(array_merge(['gestalt', 'content:migrate'], $args));
        rewind($this->out);
        rewind($this->err);

        return [$exit, (string) stream_get_contents($this->out), (string) stream_get_contents($this->err)];
    }

    public function testTheCommandMigratesADirAndReportsEveryFile(): void
    {
        [$exit, $out] = $this->runCli('--dir=' . $this->dir);

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('collections/news/post.md', $out);
        $this->assertStringContainsString('migrated', $out);
        $this->assertStringStartsWith(
            "---\n",
            (string) file_get_contents($this->dir . '/collections/news/post.md'),
            'the file on disk is frontmatter after the run'
        );
    }

    public function testDryRunReportsWithoutWriting(): void
    {
        [$exit, $out] = $this->runCli('--dry-run', '--dir=' . $this->dir);

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('planned', $out);
        $this->assertStringNotContainsString('migrated', $out);
        $this->assertStringStartsWith(
            "=== title\n",
            (string) file_get_contents($this->dir . '/collections/news/post.md'),
            'a dry run wrote nothing'
        );
    }

    public function testAMissingDirIsRefusedBeforeAnyWrite(): void
    {
        $missing = $this->dir . '/no-such-dir';

        [$exit, , $err] = $this->runCli('--dir=' . $missing);

        $this->assertSame(1, $exit);
        $this->assertStringContainsString($missing, $err, 'the refusal names the path');
    }

    public function testAFailedMigrationExitsNonZeroAndSaysSo(): void
    {
        // The Iron Loop: a failed write is an error line and exit 1, not a
        // stack trace and not a silent skip.
        $locked = $this->dir . '/locked';
        mkdir($locked . '/05.locked', 0777, true);
        $lockedFile = $locked . '/05.locked/index.md';
        file_put_contents($lockedFile, "=== title\nLocked\n\n=== content\nBody.\n\n");
        chmod($locked . '/05.locked', 0555);
        chmod($lockedFile, 0444);

        try {
            [$exit, $out, $err] = $this->runCli('--dir=' . $locked);

            $this->assertSame(1, $exit);
            $this->assertStringContainsString('failed', $out . $err);
        } finally {
            chmod($lockedFile, 0644);
            chmod($locked . '/05.locked', 0755);
        }
    }

    public function testTheCommandIsInTheShippedSet(): void
    {
        // The registry the binary boots: content:migrate must be registered,
        // or the FORMAT-06 window has no door.
        $commands = require BASE_PATH . '/cli/bootstrap.php';

        $this->assertInstanceOf(\gestalt\CLI\Command::class, $commands->get('content:migrate'));
        $this->assertContains('content:migrate', $commands->names());
    }
}
