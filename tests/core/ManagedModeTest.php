<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use gestalt\Log;
use gestalt\ManagedMode;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * ManagedMode — the flag contract and the 403 guard (Decision 0060, MGD-02).
 *
 * Isolation: the suite's SITE_MANAGED_FILE points at tests/tmp/site/managed.php
 * (tests/bootstrap.php), so a test toggles the flag file itself and the real
 * installation state is never read or written (the test-isolation pattern).
 * The log is pointed at a temp dir and forced to INFO so the flag's warning
 * lines are readable; both statics are restored in tearDown.
 */
final class ManagedModeTest extends TestCase
{
    private string $tmp = '';
    private string $flag = '';
    private string $logDir = '';

    private ?string $savedLogDir = null;
    private ?int $savedMinLevel = null;

    protected function setUp(): void
    {
        $this->tmp = sys_get_temp_dir() . '/gestalt-managedmode-' . uniqid('', true);
        mkdir($this->tmp, 0755, true);

        // The one address — the test never hand-builds the path.
        $this->flag = site_managed_file();
        $this->clearFlag();

        $this->logDir = $this->tmp . '/.logs';
        $logDir = new ReflectionProperty(Log::class, 'logDir');
        $minLevel = new ReflectionProperty(Log::class, 'minLevel');
        $this->savedLogDir = $logDir->getValue();
        $this->savedMinLevel = $minLevel->getValue();
        $logDir->setValue(null, $this->logDir);
        $minLevel->setValue(null, Log::INFO);
    }

    protected function tearDown(): void
    {
        $logDir = new ReflectionProperty(Log::class, 'logDir');
        $minLevel = new ReflectionProperty(Log::class, 'minLevel');
        $logDir->setValue(null, $this->savedLogDir);
        $minLevel->setValue(null, $this->savedMinLevel);

        $this->clearFlag();
        $this->removeTree($this->tmp);
    }

    // ==================================================================
    // enabled(): the flag contract
    // ==================================================================

    public function testTheAbsentFlagIsOffAndSilent(): void
    {
        $this->assertFalse(ManagedMode::enabled());
        // Missing is the normal state of every self-hosted install — no line.
        $this->assertStringNotContainsString('Managed-mode', $this->logContents());
    }

    public function testATrueFlagTurnsTheModeOn(): void
    {
        $this->writeFlag('<?php return true;' . "\n");

        $this->assertTrue(ManagedMode::enabled());
        $this->assertStringNotContainsString('Managed-mode', $this->logContents());
    }

    public function testAFileWithoutAReturnCountsAsOn(): void
    {
        // include of a file without an explicit return evaluates to 1 — the
        // flag's existence carries the mode (Decision 0060 E1: "its existence
        // is the mode"), a bare PHP file is on.
        $this->writeFlag('<?php' . "\n");

        $this->assertTrue(ManagedMode::enabled());
    }

    public function testAFalsyFlagIsOffWithOneWarning(): void
    {
        // The CLI writes `return true;` and removes the file to turn the mode
        // off — a present-but-falsy flag is a hand-edited anomaly.
        $this->writeFlag('<?php return false;' . "\n");

        $this->assertFalse(ManagedMode::enabled());
        $this->assertStringContainsString('does not return true', $this->logContents());
    }

    public function testAMalformedFlagIsOffWithOneWarning(): void
    {
        // A parse error in an included file is a Throwable since PHP 7 — the
        // guard logs it and ignores it; it never takes the site down.
        $this->writeFlag('<?php return' . "\n");

        $this->assertFalse(ManagedMode::enabled());
        $this->assertStringContainsString('malformed', $this->logContents());
    }

    public function testAThrowingFlagIsOffWithOneWarning(): void
    {
        $this->writeFlag("<?php throw new \\RuntimeException('flag boom');\n");

        $this->assertFalse(ManagedMode::enabled());
        $this->assertStringContainsString('malformed', $this->logContents());
        $this->assertStringContainsString('flag boom', $this->logContents());
    }

    public function testTheFlagIsReadPerRequest(): void
    {
        // No static cache: a request must see the operator's latest act.
        $this->writeFlag('<?php return true;' . "\n");
        $this->assertTrue(ManagedMode::enabled());

        $this->clearFlag();
        $this->assertFalse(ManagedMode::enabled());
    }

    // ==================================================================
    // requireOff(): the 403 guard
    // ==================================================================

    public function testRequireOffIsSilentWhenTheModeIsOff(): void
    {
        // Reaching the assertion at all proves no exit happened; the empty
        // buffer proves nothing was emitted.
        ob_start();
        ManagedMode::requireOff();
        $out = (string) ob_get_clean();

        $this->assertSame('', $out);
    }

    public function testRequireOffEmitsThe403ShapeWhenOn(): void
    {
        if (!is_writable(dirname($this->flag))) {
            $this->markTestSkipped('the test scratch tree is not writable');
        }
        $this->writeFlag('<?php return true;' . "\n");

        $repo = dirname(__DIR__, 2);
        $child = $this->tmp . '/child.php';
        $code = "<?php\n"
            . "define('SITE_MANAGED_FILE', " . var_export($this->flag, true) . ");\n"
            . "define('BASE_PATH', " . var_export($repo, true) . ");\n"
            . "require " . var_export($repo . '/core/autoloader.php', true) . ";\n"
            . "\\gestalt\\Autoloader::register();\n"
            . "require " . var_export($repo . '/core/helpers.php', true) . ";\n"
            . "register_shutdown_function(function () { echo \"\\nSTATUS:\" . (http_response_code() ?: 0); });\n"
            . "\\gestalt\\ManagedMode::requireOff();\n";
        file_put_contents($child, $code);

        $out = (string) shell_exec('php ' . escapeshellarg($child) . ' 2>/dev/null');

        $this->assertMatchesRegularExpression('/\nSTATUS:(\d+)\s*$/', $out, "the child produced no STATUS line: {$out}");
        $this->assertStringContainsString('STATUS:403', $out);

        $json = substr($out, 0, -strlen((string) preg_match('/\nSTATUS:\d+\s*$/', $out, $m) ? $m[0] : ''));
        $body = json_decode($json, true);
        $this->assertIsArray($body, "the child answered no JSON: {$out}");

        // The one response path (Decision 0052): no new wire fields.
        $this->assertSame(['success', 'message', 'errors'], array_keys($body));
        $this->assertFalse($body['success']);
        $this->assertStringContainsString('managed mode', (string) $body['message']);
        $this->assertSame([], $body['errors']);
    }

    // ==================================================================
    // The write-path pin (MGD-02 § 4)
    // ==================================================================

    public function testNoPanelWritePathTouchesTheFlag(): void
    {
        $repo = dirname(__DIR__, 2);
        $files = [];
        exec('git -C ' . escapeshellarg($repo) . ' ls-files -- api core 2>/dev/null', $files);
        $this->assertNotEmpty($files, 'git ls-files must list the api/ and core/ trees');

        // The only files in the scanned trees allowed to know the flag's
        // address: the helper that resolves it, the class that reads it, and
        // the api entry point that defines the constant (address plumbing,
        // exactly what SITE_CONFIG_FILE carries — defining the address is not
        // touching the flag). MGD-04's CLI writer lives in cli/ — outside
        // this scan, because the CLI is the channel. The static export's
        // render helper (QUALITY-99) rides the same plumbing in reverse: it
        // names the address only to hand the parent's defined constants to
        // the render subprocess as one env blob — it writes no site file at
        // all, and dropping the name would silently diverge a customised
        // install's render from its own addresses.
        $knownFlagFiles = [
            'core/helpers-files.php',
            'core/managed/managed-mode.php',
            'api/bootstrap.php',
            'core/cli/static-export-renderer.php',
        ];

        $writersChecked = 0;
        foreach ($files as $file) {
            if (!str_ends_with($file, '.php') || !is_file($repo . '/' . $file)) {
                continue;
            }
            $src = (string) file_get_contents($repo . '/' . $file);
            $touchesFlag = str_contains($src, 'site_managed_file')
                || str_contains($src, 'SITE_MANAGED_FILE')
                || str_contains($src, 'managed.php');

            if ($touchesFlag) {
                $this->assertContains(
                    $file,
                    $knownFlagFiles,
                    "{$file} knows the flag's address but is not the helper or the reader"
                );
            }

            // The config writers: read-modify-write of site/config.php under
            // the lock — none of them may target the flag (Decision 0060's
            // flag-file precision: the flag lives outside every panel write
            // path by construction). The defining file itself is not a
            // caller: it carries both the lock and the flag's address.
            if (str_contains($src, 'withSiteConfigLock(') && !str_contains($src, 'function withSiteConfigLock(')) {
                $writersChecked++;
                $this->assertFalse($touchesFlag, "{$file} is a config writer that touches the flag");
            }
        }

        $this->assertGreaterThan(0, $writersChecked, 'the enumeration found no config writers — the scan is stale');
        // api/site.php is named in the task's enumeration: verify it is among them.
        $this->assertStringContainsString(
            'withSiteConfigLock(',
            (string) file_get_contents($repo . '/api/site.php')
        );
    }

    public function testTheSuiteNeverReadsTheRealFlag(): void
    {
       // The test-isolation pattern applied to the flag: the suite's address
        // is the scratch path, never the installation's.
        $this->assertSame(TESTS_DIR . '/tmp/site/managed.php', site_managed_file());
        $this->assertNotSame(BASE_PATH . '/site/managed.php', site_managed_file());
    }

    // ==================================================================
    // state() — the diagnosis for the operator surfaces (OPR-05)
    // ==================================================================

    public function testStateReadsAbsentWhenTheFlagIsMissing(): void
    {
        $this->clearFlag();
        $this->assertSame('absent', ManagedMode::state());
    }

    public function testStateReadsOnWhenTheFlagReturnsTrue(): void
    {
        $this->writeFlag("<?php return true;\n");
        $this->assertSame('on', ManagedMode::state());
        $this->assertTrue(ManagedMode::enabled());
    }

    public function testStateReadsFalsyWhenTheFlagReturnsNothingTruthy(): void
    {
        $this->writeFlag("<?php return false;\n");
        $this->assertSame('falsy', ManagedMode::state());
    }

    public function testStateReadsMalformedWhenTheFlagDoesNotParse(): void
    {
        // A parse error in an included file is a Throwable since PHP 7 —
        // state() classifies it, enabled() keeps its warning contract.
        // ('unreadable' is not tested: chmod cannot hide a file from root.)
        $this->writeFlag("<?php return true");
        $this->assertSame('malformed', ManagedMode::state());
    }

    public function testStateIsPureItLogsNothing(): void
    {
        // The diagnosis must not duplicate the runtime warning contract:
        // repeated state() reads on an anomalous flag stay silent.
        $this->writeFlag("<?php return false;\n");
        ManagedMode::state();
        ManagedMode::state();
        $this->assertSame('', $this->logContents());
    }

    // ==================================================================
    // Scaffolding
    // ==================================================================

    private function writeFlag(string $contents): void
    {
        $dir = dirname($this->flag);
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        file_put_contents($this->flag, $contents);
    }

    private function clearFlag(): void
    {
        if (is_file($this->flag)) {
            @unlink($this->flag);
        }
    }

    private function logContents(): string
    {
        $file = $this->logDir . '/' . date('Y-m') . '.log';
        return is_file($file) ? (string) file_get_contents($file) : '';
    }

    private function removeTree(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $dir . '/' . $entry;
            is_dir($path) && !is_link($path) ? $this->removeTree($path) : @unlink($path);
        }
        @rmdir($dir);
    }
}
