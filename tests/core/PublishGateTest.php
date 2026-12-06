<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use PHPUnit\Framework\TestCase;

/**
 * The gate in bin/publish-github.sh, exercised against scratch repositories.
 *
 * Why this file exists. The gate is the only thing standing between a filtered
 * history and a public one, and it had two ways to report success without having
 * inspected anything:
 *
 * 1. The content scan runs one `grep -aoP` per deny pattern. A content list with
 *    no deny pattern therefore runs zero patterns, finds zero hits, and prints
 *    "clean" — the same defect class the path scan already carries a floor for
 *    (a scan that inspects nothing is not a clean scan, measured 2026-11-30).
 * 2. A denied value is printed verbatim in the refusal line. A deny rule exists
 *    to catch credentials, so the refusal line was a place where a caught
 *    credential is echoed — into a terminal, and into a CI log the moment the
 *    gate runs in one.
 *
 * Every test here builds a throwaway app directory (the script, the two rule
 * files) and a throwaway repository, the way BackupScriptTest does for
 * bin/backup.sh. Nothing touches the project's own history.
 */
final class PublishGateTest extends TestCase
{
    private static string $script;

    private string $dir;

    private string $app;

    private string $repo;

    public static function setUpBeforeClass(): void
    {
        self::$script = dirname(__DIR__, 2) . '/bin/publish-github.sh';

        if (!is_file(self::$script)) {
            self::markTestSkipped('bin/publish-github.sh is missing — there is no gate to test');
        }
        exec('git --version', $out, $code);
        if ($code !== 0) {
            self::markTestSkipped('git is not available — the gate cannot run');
        }
    }

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/gestalt-publish-gate-' . uniqid('', true);
        $this->app = $this->dir . '/app';
        mkdir($this->app . '/bin', 0755, true);

        copy(self::$script, $this->app . '/bin/publish-github.sh');
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    /**
     * A repository whose whole history is one commit touching one file.
     *
     * @param array<string, string> $files path => content, relative to the repo
     */
    private function makeRepo(array $files = ['README.md' => "# scratch\n"]): string
    {
        $this->repo = $this->dir . '/repo';
        mkdir($this->repo, 0755, true);

        foreach ($files as $path => $content) {
            $full = $this->repo . '/' . $path;
            if (!is_dir(dirname($full))) {
                mkdir(dirname($full), 0755, true);
            }
            file_put_contents($full, $content);
        }

        $this->git('init -q');
        $this->git('config user.email gate-test@example.invalid');
        $this->git('config user.name Gate Test');
        $this->git('add -A');
        $this->git('commit -qm scratch');

        return $this->repo;
    }

    private function git(string $args): string
    {
        $out = [];
        $code = 0;
        exec('git -C ' . escapeshellarg($this->repo) . ' ' . $args . ' 2>&1', $out, $code);
        if ($code !== 0) {
            self::fail('git ' . $args . ' failed: ' . implode("\n", $out));
        }

        return implode("\n", $out);
    }

    /**
     * The two rule files. Both are required by the script, and the test is about
     * what each of their contents does to the gate's verdict.
     */
    private function writeRules(string $paths, string $scan): void
    {
        file_put_contents($this->app . '/bin/publish-paths.txt', $paths);
        file_put_contents($this->app . '/bin/publish-scan.txt', $scan);
    }

    /** @return array{code: int, output: string} */
    private function runGate(string $rev = 'HEAD'): array
    {
        $cmd = 'bash ' . escapeshellarg($this->app . '/bin/publish-github.sh')
            . ' --gate ' . escapeshellarg($this->repo) . ' ' . escapeshellarg($rev) . ' 2>&1';
        $out = [];
        $code = 0;
        exec($cmd, $out, $code);

        return ['code' => $code, 'output' => implode("\n", $out)];
    }

    private const ONE_PUBLIC_PATH = "public\tREADME.md\n";

    /** A deny rule that matches nothing in the fixture: the healthy case. */
    private const QUIET_DENY = "deny\tGATE-FIXTURE-NEVER-MATCHES-[0-9]+\n";

    public function testAHealthyScratchRepositoryPasses(): void
    {
        $this->writeRules(self::ONE_PUBLIC_PATH, self::QUIET_DENY);
        $this->makeRepo();

        $result = $this->runGate();

        self::assertSame(0, $result['code'], "the gate refused a clean scratch repository:\n" . $result['output']);
        self::assertStringContainsString('clean', $result['output']);
    }

    /**
     * A content list with no deny pattern runs zero patterns. That is a scan that
     * inspected nothing, and it may not report clean.
     */
    public function testAContentListWithoutADenyPatternIsRefused(): void
    {
        $this->writeRules(self::ONE_PUBLIC_PATH, "replace\tGATE-FIXTURE-OLD\tGATE-FIXTURE-NEW\n");
        $this->makeRepo();

        $result = $this->runGate();

        self::assertNotSame(0, $result['code'], "a content list with no deny pattern reported clean:\n" . $result['output']);
        self::assertStringContainsString('deny', strtolower($result['output']));
    }

    /** A path the allowlist never named stays private, whatever its content. */
    public function testAPrivatePathIsRefused(): void
    {
        $this->writeRules(self::ONE_PUBLIC_PATH, self::QUIET_DENY);
        $this->makeRepo([
            'README.md' => "# scratch\n",
            'site/config.php' => "<?php\nreturn ['password_hash' => 'x'];\n",
        ]);

        $result = $this->runGate();

        self::assertNotSame(0, $result['code'], "a private path reached the published set:\n" . $result['output']);
        self::assertStringContainsString('site/config.php', $result['output']);
    }

    /**
     * The refusal names the pattern, the length and a hash — not the value. A
     * denied value is by definition something that must not be echoed: the gate's
     * own output is a log, and a log of a public repository is public.
     */
    public function testTheRefusalDoesNotEchoTheDeniedValue(): void
    {
        $secret = 'FIXTURE-SECRET-VALUE-12345';
        $this->writeRules(
            self::ONE_PUBLIC_PATH,
            "deny\tFIXTURE-SECRET-VALUE-[0-9]+\n"
        );
        $this->makeRepo(['README.md' => "token=$secret\n"]);

        $result = $this->runGate();

        self::assertNotSame(0, $result['code'], "the denied value was not caught:\n" . $result['output']);
        self::assertStringNotContainsString(
            $secret,
            $result['output'],
            "the gate echoed the credential it caught — the refusal line is a log"
        );
        self::assertStringContainsString('FIXTURE-SECRET-VALUE', $result['output'], 'the pattern itself should stay legible');
    }
}