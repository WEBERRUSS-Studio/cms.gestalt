<?php

declare(strict_types=1);

namespace gestalt\tests\core\update;

use PHPUnit\Framework\TestCase;

/**
 * QUALITY-08 (the apply side) — the CHARACTERIZATION net for the post-guard
 * phases of the updater, written BEFORE any apply-side cut (the resumption
 * point's recommendation: the harness decision is the real work; the cut
 * follows the net).
 *
 * Why a subprocess harness: applyUpdate()/downloadUpdate() open with
 * selfUpdateBlockedReason(), and the suite runs inside a git checkout, which
 * the guard blocks (UpdaterGuardTest asserts exactly that refusal —
 * testThisDevEnvironmentIsBlocked names the environment). The post-guard
 * phases — staging, the four security refusals, the atomic swap, the
 * rollback, the migration run — need a BASE_PATH the guard does not block:
 * a fixture directory with no .git above it (sys_get_temp_dir, measured)
 * and update.enabled=true in its site/config.php. Every write the flow makes
 * (swap targets, .backups/, .logs/updates.json, .cache/, staging, the
 * migration's chmod target) lands in the fixture. The harness shape is
 * PasswordGatePrivilegeContractTest's: real processes, real constants, the
 * repository never touched.
 *
 * ZipArchive: the local CLI carries no zip extension — the ZIP scenarios run
 * on CI (the image has it: ci/php-ci.Dockerfile docker-php-ext-install zip)
 * and skip locally, the ExtensionInstallerZipTest pattern. The
 * zip-INDEPENDENT scenarios run everywhere: the refusal ORDER is observable
 * without the extension — SemVer, missing package, the sidecar and the
 * extension refusal itself all fire BEFORE any backup is created.
 *
 * downloadUpdate's network phases (check, signed download, signature
 * verify) are NOT driven here: they need the platform contract
 * (UPDATE-01's territory — the resumption note's record). The sidecar
 * contract IS pinned from the apply side: downloadUpdate writes it,
 * applyUpdate reads it (correct-hash + tampered scenarios).
 */
final class UpdaterApplySideBehaviourTest extends TestCase
{
    private const CORE = __DIR__ . '/../../..';

    private string $fixture = '';

    /** A directory OUTSIDE the fixture — the containment scenario's symlink target. */
    private string $outside = '';

    protected function setUp(): void
    {
        $this->fixture = sys_get_temp_dir() . '/gestalt-apply-side-' . uniqid();
        $this->outside = sys_get_temp_dir() . '/gestalt-apply-outside-' . uniqid();
        mkdir($this->fixture, 0777, true);
        mkdir($this->outside, 0777, true);
    }

    protected function tearDown(): void
    {
        $this->removeDir($this->fixture);
        $this->removeDir($this->outside);
    }

    // ================================================================
    // The zip-independent scenarios — the refusal ORDER, observable
    // without the extension (all four refusals fire before any backup).
    // ================================================================

    public function testAnInvalidVersionIsRefusedBeforeAnythingElse(): void
    {
        $this->buildFixture();
        $report = $this->runScenario("\$result = \$updater->applyUpdate('../evil');", requireZip: false);

        $this->assertFalse($report['result']['success']);
        $this->assertSame('An update version must be a valid SemVer string.', $report['result']['message']);
        $this->assertSame([], $report['backups'], 'the refusal comes before any backup');
    }

    public function testAMissingPackageIsRefused(): void
    {
        $this->buildFixture();
        $report = $this->runScenario("\$result = \$updater->applyUpdate('99.0.0');", requireZip: false);

        $this->assertFalse($report['result']['success']);
        $this->assertSame('Update package not found. Download it first.', $report['result']['message']);
        $this->assertSame([], $report['backups'], 'the refusal comes before any backup');
    }

    public function testATamperedSidecarIsRefusedBeforeAnyBackup(): void
    {
        $this->buildFixture();
        // The sidecar check fires before the archive is ever opened — the
        // package's bytes are irrelevant, so the raw builder works where
        // ZipArchive is absent (the refusal ORDER is observable without it).
        $this->buildZipRaw('99.0.0', ['core/update-target.php' => " UPDATED"], 'tampered');
        $report = $this->runScenario("\$result = \$updater->applyUpdate('99.0.0');", requireZip: false);

        $this->assertFalse($report['result']['success']);
        $this->assertSame(
            'Update package integrity check failed. The file may have been tampered with.',
            $report['result']['message']
        );
        $this->assertSame([], $report['backups'], 'the sidecar refusal comes before any backup');
        $this->assertTrue($report['zipExists'], 'the refused package stays for inspection');
    }

    // SEC-13 (issue #492): the sidecar is not optional — a package the download
    // path never certified must refuse, not silently skip the integrity layer.
    public function testAMissingSidecarRefusesBeforeAnyBackup(): void
    {
        $this->buildFixture();
        $this->buildZipRaw('99.0.0', ['core/update-target.php' => " UPDATED"], sidecar: 'none');
        $report = $this->runScenario("\$result = \$updater->applyUpdate('99.0.0');", requireZip: false);

        $this->assertFalse($report['result']['success']);
        $this->assertSame(
            'Update package integrity check failed. The file may have been tampered with.',
            $report['result']['message'],
            'a package with no provable hash is refused like a tampered one'
        );
        $this->assertSame([], $report['backups'], 'the missing-sidecar refusal comes before any backup');
        $this->assertTrue($report['zipExists'], 'the refused package stays for inspection');
    }

    // SEC-13: the staging name must not be guessable from the clock, and an
    // existing path must never be reused as the staging directory.
    public function testTheStagingNameComesFromACsprngNotFromTheClock(): void
    {
        $this->buildFixture();
        $body = '$s = new \gestalt\UpdateStaging();'
            . '$d = BASE_PATH . "/.stagtest";'
            . '$a = $s->createStagingDir($d, "99.0.0");'
            . '$b = $s->createStagingDir($d, "99.0.0");'
            . '$result = ["a" => $a, "b" => $b];';
        $report = $this->runScenario($body, requireZip: false);

        $this->assertNotNull($report['result']['a']);
        $this->assertNotNull($report['result']['b']);
        $this->assertNotSame($report['result']['a'], $report['result']['b'], 'per-run names differ');
        foreach (['a', 'b'] as $k) {
            $this->assertMatchesRegularExpression(
                '/^staging-99\.0\.0-[0-9a-f]{16}$/',
                basename((string) $report['result'][$k]),
                'the entropy half is 16 hex from random_bytes — the uniqid time shape ('
                . '13 hex, clock-derived, guessable by a local writer) must not return'
            );
        }
    }

    // SEC-13: a release also swaps root files; the rollback must be able to
    // restore them, so they join the backup scope.
    public function testARootFileSwapIsBackedUpAndRollbackRestoresIt(): void
    {
        $this->buildFixture();
        file_put_contents($this->fixture . '/index.php', "<?php // ROOT ORIGINAL\n");
        $this->buildZip('99.0.0', [
            'core/update-target.php' => "<?php // ADDED by the update\n",
            'index.php' => "<?php // ROOT UPDATED\n",
        ], sidecar: 'correct');

        $body = "\$updater->applyUpdate('99.0.0');\n"
            . "\$result = \$updater->rollback('0.1.0');";
        $report = $this->runScenario($body);

        $this->assertTrue($report['result']['success'], json_encode($report['result']));
        $this->assertSame(
            "<?php // ROOT ORIGINAL\n",
            $report['rootIndex'],
            'the swapped root file is restored from the backup — a rollback may not '
            . 'leave a directory-tree from the old version under a root file from the new one'
        );
        $this->assertNotNull($report['backupRootIndex'], 'the root file is inside the backup scope');
    }

    public function testTheZipExtensionRefusalComesBeforeAnyBackup(): void
    {
        // The mirror image: this refusal exists exactly when the extension is
        // ABSENT — locally it fires and is pinned; on CI (the image has zip)
        // it is skipped, the ExtensionInstallerKindTest division of labour.
        if (class_exists('ZipArchive')) {
            $this->markTestSkipped('the zip-extension refusal only exists without the extension (CI has it)');
        }
        $this->buildFixture();
        $this->buildZipRaw('99.0.0', ['core/update-target.php' => " UPDATED"]);
        $report = $this->runScenario("\$result = \$updater->applyUpdate('99.0.0');", requireZip: false);

        $this->assertFalse($report['result']['success']);
        $this->assertSame('ZIP extension is required to apply updates.', $report['result']['message']);
        $this->assertSame([], $report['backups'], 'the extension refusal comes before any backup');
    }

    public function testRollbackWithoutBackupsPinsBothStates(): void
    {
        // (a) no backups directory at all; (b) the directory exists but holds
        // no backups — the guard distinguishes both (UpdateBackup::directory's
        // docblock: "the guard distinguishes ... both answers are pinned").
        $this->buildFixture();
        $report = $this->runScenario("\$result = \$updater->rollback('0.1.0');", requireZip: false);
        $this->assertSame(['success' => false, 'message' => 'No backups found.'], $report['result']);

        mkdir($this->fixture . '/.backups', 0777, true);
        $report = $this->runScenario("\$result = \$updater->rollback('0.1.0');", requireZip: false);
        $this->assertSame(
            ['success' => false, 'message' => 'No backups available for rollback.'],
            $report['result']
        );
    }

    // ================================================================
    // The ZIP scenarios — they run on CI and skip locally.
    // ================================================================

    public function testApplyUpdateSwapsThePackageRunsTheMigrationAndLogsIt(): void
    {
        $this->buildFixture(withTokens: true, withMigrations: true);
        $this->buildZip('99.0.0', [
            'core/update-target.php' => "<?php // UPDATED\n",
            'core/pre-update-marker.php' => "<?php // OVERWRITTEN\n",
        ], sidecar: 'correct');

        $report = $this->runScenario("\$result = \$updater->applyUpdate('99.0.0');");

        $this->assertTrue($report['result']['success'], json_encode($report['result']));
        $this->assertSame(
            'Update applied successfully (2 files updated). Migrations applied: 10200_to_10201-harden-api-tokens',
            $report['result']['message']
        );
        $this->assertSame("<?php // UPDATED\n", $report['updateTarget'], 'the new file landed');
        $this->assertSame(
            "<?php // OVERWRITTEN\n",
            $report['preMarker'],
            'the existing file was swapped'
        );
        $this->assertCount(1, $report['backups'], 'one backup was created');
        $this->assertTrue($report['backupHasPreMarker'], 'the backup carries the pre-update tree');
        $this->assertFalse($report['zipExists'], 'the applied package is cleaned up');
        $this->assertTrue($report['sidecarExists'], 'PINNED AS-IS: the sidecar outlives the apply (orphan recorded)');
        $this->assertCount(1, $report['log'], 'the update log carries exactly the success entry');
        $this->assertSame('99.0.0', $report['log'][0]['version']);
        $this->assertSame('success', $report['log'][0]['status']);
        $this->assertSame(2, $report['log'][0]['files']);
        $this->assertNotEmpty($report['log'][0]['timestamp']);
        $this->assertSame('600', $report['tokensMode'], 'the migration hardened api_tokens.json');
        $this->assertSame(
            ['10200_to_10201-harden-api-tokens'],
            array_keys($report['migrations']['applied'] ?? []),
            'the migration ran and recorded'
        );
    }

    public function testApplyUpdateRefusesPathTraversalAndRestoresTheBackup(): void
    {
        $this->buildFixture();
        $this->buildZip('99.0.0', [
            'core/fine.php' => "<?php // fine\n",
            '../evil.php' => "<?php // evil\n",
        ]);

        $report = $this->runScenario("\$result = \$updater->applyUpdate('99.0.0');");

        $this->assertFalse($report['result']['success']);
        $this->assertSame('Invalid update package (path traversal detected).', $report['result']['message']);
        $this->assertFileDoesNotExist(
            dirname($this->fixture) . '/evil.php',
            'the traversing entry landed nowhere — a success would have written here'
        );
        $this->assertCount(1, $report['backups'], 'the refusal restored the backup it made');
        $this->assertFileDoesNotExist($this->fixture . '/core/fine.php', 'a refused package swaps nothing');
    }

    /**
     * QUALITY-66 — the audit hook that has been waiting since it was declared.
     * The event bootstrap subscribes UPDATE_FAILED to log failed updates, and
     * the tree never dispatched it (measured: the one declared name that no
     * verb fires). A failed apply attempt must fire it once, version and
     * answer in hand.
     */
    public function testAFailedApplyAttemptFiresUpdateFailed(): void
    {
        $this->buildFixture();
        $this->buildZip('99.0.0', [
            'core/fine.php' => "<?php // fine\n",
            '../evil.php' => "<?php // evil\n",
        ]);

        $report = $this->runScenario(
            "\$result = \$updater->applyUpdate('99.0.0');",
            "\\gestalt\\Events::on(\\gestalt\\HookNames::UPDATE_FAILED, static function (\$e) use (&\$events): void { \$events[] = \$e; });"
        );

        $this->assertCount(1, $report['events'], 'the refused attempt fires the audit hook exactly once');
        $this->assertSame(
            ['version' => '99.0.0', 'message' => 'Invalid update package (path traversal detected).'],
            $report['events'][0]
        );
    }

    public function testAnInputRefusalBeforeAnyAttemptFiresNothing(): void
    {
        // The line the dispatch takes: a refused input (invalid version) is an
        // answer, not a failed update — the attempt never opened.
        $this->buildFixture();
        $report = $this->runScenario(
            "\$result = \$updater->applyUpdate('../evil');",
            "\\gestalt\\Events::on(\\gestalt\\HookNames::UPDATE_FAILED, static function (\$e) use (&\$events): void { \$events[] = \$e; });",
            requireZip: false
        );

        $this->assertFalse($report['result']['success']);
        $this->assertSame([], $report['events'], 'the gate stays silent on input refusals');
    }

    public function testApplyUpdateRefusesAnAbsolutePath(): void
    {
        $this->buildFixture();
        $this->buildZip('99.0.0', [
            'core/fine.php' => "<?php // fine\n",
            '/evil.php' => "<?php // evil\n",
        ]);

        $report = $this->runScenario("\$result = \$updater->applyUpdate('99.0.0');");

        $this->assertFalse($report['result']['success']);
        $this->assertSame('Invalid update package (absolute path detected).', $report['result']['message']);
        $this->assertFileDoesNotExist('/evil.php', 'the absolute entry landed nowhere');
        $this->assertFileDoesNotExist($this->fixture . '/core/fine.php', 'a refused package swaps nothing');
    }

    public function testApplyUpdateSkipsUserOwnedFilesAndAppliesTheRest(): void
    {
        $this->buildFixture();
        $this->buildZip('99.0.0', [
            'core/fine.php' => "<?php // fine\n",
            'content/should-not-exist.md' => "---\ntitle: No\n---\n",
        ]);

        $report = $this->runScenario("\$result = \$updater->applyUpdate('99.0.0');");

        $this->assertTrue($report['result']['success'], json_encode($report['result']));
        $this->assertStringContainsString('(1 files updated)', $report['result']['message']);
        $this->assertFileExists($this->fixture . '/core/fine.php', 'the release file applied');
        $this->assertFileDoesNotExist(
            $this->fixture . '/content/should-not-exist.md',
            'the user-owned entry was skipped, not written'
        );
    }

    public function testApplyUpdateRefusesAFileOutsideTheBaseDirectory(): void
    {
        // The containment check is only reachable through a path that passes
        // the traversal check — a symlinked directory inside the installation
        // whose realpath escapes BASE_PATH. core/ is the symlink target here
        // (NOT site/: the guard reads site/config.php, and a symlinked site/
        // would take the config with it — the scenario would then be refused
        // by the guard for the wrong reason).
        $this->buildFixture();
        unlink($this->fixture . '/core/pre-update-marker.php');
        rmdir($this->fixture . '/core');
        symlink($this->outside, $this->fixture . '/core');
        $this->buildZip('99.0.0', ['core/evil.php' => "<?php // evil\n"]);

        $report = $this->runScenario("\$result = \$updater->applyUpdate('99.0.0');");

        $this->assertFalse($report['result']['success']);
        $this->assertSame('Invalid update package (file outside base directory).', $report['result']['message']);
        $this->assertFileDoesNotExist($this->outside . '/evil.php', 'the entry landed outside the installation');
    }

    public function testApplyUpdateRefusesWhenThePlatformRequiresANewerPhp(): void
    {
        $this->buildFixture();
        $this->buildZip('99.0.0', ['core/update-target.php' => "<?php // UPDATED\n"]);

        // The manifest arrives through the channel check's cache entry —
        // the same key UpdateChecker writes (the ARCH-01 writer/reader
        // contract). cache() is a GLOBAL helper (core/helpers.php carries no
        // namespace) — the bare call resolves it from the scenario's global
        // scope; UpdateChecker is a gestalt\ class, it keeps its FQN.
        $pre = "\$cached = ['php_min_version' => '99.0.0'];"
            . " cache()->set(\\gestalt\\UpdateChecker::CACHE_KEY, \$cached);";
        $report = $this->runScenario("\$result = \$updater->applyUpdate('99.0.0');", pre: $pre);

        $this->assertFalse($report['result']['success']);
        $this->assertStringContainsString('This update requires PHP 99.0.0 or higher.', $report['result']['message']);
        $this->assertSame([], $report['backups'], 'the PHP refusal comes before any backup');
    }

    public function testRollbackAfterAnAppliedUpdateRestoresAndLeavesAdditions(): void
    {
        $this->buildFixture();
        $this->buildZip('99.0.0', [
            'core/pre-update-marker.php' => "<?php // OVERWRITTEN\n",
            'core/update-target.php' => "<?php // ADDED by the update\n",
        ]);

        $body = "\$updater->applyUpdate('99.0.0');\n"
            . "\$result = \$updater->rollback('0.1.0');";
        $report = $this->runScenario($body);

        $this->assertTrue($report['result']['success'], json_encode($report['result']));
        $this->assertSame('Rolled back successfully.', $report['result']['message']);
        $this->assertSame(
            "<?php // ORIGINAL\n",
            $report['preMarker'],
            'the modified file is restored from the backup'
        );
        $this->assertFileExists(
            $this->fixture . '/core/update-target.php',
            'PINNED AS-IS: restoreBackup copies back, it does not prune — the update-added file survives'
        );
        $this->assertSame('rollback', $report['log'][1]['status'] ?? null, 'the rollback is logged');
    }

    // ================================================================
    // Builders + harness
    // ================================================================

    /**
     * The fixture installation: the directories the flow reads or writes, a
     * config that passes the guard (no .git above the fixture — measured —
     * and update.enabled=true), and optionally the migration seed.
     */
    private function buildFixture(bool $withTokens = false, bool $withMigrations = false): void
    {
        foreach (['core', 'api', 'panel', 'site', 'content', '.updates', '.logs', '.cache', 'uploads'] as $dir) {
            mkdir($this->fixture . '/' . $dir, 0777, true);
        }
        file_put_contents($this->fixture . '/core/pre-update-marker.php', "<?php // ORIGINAL\n");
        file_put_contents(
            $this->fixture . '/site/config.php',
            "<?php\nreturn [\n"
            . "    'update' => ['enabled' => true],\n"
            . "    'locale' => ['default_locale' => 'en', 'available_locales' => ['en']],\n"
            . "];\n"
        );

        if ($withTokens) {
            $tokens = $this->fixture . '/content/api_tokens.json';
            file_put_contents($tokens, '{"t1": "hash"}');
            chmod($tokens, 0644); // the migration's target: 0644 -> 0600
        }

        if ($withMigrations) {
            // The REAL migration, copied byte-for-byte — the net pins the
            // shipped chain, not a toy. The 0.1.0 -> 99.0.0 gap (100 ->
            // 990000) makes its 10200 -> 10201 step pending (measured:
            // Migrator::pending's from >= installed && to <= target).
            mkdir($this->fixture . '/core/migrations', 0777, true);
            copy(
                self::CORE . '/core/migrations/10200_to_10201-harden-api-tokens.php',
                $this->fixture . '/core/migrations/10200_to_10201-harden-api-tokens.php'
            );
        }
    }

    /** @param array<string,string> $entries filename => content */
    private function buildZip(string $version, array $entries, ?string $sidecar = 'correct'): void
    {
        if (!class_exists('ZipArchive')) {
            $this->markTestSkipped('ZipArchive not available in this PHP build (CI has it)');
        }

        $zipPath = $this->fixture . '/.updates/update-' . $version . '.zip';
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) === true);
        foreach ($entries as $name => $content) {
            $this->assertTrue($zip->addFromString($name, $content));
        }
        $zip->close();

        // The builder is self-diagnosing: if the zip layer normalises a
        // refusal entry name (e.g. '../evil.php'), the fixture would test the
        // wrong thing — say so here, not in a mystery assertion on CI.
        $check = new \ZipArchive();
        $check->open($zipPath);
        $names = [];
        for ($i = 0; $i < $check->numFiles; $i++) {
            $names[] = $check->getNameIndex($i);
        }
        $check->close();
        $this->assertSame(
            array_keys($entries),
            $names,
            'the zip builder normalised the entry names — the refusal fixture needs the manual builder'
        );

        if ($sidecar === 'correct') {
            file_put_contents($zipPath . '.sha256', hash_file('sha256', $zipPath));
        } elseif ($sidecar === 'tampered') {
            file_put_contents($zipPath . '.sha256', str_repeat('a', 64));
        }
    }

    /**
     * The raw builder for the extension-absent scenario: a STORED (no
     * compression) zip written by hand, so the fixture exists even where
     * ZipArchive cannot build it. applyUpdate refuses on the extension check
     * before it ever opens the archive — the bytes only need to be there.
     *
     * @param array<string,string> $entries
     * @param string|null $sidecar 'correct' (default — the flow's download step
     *                             always writes one) | 'tampered' | 'none'
     */
    private function buildZipRaw(string $version, array $entries, ?string $sidecar = 'correct'): void
    {
        $zipPath = $this->fixture . '/.updates/update-' . $version . '.zip';
        $local = '';
        $central = '';
        $offset = 0;
        foreach ($entries as $name => $content) {
            $crc = sprintf('%08X', crc32($content));
            $header = "PK\x03\x04" . pack('v', 20) . pack('v', 0) . pack('v', 0)
                . pack('v', 0) . pack('v', 0) . $crc . pack('V', strlen($content))
                . pack('V', strlen($content)) . pack('v', strlen($name)) . pack('v', 0);
            $local .= $header . $name . $content;
            $central .= "PK\x01\x02" . pack('v', 20) . pack('v', 20) . pack('v', 0) . pack('v', 0)
                . pack('v', 0) . pack('v', 0) . $crc . pack('V', strlen($content))
                . pack('V', strlen($content)) . pack('v', strlen($name)) . pack('v', 0) . pack('v', 0)
                . pack('v', 0) . pack('v', 0) . pack('V', 0) . pack('V', $offset) . $name;
            $offset += strlen($header) + strlen($name) + strlen($content);
        }
        $eocd = "PK\x05\x06" . pack('v', 0) . pack('v', 0)
            . pack('v', count($entries)) . pack('v', count($entries))
            . pack('V', strlen($central)) . pack('V', strlen($local)) . pack('v', 0);
        file_put_contents($zipPath, $local . $central . $eocd);

        if ($sidecar === 'correct') {
            file_put_contents($zipPath . '.sha256', hash_file('sha256', $zipPath));
        } elseif ($sidecar === 'tampered') {
            file_put_contents($zipPath . '.sha256', str_repeat('a', 64));
        }
    }

    /**
     * Run one scenario in a real process against the fixture BASE_PATH and
     * return the report. The scenario body must set $result.
     */
    private function runScenario(string $body, string $pre = '', bool $requireZip = true): array
    {
        if ($requireZip && !class_exists('ZipArchive')) {
            $this->markTestSkipped('ZipArchive not available in this PHP build (CI has it)');
        }

        $fixture = $this->fixture;
        $core = self::CORE;
        $harness = $fixture . '/run-scenario.php';
        file_put_contents($harness, <<<PHP
            <?php
            define('BASE_PATH', '{$fixture}');
            define('BASE_URL', '');
            define('INSTANCE', '{$fixture}');
            define('CONTENT_DIR', BASE_PATH . '/content');
            define('SITE_DIR', BASE_PATH . '/site');
            define('PANEL_DIR', BASE_PATH . '/panel');
            define('UPLOADS_DIR', BASE_PATH . '/uploads');
            define('MEDIA_DIR', BASE_PATH . '/media');
            define('CONTENT_COLLECTIONS_DIR', CONTENT_DIR . '/collections');
            define('CONTENT_TRASH_DIR', CONTENT_DIR . '/trash');
            define('CONTENT_REVISIONS_DIR', CONTENT_DIR . '/revisions');
            define('SITE_TEMPLATES_DIR', SITE_DIR . '/templates');
            define('SITE_COMPONENTS_DIR', SITE_DIR . '/components');

            require_once '{$core}/core/autoloader.php';
            require_once '{$core}/core/version.php';
            require_once '{$core}/core/helpers.php';
            if (!defined('DEBUG')) { define('DEBUG', false); }

            \$updater = \\gestalt\\Updater::instance();
            \$events = [];
            {$pre}
            {$body}

            \$read = static function (string \$path): ?string {
                return is_file(\$path) ? (string) file_get_contents(\$path) : null;
            };
            \$backups = glob(BASE_PATH . '/.backups/backup_*') ?: [];
            echo json_encode([
                'result' => \$result,
                'events' => \$events,
                'log' => \$updater->getUpdateLog(),
                'backups' => \$backups,
                'backupHasPreMarker' => \$backups !== []
                    && is_file(\$backups[0] . '/core/pre-update-marker.php'),
                'preMarker' => \$read(BASE_PATH . '/core/pre-update-marker.php'),
                'updateTarget' => \$read(BASE_PATH . '/core/update-target.php'),
                'rootIndex' => \$read(BASE_PATH . '/index.php'),
                'backupRootIndex' => \$backups !== [] ? \$read(\$backups[0] . '/index.php') : null,
                'zipExists' => is_file(BASE_PATH . '/.updates/update-99.0.0.zip'),
                'sidecarExists' => is_file(BASE_PATH . '/.updates/update-99.0.0.zip.sha256'),
                'tokensMode' => is_file(BASE_PATH . '/content/api_tokens.json')
                    ? decoct(fileperms(BASE_PATH . '/content/api_tokens.json') & 0777)
                    : null,
                'migrations' => is_file(BASE_PATH . '/content/.migrations.json')
                    ? json_decode((string) file_get_contents(BASE_PATH . '/content/.migrations.json'), true)
                    : null,
            ]);
            PHP);

        $out = (string) shell_exec(
            escapeshellarg(PHP_BINARY) . ' -d display_errors=1 ' . escapeshellarg($harness) . ' 2>&1'
        );
        @unlink($harness);

        $report = json_decode($out, true);
        $this->assertIsArray($report, 'the scenario did not report — raw output: ' . substr($out, 0, 400));
        return $report;
    }

    private function removeDir(string $dir): void
    {
        if ($dir === '' || !is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $dir . '/' . $entry;
            is_dir($path) && !is_link($path) ? $this->removeDir($path) : @unlink($path);
        }
        @rmdir($dir);
    }
}
