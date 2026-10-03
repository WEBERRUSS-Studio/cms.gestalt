<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use PHPUnit\Framework\TestCase;

/**
 * Tests for the shipped content backup (bin/backup.sh) — task F5 follow-up.
 *
 * Why this test exists. Two findings came out of setting the backup up on the
 * studio host (docs/audits/2026-10-04-f5-backup-outside-webroot.md):
 *
 * 1. bin/backup.sh is tracked 0644 — not executable. The cron example in its own
 *    header calls it directly, so the documented invocation fails with
 *    "Permission denied" on a fresh checkout. It worked here only because the
 *    unit calls it through `bash`.
 *
 * 2. The archive carried panel edit locks. `tar -tzf` listed
 *    content/collections/news/<date>.<slug>.md.lock — a lock is a transient
 *    "someone is editing right now" state, not part of the site. Restoring one
 *    re-locks pages that nobody is editing.
 *
 * Both are silent: the backup reported "ok" either way. The third test is the
 * non-vacuity proof — the same tree packed without the exclude does list the
 * lock, so a regression in the exclude list is caught by this file.
 */
final class BackupScriptTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/gestalt-backup-' . uniqid('', true);
        mkdir($this->dir . '/app/bin', 0755, true);
        mkdir($this->dir . '/app/content/collections/news', 0755, true);
        mkdir($this->dir . '/app/content/.cache', 0755, true);
        mkdir($this->dir . '/app/uploads', 0755, true);
        mkdir($this->dir . '/app/site', 0755, true);

        // A real page, a transient edit lock, and a derived cache file.
        file_put_contents($this->dir . '/app/content/collections/news/ambient-noise.md', "---\ntitle: Ambient Noise\n---\n");
        file_put_contents($this->dir . '/app/content/collections/news/2026-09-20.das-ist-ein-test.md.lock', '{"editor":"tester"}');
        file_put_contents($this->dir . '/app/content/.cache/derived.json', '{}');
        file_put_contents($this->dir . '/app/uploads/photo.jpg', 'x');
        file_put_contents($this->dir . '/app/site/config.php', "<?php\nreturn [];\n");

        copy(BASE_PATH . '/bin/backup.sh', $this->dir . '/app/bin/backup.sh');
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    /** Finding 1: the documented invocation is `backup.sh <dir>`, so the file must be executable. */
    public function testBackupScriptIsExecutable(): void
    {
        $mode = fileperms(BASE_PATH . '/bin/backup.sh');

        $this->assertTrue(
            ($mode & 0111) !== 0,
            'bin/backup.sh is tracked without an execute bit — the cron example in its own header fails.'
        );
    }

    /** Finding 2: a lock is not part of the site state. */
    public function testArchiveExcludesTransientEditLocks(): void
    {
        $listing = $this->runBackupAndList();

        $this->assertContains('site/config.php', $listing, 'the archive must hold the site config');
        $this->assertContains('content/collections/news/ambient-noise.md', $listing);
        $this->assertContains('uploads/photo.jpg', $listing);

        $locks = array_values(array_filter($listing, static fn (string $p): bool => str_ends_with($p, '.md.lock')));
        $this->assertSame([], $locks, 'the archive carries panel edit locks: ' . implode(', ', $locks));

        $caches = array_values(array_filter($listing, static fn (string $p): bool => str_starts_with($p, 'content/.cache/')));
        $this->assertSame([], $caches, 'derived cache files must not be in a backup of the site state');
    }

    /** The status file the panel reads must say ok, and point at the archive. */
    public function testStatusFileReportsOkWithTheArchivePath(): void
    {
        $archive = $this->runBackup();

        $status = json_decode((string) file_get_contents($this->dir . '/app/.logs/backup-status.json'), true);
        $this->assertIsArray($status);
        $this->assertSame('ok', $status['status']);
        $this->assertSame($archive, $status['archive']);
        $this->assertGreaterThan(0, $status['size_bytes']);
    }

    /**
     * Non-vacuity: the same tree packed without the exclude DOES list the lock.
     * Without this, an empty lock assertion could just mean the fixture is wrong.
     */
    public function testWithoutTheExcludeTheLockIsIntheArchive(): void
    {
        $plain = $this->dir . '/plain.tar.gz';
        exec(sprintf(
            'tar -czf %s -C %s content uploads site/config.php 2>/dev/null',
            escapeshellarg($plain),
            escapeshellarg($this->dir . '/app')
        ));

        $listing = explode("\n", trim((string) shell_exec('tar -tzf ' . escapeshellarg($plain))));
        $this->assertContains('content/collections/news/2026-09-20.das-ist-ein-test.md.lock', $listing);
    }

    private function runBackup(): string
    {
        $target = $this->dir . '/backups';
        exec(sprintf(
            'bash %s %s 2>&1',
            escapeshellarg($this->dir . '/app/bin/backup.sh'),
            escapeshellarg($target)
        ), $out, $exit);

        $this->assertSame(0, $exit, 'backup.sh failed: ' . implode("\n", $out));

        // The archive name comes from the script's own `date +%F`, not from PHP's
        // timezone — resolve it from the directory instead of recomputing it.
        $found = glob($target . '/daily/gestalt-*.tar.gz') ?: [];
        $this->assertCount(1, $found, 'expected exactly one daily archive in ' . $target . '/daily');

        return $found[0];
    }

    /** @return list<string> */
    private function runBackupAndList(): array
    {
        $listing = explode("\n", trim((string) shell_exec('tar -tzf ' . escapeshellarg($this->runBackup()))));

        return array_values(array_filter($listing, static fn (string $p): bool => $p !== ''));
    }
}
