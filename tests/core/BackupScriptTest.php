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
        mkdir($this->dir . '/app/extensions/open-weather/runtime', 0755, true);
        mkdir($this->dir . '/app/extensions/password/runtime', 0755, true);
        mkdir($this->dir . '/app/extensions/server-stats/runtime', 0755, true);

        // A real page, a transient edit lock, and a derived cache file.
        file_put_contents($this->dir . '/app/content/collections/news/ambient-noise.md', "---\ntitle: Ambient Noise\n---\n");
        file_put_contents($this->dir . '/app/content/collections/news/2026-09-20.das-ist-ein-test.md.lock', '{"editor":"tester"}');
        file_put_contents($this->dir . '/app/content/.cache/derived.json', '{}');
        file_put_contents($this->dir . '/app/uploads/photo.jpg', 'x');
        file_put_contents($this->dir . '/app/site/config.php', "<?php\nreturn [];\n");
        // OPR-02: the managed flag and the operator trust file are installation
        // state — a restore must reproduce them or a managed install comes back
        // unmanaged (fail-open) and its update trust anchor is gone.
        file_put_contents($this->dir . '/app/site/managed.php', "<?php\nreturn true;\n");
        file_put_contents($this->dir . '/app/site/update-trust.php', "<?php\nreturn ['ws-2026-05' => 'Zml4dHVyZS1rZXk='];\n");

        // The live state version control deliberately does not carry. In a real install
        // these hold the admin password, which extensions are activated, the weather API key
        // and the password gate's argon2id hash.
        file_put_contents($this->dir . '/app/.env', "CMS_ADMIN_PASSWORD=fixture\n");
        file_put_contents($this->dir . '/app/extensions/.settings.json', '{"image-variants":{"activated":true}}');
        file_put_contents($this->dir . '/app/extensions/open-weather/config.json', '{"api_key":"fixture-key"}');
        file_put_contents($this->dir . '/app/extensions/password/runtime/config.json', '{"password_hash":"argon2id-fixture"}');
        file_put_contents($this->dir . '/app/extensions/server-stats/runtime/feed.json', '{"cached":true}');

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

    // ── O8 (2026-10-05): completeness, status truth, weekly rule, retention ──

    /**
     * O8 finding 2: the archive held content/, uploads/ and site/config.php, but the
     * files version control deliberately ignores were missing — and those are the ones
     * a restore cannot rebuild from anything else.
     */
    public function testArchiveCarriesTheStateVersionControlDoesNotCarry(): void
    {
        $listing = $this->runBackupAndList();

        foreach ($this->stateFiles() as $path) {
            $this->assertContains($path, $listing, "not archived: {$path} — a restore would lose it");
        }
    }

    /** A extension config is state. A extension runtime cache is not. */
    public function testExtensionRuntimeCachesStayOutOfTheArchive(): void
    {
        $listing = $this->runBackupAndList();

        $caches = array_values(array_filter(
            $listing,
            static fn (string $p): bool => str_starts_with($p, 'extensions/') && str_contains($p, '/runtime/') && !str_ends_with($p, 'runtime/config.json')
        ));
        $this->assertSame([], $caches, 'runtime caches must not be in a backup of the site state: ' . implode(', ', $caches));
    }

    /**
     * Non-vacuity for the completeness assertions: packing the same tree the way the
     * script used to pack it DOES leave the state files out. Without this, the
     * assertions above could be satisfied by a fixture that never had them.
     */
    public function testTheOldArchiveShapeLeavesTheStateFilesOut(): void
    {
        $plain = $this->dir . '/old-shape.tar.gz';
        exec(sprintf(
            'tar -czf %s -C %s content uploads site/config.php 2>/dev/null',
            escapeshellarg($plain),
            escapeshellarg($this->dir . '/app')
        ));
        $listing = explode("\n", trim((string) shell_exec('tar -tzf ' . escapeshellarg($plain))));

        foreach ($this->stateFiles() as $path) {
            $this->assertNotContains($path, $listing, "the old packing shape should miss {$path} — if this fails the fixture changed");
        }
    }

    /**
     * OPR-02 restore drill: a managed install's backup, restored onto a fresh
     * tree, comes back managed. The drill extracts the archive the way a restore
     * does and proves the flag survived ENABLED — not by reading the archive
     * listing (a file can be listed and still not survive the extract), but by
     * including it from the extracted tree and reading its answer.
     *
     * A restore WITHOUT the flag is the documented fail-open case: ManagedMode
     * reads silence as mode-off, so a managed install restored without its flag
     * comes back unmanaged. That is OPR-05's doctor check to surface, not this
     * row to prevent — this row's promise is that the flag is in the archive.
     */
    public function testRestoreDrillTheManagedFlagSurvivesRestoreEnabled(): void
    {
        $archive = $this->runBackup();
        $fresh = $this->dir . '/restored';
        mkdir($fresh, 0755, true);

        exec(sprintf(
            'tar -xzf %s -C %s 2>/dev/null',
            escapeshellarg($archive),
            escapeshellarg($fresh)
        ), $out, $exit);
        $this->assertSame(0, $exit, 'the archive must extract for a restore');

        $flag = $fresh . '/site/managed.php';
        $this->assertFileExists($flag, 'the managed flag must survive the backup→restore round-trip');
        $this->assertTrue((include $flag), 'the restored flag must read enabled — a managed install restored unmanaged is the fail-open case');

        $trust = $fresh . '/site/update-trust.php';
        $this->assertFileExists($trust, 'the operator trust file must survive the round-trip (0064 §6)');
        $keys = include $trust;
        $this->assertIsArray($keys);
        $this->assertArrayHasKey('ws-2026-05', $keys, 'the restored trust anchor must carry its key');
    }

    /**
     * O8 finding 1: the failure guard was installed after the first fallible command
     * (mkdir at line 40, `trap ... ERR` at line 49). A read-only target exited 1 and
     * left the PREVIOUS run's {"status":"ok"} standing — the panel reported a healthy
     * backup for a run that produced no archive.
     */
    public function testAFailedRunNeverLeavesThePreviousOkStanding(): void
    {
        $statusFile = $this->dir . '/app/.logs/backup-status.json';
        mkdir(dirname($statusFile), 0755, true);
        file_put_contents($statusFile, json_encode(['status' => 'ok', 'detail' => 'previous run', 'archive' => '/old.tar.gz']));

        // The target has to be un-creatable for EVERY uid. The fixture here used
        // to be a 0500 directory, and that is root-blind: measured 2026-10-16 in
        // the CI image (gestalt/php-ci:8.2) with the test's own app fixture —
        // uid 0: exit 0 and the status file still "ok" (root writes through the
        // mode, the guard is never reached); uid 1000: exit 1 with "cannot create
        // backup target". That is why the core CI job was red on this assertion
        // from run 253 to 262 while the same suite was green on the dev host.
        // A regular file where the script wants a directory fails `mkdir -p` with
        // ENOTDIR for every uid, and it reaches the same guard.
        $blocked = $this->dir . '/blocked';
        file_put_contents($blocked, 'not a directory');

        exec(sprintf(
            'bash %s %s 2>&1',
            escapeshellarg($this->dir . '/app/bin/backup.sh'),
            escapeshellarg($blocked)
        ), $out, $exit);

        $this->assertNotSame(0, $exit, 'an un-creatable backup target must not report success');

        $status = json_decode((string) file_get_contents($statusFile), true);
        $this->assertSame('failed', $status['status'], 'the status file still reports the previous run as healthy');
        $this->assertStringContainsString('cannot create backup target', $status['detail']);
    }

    /** O8 finding 4: retention keeps the newest N and drops the rest. */
    public function testRetentionKeepsTheNewestArchives(): void
    {
        $target = $this->dir . '/backups';
        mkdir($target . '/daily', 0755, true);
        mkdir($target . '/weekly', 0755, true);
        for ($i = 1; $i <= 12; $i++) {
            file_put_contents(sprintf('%s/daily/gestalt-2026-09-%02d.tar.gz', $target, 10 + $i), 'x');
        }
        for ($i = 1; $i <= 6; $i++) {
            file_put_contents(sprintf('%s/weekly/gestalt-2026-W%02d.tar.gz', $target, 30 + $i), 'x');
        }

        $this->runScript($target);

        $daily = $this->names($target . '/daily');
        $weekly = $this->names($target . '/weekly');
        $this->assertCount(7, $daily, 'default daily retention is 7');
        $this->assertCount(4, $weekly, 'default weekly retention is 4');
        $this->assertContains('gestalt-2026-09-22.tar.gz', $daily, 'the newest archive must survive retention');
        $this->assertNotContains('gestalt-2026-09-11.tar.gz', $daily, 'the oldest archive must be dropped');
    }

    /** Retention is configuration, not source (project values belong in config). */
    public function testRetentionIsConfigurableAndValidated(): void
    {
        $target = $this->dir . '/backups';
        mkdir($target . '/daily', 0755, true);
        mkdir($target . '/weekly', 0755, true);
        for ($i = 1; $i <= 12; $i++) {
            file_put_contents(sprintf('%s/daily/gestalt-2026-09-%02d.tar.gz', $target, 10 + $i), 'x');
        }
        for ($i = 1; $i <= 6; $i++) {
            file_put_contents(sprintf('%s/weekly/gestalt-2026-W%02d.tar.gz', $target, 30 + $i), 'x');
        }

        exec(sprintf(
            'GESTALT_BACKUP_KEEP_DAILY=3 GESTALT_BACKUP_KEEP_WEEKLY=1 bash %s %s --rotate-only 2>&1',
            escapeshellarg($this->dir . '/app/bin/backup.sh'),
            escapeshellarg($target)
        ), $out, $exit);
        $this->assertSame(0, $exit);
        $this->assertCount(3, $this->names($target . '/daily'));
        $this->assertCount(1, $this->names($target . '/weekly'));

        exec(sprintf(
            'GESTALT_BACKUP_KEEP_DAILY=abc bash %s %s --rotate-only 2>&1',
            escapeshellarg($this->dir . '/app/bin/backup.sh'),
            escapeshellarg($target)
        ), $out2, $exit2);
        $this->assertSame(2, $exit2, 'a non-numeric retention value must be refused, not silently defaulted');
    }

    /**
     * O8 finding 3: the weekly copy was made only when the run happened on a Sunday.
     * With Persistent=true a missed Sunday is caught up on Monday and that week had no
     * weekly archive at all. The rule is now "this ISO week has no copy yet".
     */
    public function testWeeklyCopyIsPerIsoWeekNotPerSunday(): void
    {
        $target = $this->dir . '/backups';
        $week = shell_exec('date +%G-W%V');
        $this->assertIsString($week);
        $week = trim($week);

        $this->runBackup($target);
        $this->runBackup($target);

        $weekly = $this->names($target . '/weekly');
        $this->assertSame(['gestalt-' . $week . '.tar.gz'], $weekly, 'two runs in one ISO week must produce exactly one weekly archive');
    }

    /** @return list<string> paths that version control ignores and a backup must carry */
    private function stateFiles(): array
    {
        return [
            '.env',
            'extensions/.settings.json',
            'extensions/open-weather/config.json',
            'extensions/password/runtime/config.json',
            'site/managed.php',
            'site/update-trust.php',
        ];
    }

    /** Run the script against a target without the single-archive expectations of runBackup(). */
    private function runScript(string $target, array $env = [], array $flags = []): int
    {
        $cmd = '';
        foreach ($env as $k => $v) {
            $cmd .= sprintf('%s=%s ', $k, escapeshellarg((string) $v));
        }
        $cmd .= sprintf(
            'bash %s %s %s 2>&1',
            escapeshellarg($this->dir . '/app/bin/backup.sh'),
            escapeshellarg($target),
            implode(' ', array_map('escapeshellarg', $flags))
        );
        exec($cmd, $out, $exit);
        return $exit;
    }

    /** @return list<string> file names in a directory, sorted */
    private function names(string $dir): array
    {
        $names = glob($dir . '/gestalt-*.tar.gz') ?: [];
        return array_values(array_map('basename', $names));
    }

    private function runBackup(?string $target = null): string
    {
        $target ??= $this->dir . '/backups';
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
