<?php

declare(strict_types=1);

namespace gestalt\tests\core\cli;

use gestalt\CLI\Commands;
use gestalt\CLI\Console;
use gestalt\CLI\DoctorChecks;
use PHPUnit\Framework\TestCase;

/**
 * The `doctor` command (QUALITY-48): a deployment preflight that answers every
 * check by name with a truthful exit code.
 *
 * The shape follows the house pattern of one policy with several doors: the
 * `backup` command runs `bin/backup.sh` instead of reimplementing it, so the
 * doctor runs `bin/check-public-paths.sh` for the probe instead of copying the
 * path list — one probe list, one source (a second list is QUALITY-37's drift
 * class). The checks themselves are install-level: the PHP floor (read from
 * composer.json, the floor's stated source), mbstring (the product requires
 * it), gd (absence stated as the thumbnail consequence it is, never a
 * failure), the four writable directories named per directory, the site
 * config, and the shipped deny rules — probed live with --url, file-level
 * with the printed instruction without.
 *
 * Every check is proven by one test here, red-first: an unwritable-directory
 * fixture, a floor unmet via a stubbed composer.json, a dead URL refused as a
 * failure (never a vacuous pass — the probe script's own rule).
 */
final class DoctorCommandTest extends TestCase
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

        $this->root = sys_get_temp_dir() . '/gestalt-cli-doctor-' . uniqid('', true);
        $this->buildFixture();
    }

    protected function tearDown(): void
    {
        fclose($this->out);
        fclose($this->err);
        $this->removeDir($this->root);
    }

    /**
     * A complete, healthy install fixture: floor met, every directory
     * writable, config present, both shipped configs and the probe script.
     */
    private function buildFixture(): void
    {
        mkdir($this->root . '/site', 0777, true);
        mkdir($this->root . '/bin', 0777, true);
        foreach (['content', 'uploads', '.backups', '.cache'] as $dir) {
            mkdir($this->root . '/' . $dir, 0777, true);
        }
        file_put_contents($this->root . '/composer.json', '{"require":{"php":">=8.3"}}');
        file_put_contents($this->root . '/site/config.php', "<?php\n\nreturn [];\n");
        file_put_contents($this->root . '/.htaccess', "# shipped config\n");
        file_put_contents($this->root . '/nginx.conf', "# shipped config\n");
        file_put_contents(
            $this->root . '/bin/check-public-paths.sh',
            "#!/usr/bin/env bash\necho 'OK — probe stub'\nexit 0\n"
        );
        chmod($this->root . '/bin/check-public-paths.sh', 0755);
    }

    private function runCli(string ...$args): array
    {
        $commands = new Commands();
        $commands->register(new \gestalt\CLI\DoctorCommand());
        $exit = (new Console($commands, $this->out, $this->err))
            ->run(array_merge(['gestalt', 'doctor'], $args));
        rewind($this->out);
        rewind($this->err);

        return [$exit, (string) stream_get_contents($this->out), (string) stream_get_contents($this->err)];
    }
    // ========================
    // OPR-08 — the scheduled-publishing leg's staleness gate
    // ========================

    private function seedScheduled(string $name, string $slug, string $publishAt): string
    {
        $dir = CONTENT_DIR . '/collections/' . $name;
        mkdir($dir, 0777, true);
        file_put_contents($dir . '/_config.yml', "name: {$name}\n");
        file_put_contents($dir . "/{$slug}.md",
            "---\ntitle: Stale Scheduled\nstatus: scheduled\npublish_at: {$publishAt}\n---\nBody.\n");
        \gestalt\Collection::clearCache($name);
        return $name;
    }

    private function unseedScheduled(string $name): void
    {
        exec('rm -rf ' . escapeshellarg(CONTENT_DIR . '/collections/' . $name));
        \gestalt\Collection::clearCache($name);
        \gestalt\Cache::instance()->forget('collections:list');
    }

    public function testAnOverdueScheduledEntryFailsTheDoctorNamingIt(): void
    {
        // Red first: doctor did not know the cron leg existed — a dead
        // scheduler left entries in `scheduled` forever, invisible (N14).
        $name = $this->seedScheduled('q08doctor', 'stale', date('Y-m-d\TH:i', time() - 7200));
        try {
            [$exit, $out] = $this->runCli('--root=' . $this->root);
            $this->assertSame(1, $exit, 'an entry two hours overdue must redden the preflight: ' . $out);
            $this->assertStringContainsString('q08doctor', $out, 'the failure names the entry (collection/slug) — never the body');
            $this->assertStringContainsString('stale', $out);
            $this->assertStringContainsString('publish:scheduled', $out, 'the failure names the door that is not running');
        } finally {
            $this->unseedScheduled($name);
        }
    }

    public function testAScheduledEntryWithinTheGraceStaysGreen(): void
    {
        $name = $this->seedScheduled('q08soon', 'soon', date('Y-m-d\TH:i', time() - 300));
        try {
            [$exit, $out] = $this->runCli('--root=' . $this->root);
            $this->assertSame(0, $exit, 'five minutes past the date is the cron cycle breathing, not a failure: ' . $out);
            $this->assertStringMatchesFormat('%a', $out);
            $this->assertStringContainsString('scheduled', strtolower($out), 'the check answers by name even when green — silence is the failure mode this row kills');
        } finally {
            $this->unseedScheduled($name);
        }
    }

    public function testAnUnparseablePublishAtFailsTheDoctorNamingTheEntryAndTheValue(): void
    {
        // OPR-16 (issue #548, OPS-FS-5): the gate reads parseDueAt() and
        // skips on null — but null is two shapes. Empty is the genuinely
        // undated arm (the cron command's summary names those); a PRESENT
        // value that never parses marks an entry scheduled that can never
        // fire, and the shipped gate stayed silent green over it. Red
        // first: exit 0, no name.
        $name = $this->seedScheduled('q16bad', 'stuck', 'tomorow');
        try {
            [$exit, $out] = $this->runCli('--root=' . $this->root);
            $this->assertSame(1, $exit, 'a scheduled entry that can never fire reddens the preflight: ' . $out);
            $this->assertStringContainsString('q16bad', $out, 'the alarm names the entry (collection/slug)');
            $this->assertStringContainsString('stuck', $out);
            $this->assertStringContainsString('tomorow', $out, 'the value is the diagnosis — it is named visibly');
            $this->assertStringContainsString('publish_at: "tomorow"', $out,
                'normal values keep their visible, quoted rendering');
            $this->assertStringContainsString('never', strtolower($out), 'the alarm states the consequence: the entry can never fire');
        } finally {
            $this->unseedScheduled($name);
        }
    }

    public function testAHostilePublishAtCannotForgeDoctorConsoleLines(): void
    {
        // A literal block scalar preserves CR/LF and control characters in the
        // stored value. Doctor may escape them for display, but must never
        // rewrite the evidence or emit a forged physical line.
        $name = $this->seedScheduled('q19hostile', 'stuck', "|-\n  tomorow\r\n  FORGED \x1B[31m\x7F\u{0085}");
        $path = CONTENT_DIR . '/collections/' . $name . '/stuck.md';
        $before = (string) file_get_contents($path);
        try {
            [$exit, $out] = $this->runCli('--root=' . $this->root);

            $this->assertSame(1, $exit);
            $alarm = array_values(array_filter(
                explode("\n", $out),
                static fn (string $line): bool => str_contains($line, 'unparseable publish_at')
            ));
            $this->assertCount(1, $alarm);
            $this->assertStringContainsString('publish_at: "tomorow\\r\\nFORGED', $alarm[0],
                'CR/LF ride as visible escapes on the alarm line');
            $this->assertStringContainsString('\\u001b', $alarm[0]);
            $this->assertStringContainsString('\\u007F', $alarm[0], 'DEL needs an explicit JSON escape');
            $this->assertStringContainsString('\\u0085', $alarm[0], 'C1 controls are escaped too');
            $this->assertStringNotContainsString("\r", $out);
            $this->assertStringNotContainsString("\x1B", $out);
            $this->assertStringNotContainsString("\x7F", $out);
            $this->assertStringNotContainsString("\u{0085}", $out);
            $this->assertDoesNotMatchRegularExpression('/^FORGED/m', $out,
                'the payload cannot forge a new physical console line');
            $this->assertSame($before, (string) file_get_contents($path),
                'console escaping never rewrites the stored value');
        } finally {
            $this->unseedScheduled($name);
        }
    }

    public function testAnEmptyPublishAtIsNotTheUnparseableArm(): void
    {
        // The arms stay separate: the empty value is the undated shape the
        // cron command already names in its own summary — the gate does
        // not newly punish it. Green today, kept green by the fix.
        $name = $this->seedScheduled('q16empty', 'nodate', '""');
        try {
            [$exit, $out] = $this->runCli('--root=' . $this->root);
            $this->assertSame(0, $exit, 'the undated arm is not this gate - no FAIL for an empty value: ' . $out);
            $this->assertStringNotContainsString('never fire', strtolower($out), 'the unparseable alarm must not fire for an empty value');
        } finally {
            $this->unseedScheduled($name);
        }
    }

    public function testTheHappyFixtureAnswersTheLegCheckToo(): void
    {
        [$exit, $out] = $this->runCli('--root=' . $this->root);
        $this->assertSame(0, $exit, $out);
        $this->assertStringContainsString('scheduled', strtolower($out),
            'no scheduled entries: the leg reports OK-by-name, it does not go quiet');
    }

    // ========================
    // OPR-07 — log retention, backup age, the --json health door
    // ========================

    public function testAnOldMonthlyLogIsNamedWithItsAge(): void
    {
        // Red first on main: nothing rotated or aged .logs at all — the
        // house refuses silent growth (the .backups honesty pattern).
        mkdir($this->root . '/.logs', 0777, true);
        $old = $this->root . '/.logs/2020-01.log';
        file_put_contents($old, "[2020-01-01 00:00:00] [INFO] old\n");
        touch($old, time() - 40 * 86400);

        [$exit, $out] = $this->runCli('--root=' . $this->root);
        $this->assertSame(0, $exit, 'old logs are a WARN, not a deployment failure: ' . $out);
        $this->assertStringContainsString('2020-01.log', $out, 'the oldest log is named');
        $this->assertStringContainsString('WARN', $out);
        $this->assertStringMatchesFormat('%a40 days%a', $out);
    }

    public function testLogsPastTheSizePostureAreNamedWithTheirTotalAndLargest(): void
    {
        // OPR-17 (issue #550, OPS-FS-7): the leg ages the oldest file but
        // nothing anywhere reads SIZE — a runaway .logs grew in green
        // silence. The size arm joins the same door: WARN over the
        // posture, naming the total and the largest file. Red first:
        // shipped, the threshold door does not exist and no size sentence
        // answers. The threshold rides the parameter door (the
        // zip-preflight pattern); the config default sits behind it.
        mkdir($this->root . '/.logs', 0777, true);
        file_put_contents($this->root . '/.logs/2026-12.log', str_repeat('x', 4096));
        file_put_contents($this->root . '/.logs/2026-11.log', str_repeat('y', 512));

        $result = DoctorChecks::logRetention($this->root, 1024);

        $this->assertTrue($result['ok'], 'volume is an ops gap, not a broken deployment — WARN class (OPR-07 posture)');
        $lines = implode("\n", $result['lines']);
        $this->assertStringContainsString('WARN — log retention', $lines, 'the size arm answers as a WARN');
        $this->assertStringContainsString('2026-12.log', $lines, 'the largest file is named — where the waste lives');
        $this->assertStringContainsString('KiB', $lines, 'the size is stated, not hinted');
        $this->assertStringContainsString('largest', strtolower($lines));
    }

    public function testNormalLogVolumeStaysGreenOnTheSizeArm(): void
    {
        // The arm does not newly bark at a normal install: under the
        // posture the sentence stays the OPR-07 OK line.
        mkdir($this->root . '/.logs', 0777, true);
        file_put_contents($this->root . '/.logs/2026-12.log', "[2026-12-01 00:00:00] [INFO] small\n");

        $result = DoctorChecks::logRetention($this->root, 1048576);

        $this->assertTrue($result['ok']);
        $this->assertStringContainsString('OK — log retention', $result['lines'][0]);
        $this->assertStringNotContainsString('carries', strtolower(implode(' ', $result['lines'])));
    }

    public function testFreshLogsAnswerByName(): void
    {
        mkdir($this->root . '/.logs', 0777, true);
        file_put_contents($this->root . '/.logs/' . date('Y-m') . '.log', "[now] [INFO] fresh\n");

        [$exit, $out] = $this->runCli('--root=' . $this->root);
        $this->assertSame(0, $exit, $out);
        $this->assertStringContainsString('retention', strtolower($out),
            'the leg answers by name even when green');
    }

    public function testAMissingBackupStatusFileIsANoteNotASilence(): void
    {
        [$exit, $out] = $this->runCli('--root=' . $this->root);
        $this->assertSame(0, $exit, 'no backup status is not a deployment failure: ' . $out);
        // The SPECIFIC file, not the word 'backup' — .backups/ and the
        // trusted-proxies WARN both contain enough to pass a weak pin.
        $this->assertStringContainsString('backup-status.json', $out,
            'the health story names the backup leg — its absence is stated, not silent');
    }

    public function testAStaleBackupStatusIsNamedWithItsAge(): void
    {
        mkdir($this->root . '/.logs', 0777, true);
        file_put_contents($this->root . '/.logs/backup-status.json',
            '{"status":"ok","finished_at":"' . date('c', time() - 45 * 86400) . '"}');

        [$exit, $out] = $this->runCli('--root=' . $this->root);
        $this->assertSame(0, $exit, 'a stale backup is a WARN, not a deployment failure: ' . $out);
        $this->assertStringContainsString('backup-status.json', $out,
            'the WARN names the file whose age is wrong — not a generic backup word');
        $this->assertStringContainsString('45 days', $out,
            'the age is measured, named — the operator reads the number');
    }

    public function testAFreshBackupStatusAnswersOk(): void
    {
        mkdir($this->root . '/.logs', 0777, true);
        file_put_contents($this->root . '/.logs/backup-status.json',
            '{"status":"ok","finished_at":"' . date('c', time() - 3600) . '"}');

        [$exit, $out] = $this->runCli('--root=' . $this->root);
        $this->assertSame(0, $exit, $out);
        $this->assertStringContainsString('backup-status.json', $out,
            'a fresh status answers OK-by-name (the leg does not go quiet)');
    }

    public function testTheJsonDoorEmitsTheSameChecksForMonitoring(): void
    {
        [$exit, $out] = $this->runCli('--root=' . $this->root, '--json');
        $this->assertSame(0, $exit, $out);
        $data = json_decode($out, true);
        $this->assertIsArray($data, '--json must emit parseable JSON for cron monitoring: ' . substr($out, 0, 120));
        $this->assertArrayHasKey('ok', $data);
        $this->assertTrue($data['ok']);
        $this->assertNotEmpty($data['checks'], 'the checks ride with the verdict');
        $names = implode(' ', array_map(static fn(array $c): string => implode(' ', $c['lines']), $data['checks']));
        // The legs THIS row adds — pins depend only on their own PR's surface
        $this->assertStringContainsString('backup-status.json', $names,
            'the backup-age leg rides the JSON door too');
        $this->assertStringContainsString('log retention', strtolower($names));
    }

    // OPR-10 — the missing legs: .logs, site/, curl
    // ========================

    public function testUnwritableLogsDirIsANamedFailure(): void
    {
        // Red first on main: .logs/ was not in the gate at all — an
        // unwritable .logs leaves Log falling back to error_log SILENTLY,
        // so the operator loses the product log without a complaint.
        mkdir($this->root . '/.logs', 0777, true);
        chmod($this->root . '/.logs', 0555);
        try {
            [$exit, $out] = $this->runCli('--root=' . $this->root);
            $this->assertSame(1, $exit, 'an unwritable .logs must redden the preflight: ' . $out);
            $this->assertStringContainsString('.logs', $out);
            $this->assertStringContainsString('error_log', $out,
                'the failure names the consequence it costs, not just the directory');
        } finally {
            chmod($this->root . '/.logs', 0755);
        }
    }

    public function testUnwritableSiteDirIsANamedFailure(): void
    {
        // Red first on main: the runbook promised doctor reports site/
        // writable; the gate never looked (the W-1 runbook-vs-code class).
        // site/ carries site/config.php AND the managed-mode flag — an
        // unwritable site/ cannot save settings nor write the flag.
        chmod($this->root . '/site', 0555);
        try {
            [$exit, $out] = $this->runCli('--root=' . $this->root);
            $this->assertSame(1, $exit, 'an unwritable site/ must redden the preflight: ' . $out);
            $this->assertStringContainsString('site/', $out);
            $this->assertStringContainsString('managed', $out,
                'the failure names what the directory carries: config + the managed flag');
        } finally {
            chmod($this->root . '/site', 0755);
        }
    }

    public function testTheCurlLegAnswersByName(): void
    {
        // The webhooks dispatcher calls curl_init unguarded: a missing curl
        // is a runtime fatal on the first dispatch. The leg must answer —
        // the test environment HAS curl, so the posture here is the OK one.
        [$exit, $out] = $this->runCli('--root=' . $this->root);
        $this->assertSame(0, $exit, $out);
        $this->assertStringContainsString('curl', strtolower($out),
            'the leg answers by name even when green — silence is the failure mode');
    }

    public function testTheCurlCheckFailsWhenWebhooksAreActiveAndCurlIsMissing(): void
    {
        $result = \gestalt\CLI\DoctorChecks::curlExtension(true, false);
        $this->assertFalse($result['ok'], 'active webhooks + missing curl = a fatal on the first dispatch');
        $this->assertStringContainsString('curl', implode(' ', $result['lines']));
        $this->assertStringContainsString('webhook', strtolower(implode(' ', $result['lines'])));
    }

    public function testTheCurlCheckWarnsWhenNoWebhooksAreActive(): void
    {
        $result = \gestalt\CLI\DoctorChecks::curlExtension(false, false);
        $this->assertTrue($result['ok'], 'no webhooks active: absence is a warning, not a failure');
        $lines = implode(' ', $result['lines']);
        $this->assertStringContainsString('WARN', $lines);
        $this->assertStringContainsString('webhook', strtolower($lines),
            'the warning names the door that would fatal on activation');
    }

    public function testTheCurlCheckAnswersWhenCurlIsPresent(): void
    {
        $result = \gestalt\CLI\DoctorChecks::curlExtension(true, true);
        $this->assertTrue($result['ok']);
        $this->assertStringContainsString('OK', implode(' ', $result['lines']));
    }

    // ========================
    // The happy path
    // ========================

    // --- ext-zip preflight (OPR-14) -------------------------------------------
    //
    // Measured 2026-12-15 (operator walk): the preflight ran green on a host
    // WITHOUT the zip extension and the operator learned the truth only
    // mid-flight — `Update failed: ZIP extension is required to apply
    // updates.` The preflight must name it before the act. The seam carries
    // the state as parameters: the suite cannot unload an extension
    // mid-process, and the host's build either has it or does not.

    public function testZipAbsentIsANamedNoteNotAFailure(): void
    {
        $result = DoctorChecks::zipExtension(false, false);

        $this->assertTrue($result['ok'], 'a missing zip blocks one door, not the install');
        $this->assertStringStartsWith('NOTE', $result['lines'][0]);
        $this->assertStringContainsString('zip', $result['lines'][0]);
        $this->assertStringContainsString('update:apply', $result['lines'][0], 'the consequence must be named');
    }

    public function testZipAbsentWhileSelfUpdateIsOnWarns(): void
    {
        $result = DoctorChecks::zipExtension(false, true);

        $this->assertTrue($result['ok']);
        $this->assertStringStartsWith('WARN', $result['lines'][0]);
        $this->assertStringContainsString('update.enabled', $result['lines'][0]);
    }

    public function testZipPresentAnswersAnOkLine(): void
    {
        $result = DoctorChecks::zipExtension(true, true);

        $this->assertTrue($result['ok']);
        $this->assertStringStartsWith('OK', $result['lines'][0]);
        $this->assertStringContainsString('zip', $result['lines'][0]);
    }

    public function testAFixtureThatPassesEveryCheckExitsZero(): void
    {
        [$exit, $out] = $this->runCli('--root=' . $this->root);

        $this->assertSame(0, $exit, $out);
        // Every check answers by name — floor, extensions, each directory,
        // config, shipped configs.
        foreach ([
            'PHP', 'mbstring', 'zip', 'content/', 'uploads/', '.backups/', '.cache/',
            'site/config.php', '.htaccess', 'nginx.conf',
        ] as $named) {
            $this->assertStringContainsString($named, $out);
        }
        $this->assertStringNotContainsString('FAIL', $out);
    }

    public function testExpectManagedFailsLoudlyWithoutTheFlag(): void
    {
        // The scratch flag is absent by suite default — the managed-intended
        // install without its flag becomes loud here (OPR-05).
        [$exit, $out] = $this->runCli('--root=' . $this->root, '--expect-managed');
        $this->assertSame(1, $exit);
        $this->assertStringContainsString('UNMANAGED', $out);
        $this->assertStringContainsString('reads absent', $out);
    }

    public function testExpectManagedIsGreenOnAManagedInstall(): void
    {
        $flag = site_managed_file();
        file_put_contents($flag, "<?php return true;\n");
        try {
            [$exit, $out] = $this->runCli('--root=' . $this->root, '--expect-managed');
            $this->assertSame(0, $exit);
            $this->assertStringContainsString('managed mode is on', $out);
        } finally {
            @unlink($flag);
        }
    }

    public function testPlainDoctorIsUnaffectedByTheFlagState(): void
    {
        // Without --expect-managed the flag changes nothing — silence is the
        // normal state of every unmanaged install, doctor stays green.
        [$exit] = $this->runCli('--root=' . $this->root);
        $this->assertSame(0, $exit);
    }

    public function testTheFileLevelModePrintsTheProbeInstruction(): void
    {
        [$exit, $out] = $this->runCli('--root=' . $this->root);

        $this->assertSame(0, $exit, $out);
        $this->assertStringContainsString('--url', $out, 'the file-level mode must tell the operator how to probe live');
        $this->assertStringContainsString('check-public-paths.sh', $out);
    }

    public function testAMissingDirectoryWithAWritableParentIsANoteNotAFailure(): void
    {
        rmdir($this->root . '/.cache');

        [$exit, $out] = $this->runCli('--root=' . $this->root);

        $this->assertSame(0, $exit, $out);
        $this->assertStringContainsString('.cache', $out, 'the missing directory is still named');
    }

    // ========================
    // The floor
    // ========================

    public function testTheFloorIsReadFromComposerJsonAndUnmetIsNamed(): void
    {
        file_put_contents($this->root . '/composer.json', '{"require":{"php":">=99.0"}}');

        [$exit, $out] = $this->runCli('--root=' . $this->root);

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('99.0', $out, 'the refusal names the floor it measured');
        $this->assertStringContainsString(PHP_VERSION, $out, 'the refusal names what this process runs');
    }

    // ========================
    // Writability
    // ========================

    public function testAnUnwritableDirectoryIsNamedAsAFailure(): void
    {
        chmod($this->root . '/uploads', 0555);

        [$exit, $out] = $this->runCli('--root=' . $this->root);

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('uploads', $out, 'the refusal names the directory');
    }

    // ========================
    // The site config
    // ========================

    public function testAMissingConfigIsANamedRefusalCarryingTheCopyInstruction(): void
    {
        unlink($this->root . '/site/config.php');

        [$exit, $out] = $this->runCli('--root=' . $this->root);

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('site/config.php', $out);
        $this->assertStringContainsString('config.example.php', $out, 'the refusal carries the fix');
    }

    // ========================
    // The probe: one list, one source
    // ========================

    public function testTheUrlModeRunsTheProbeScriptAndStreamsItsAnswer(): void
    {
        [$exit, $out] = $this->runCli('--root=' . $this->root, '--url=http://127.0.0.1:9/');

        $this->assertSame(0, $exit, $out);
        $this->assertStringContainsString('OK — probe stub', $out, 'the script\'s own output is streamed, not reworded');
    }

    public function testAFailingProbeFailsTheDoctor(): void
    {
        file_put_contents(
            $this->root . '/bin/check-public-paths.sh',
            "#!/usr/bin/env bash\necho 'FAIL — 3 of 28 protected paths are reachable'\nexit 1\n"
        );
        chmod($this->root . '/bin/check-public-paths.sh', 0755);

        [$exit, $out] = $this->runCli('--root=' . $this->root, '--url=http://127.0.0.1:9/');

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('FAIL — 3 of 28', $out);
    }

    public function testADeadUrlIsAFailureNeverAVacuousPass(): void
    {
        // The real probe script against a closed port: its own liveness rule
        // must fire — a refusal result on a dead host is vacuous.
        [$exit, $out] = $this->runCli('--url=http://127.0.0.1:1/');

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('does not serve', $out);
    }

    public function testAMissingProbeScriptInUrlModeIsANamedFailure(): void
    {
        unlink($this->root . '/bin/check-public-paths.sh');

        [$exit, $out] = $this->runCli('--root=' . $this->root, '--url=http://127.0.0.1:9/');

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('check-public-paths.sh', $out);
    }

    // ========================
    // Helpers
    // ========================

    // ========================
    // SEC-03 — the proxy posture
    // ========================

    public function testEmptyTrustedProxiesWarnsNamingTheConsequence(): void
    {
        [$exit, $out] = $this->runCli('--root=' . $this->root);

        // The fixture config carries no security block — the assessment's F1
        // shape. A warning naming the consequence, not a failure: behind a
        // direct Apache an empty list is the right answer.
        $this->assertSame(0, $exit, $out);
        $this->assertStringContainsString('security.trusted_proxies', $out);
        $this->assertStringContainsString('WARN', $out);
        $this->assertStringContainsString('ONE login bucket', $out,
            'the warning must name the consequence, not just the key');
        $this->assertStringNotContainsString('FAIL', $out);
    }

    public function testDeclaredTrustedProxiesAnswerSilently(): void
    {
        file_put_contents(
            $this->root . '/site/config.php',
            "<?php\n\nreturn ['security' => ['trusted_proxies' => ['127.0.0.1', '192.0.2.0/24']]];\n"
        );

        [$exit, $out] = $this->runCli('--root=' . $this->root);

        $this->assertSame(0, $exit, $out);
        $this->assertStringContainsString('security.trusted_proxies declares 2', $out);
        $this->assertStringNotContainsString('ONE login bucket', $out,
            'a declared posture must not repeat the warning');
    }

    // ========================
    // SEC-05 — the upload allowlist against the MIME map
    // ========================

    public function testAnUnmappedAllowlistExtensionWarnsNamingIt(): void
    {
        file_put_contents(
            $this->root . '/site/config.php',
            "<?php\n\nreturn ['upload' => ['allowedExtensions' => ['jpg', 'txt']]];\n"
        );

        [$exit, $out] = $this->runCli('--root=' . $this->root);

        $this->assertSame(0, $exit, $out);
        $this->assertStringContainsString('txt', $out, 'the warning names the unmapped extension');
        $this->assertStringContainsString('refused at the content gate', $out,
            'the warning names the consequence, not just the key');
        $this->assertStringNotContainsString('jpg', $out,
            'a mapped extension is not part of the warning');
        $this->assertStringNotContainsString('FAIL', $out);
    }

    public function testAMappedAllowlistAnswersSilently(): void
    {
        file_put_contents(
            $this->root . '/site/config.php',
            "<?php\n\nreturn ['upload' => ['allowedExtensions' => ['jpg', 'pdf']]];\n"
        );

        [$exit, $out] = $this->runCli('--root=' . $this->root);

        $this->assertSame(0, $exit, $out);
        $this->assertStringContainsString('every one mapped', $out);
        $this->assertStringNotContainsString('WARN — upload', $out);
    }

    // ========================
    // EDT-03 — the asset-variant posture, stated in the open
    // ========================

    public function testTheFixtureWithoutPresetsStatesTheFeatureIsOff(): void
    {
        [$exit, $out] = $this->runCli('--root=' . $this->root);

        $this->assertSame(0, $exit, $out);
        $this->assertStringContainsString('no asset variants configured', $out);
    }

    public function testDeclaredPresetsAnswerForTheGdStateOfThisProcess(): void
    {
        file_put_contents(
            $this->root . '/site/config.php',
            "<?php\n\nreturn ['assets' => ['variants' => ['presets' => ['card' => 800]]]];\n"
        );

        [$exit, $out] = $this->runCli('--root=' . $this->root);

        $this->assertSame(0, $exit, $out);
        if (extension_loaded('gd')) {
            $this->assertStringContainsString('gd is present', $out);
            $this->assertStringContainsString('lazily under uploads/.image-variants/', $out);
        } else {
            // The row's requirement: the degradation is named, never silent.
            $this->assertStringContainsString('gd is absent', $out);
            $this->assertStringContainsString('answer the original image', $out);
        }
    }

    // ========================
   // UPDATE-03 — the migration door's truth half
    // ========================

    public function testAMigrationBehindTheRecordFailsTheDoctorNamingTheRepair(): void
    {
        // Red first: the git path's migration promise was dead — the record
        // could lag the pulled tree forever while doctor stayed green.
        mkdir($this->root . '/core/migrations', 0777, true);
        file_put_contents(
            $this->root . '/core/migrations/50_to_60-doctor-fixture.php',
            "<?php\n\nreturn function (string \$basePath): void {\n    file_put_contents(\$basePath . '/content/doctor-migration-marker.txt', \"ran\\n\");\n};\n"
        );

        [$exit, $out] = $this->runCli('--root=' . $this->root);

        $this->assertSame(1, $exit, 'an install whose record lags its tree is not healthy: ' . $out);
        $this->assertStringContainsString('50_to_60-doctor-fixture', $out, 'the failure names the migration id');
        $this->assertStringContainsString('migrate:run', $out, 'the failure names the door that closes the gap');
        $this->assertFileDoesNotExist($this->root . '/content/doctor-migration-marker.txt',
            'the gate is read-only — it names the debt, the act runs it');
    }

    public function testTheHealthyFixtureAnswersTheMigrationLegToo(): void
    {
        // The fixture carries no migrations at-or-below its version code
        // (the suite's 0.x codes sit below the shipped reference window),
        // so the leg answers OK by name — the pin rides the JSON door too.
        [$exit, $out] = $this->runCli('--root=' . $this->root, '--json');
        $this->assertSame(0, $exit, $out);
        $this->assertStringContainsString('migrations: the record matches the tree', strtolower($out));
    }

    // ========================
   // OPR-09 — the opcache posture gate
    // ========================
    //
    // The seam carries the ini values as parameters, the zip preflight's
    // pattern (OPR-14): the suite cannot rewrite the host's ini mid-process,
    // and the doctor runs in the CLI — the gate measures the CLI's visible
    // posture and names the boundary (the web SAPI's ini may differ).
    // WARN, never FAIL: validate_timestamps=0 is a hardening choice, and a
    // gate that fails hardening punishes the operator for hardening.

    public function testOpcacheAbsentIsANamedNoteNotAFailure(): void
    {
        $result = DoctorChecks::opcachePosture(false);

        $this->assertTrue($result['ok'], 'a build without opcache serves fine, slower');
        $this->assertStringStartsWith('NOTE', $result['lines'][0]);
        $this->assertStringContainsString('opcache posture', $result['lines'][0]);
        $this->assertStringContainsString('compiles from source', $result['lines'][0],
            'the consequence must be named');
    }

    public function testTheOpcacheGateReadsTheRegisteredExtensionName(): void
    {
        // OPR-15 (issue #546, OPS-FS-3): the standard extension registers as
        // "Zend OPcache"; the gate asked for "opcache" and answered the
        // NOTE — "no opcode window to close" — on hosts that have the
        // window. The pin is host-truth: the truth comes from the loaded
        // extension list under either name, and both the name door and the
        // no-argument gate must agree with it. On this host class (Zend
        // OPcache loaded) the shipped expression reddens both halves.
        $truth = in_array('Zend OPcache', get_loaded_extensions(), true)
            || in_array('opcache', get_loaded_extensions(), true);

        $this->assertSame(
            $truth,
            DoctorChecks::opcacheExtensionLoaded(),
            'the name door reads the registered name, not one spelling'
        );

        $result = DoctorChecks::opcachePosture();
        if ($truth) {
            $this->assertStringNotContainsString(
                'extension is absent',
                $result['lines'][0],
                'a Zend-OPcache host is not a host without an opcode cache — the NOTE inversion (OPS-FS-3)'
            );
        } else {
            $this->assertStringContainsString(
                'extension is absent',
                $result['lines'][0],
                'a host with neither name keeps the NOTE branch — the truth cuts both ways'
            );
        }
        $this->assertTrue($result['ok'], 'WARN class stands regardless of the host posture');
    }

    public function testOpcacheDisabledWarns(): void
    {
        $result = DoctorChecks::opcachePosture(true, false);

        $this->assertTrue($result['ok']);
        $this->assertStringStartsWith('WARN', $result['lines'][0]);
        $this->assertStringContainsString('opcache.enable=0', $result['lines'][0]);
        $this->assertStringContainsString('opcache posture', $result['lines'][0]);
    }

    public function testValidateTimestampsOffWarnsAndNamesTheRestartStep(): void
    {
        // The row's failure class: with revalidation off, a pull changes
        // nothing served until the pool restarts — the gate names it, the
        // runbook's restart step closes it. Never a FAIL.
        $result = DoctorChecks::opcachePosture(true, true, '0', '0');

        $this->assertTrue($result['ok'], 'validate_timestamps=0 is a posture choice, not a defect');
        $this->assertStringStartsWith('WARN', $result['lines'][0]);
        $this->assertStringContainsString('validate_timestamps=0', $result['lines'][0]);
        $this->assertStringContainsString('restart', strtolower($result['lines'][0]),
            'the WARN must name the discipline that closes the window');
        $this->assertStringContainsString('opcache posture', $result['lines'][0]);
    }

    public function testTheHealthyPostureAnswersAnOkLineNamingTheMeasuredValues(): void
    {
        $result = DoctorChecks::opcachePosture(true, true, '1', '2');

        $this->assertTrue($result['ok']);
        $this->assertStringStartsWith('OK', $result['lines'][0]);
        $this->assertStringContainsString('validate_timestamps=1', $result['lines'][0]);
        $this->assertStringContainsString('revalidate_freq=2', $result['lines'][0]);
        $this->assertStringContainsString('opcache posture', $result['lines'][0]);
        // The boundary the CLI gate can never cross: the serving pool's ini
        // may differ — the docblock and the runbook carry the sentence.
        $this->assertStringContainsString('restart', strtolower(implode(' ', $result['lines'])));
    }

    public function testTheDoctorNamesTheOpcachePostureOnEveryInstall(): void
    {
        // The integration pin: whatever the host's posture, the line exists
        // and the gate never fails an install for it (WARN class).
        [$exit, $out] = $this->runCli('--root=' . $this->root);

        $this->assertSame(0, $exit, $out);
        $this->assertStringContainsString('opcache posture', $out);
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
            if (is_dir($path)) {
                $this->removeDir($path);
            } else {
                chmod($path, 0666);
                unlink($path);
            }
        }
        rmdir($dir);
    }
}