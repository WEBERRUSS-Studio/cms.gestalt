<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use PHPUnit\Framework\TestCase;

/**
 * The published copy of the application must carry the SAME rule files as the
 * development tree — and the build must check that before it attaches the copy.
 *
 * Why this exists (QUALITY-21, measured 2026-12-08 on `main` @ `c123b305`):
 * `bin/publish-github.sh` attaches the published branch as `./github` inside the
 * served root, and its pre-flight asserted that the **parent** `.htaccess` and
 * `nginx.conf` refuse `/github/`. A nested checkout that carries its own rule
 * files answers for itself — the C23 limit, arriving from the other side — and
 * the mirror's copy is the *published* revision. On this host that copy was
 * 10 783 B / 12 `RewriteRule` lines dated 2026-12-01 while the app's was
 * 14 695 B / 14 lines dated 2026-12-08. Measured at the app route, two hours
 * after PR #67 put the general dot rule into `main`:
 *
 *   GET /github/                          200  8 156 B   a second, stale CMS
 *   GET /github/panel/                    200 11 702 B   a second admin panel
 *   GET /github/.git                       200    66 B   absolute install path
 *   GET /github/.github/workflows/ci.yml   200  6 518 B   CI config, runner labels
 *   GET /content/                          403           the root rules work at the root
 *
 * So the hardened policy governed the root and the exposed copy kept serving
 * dot paths — with every CI job green, because `HtaccessSyntaxTest` pins rule
 * literals, not the files a running mirror consults.
 *
 * The guard therefore compares the two files the request actually consults, and
 * it is asserted in both directions: equal files must pass, or a guard that
 * refuses everything looks like a working guard.
 */
final class PublishedRulesGuardTest extends TestCase
{
    private const RULE_FILES = ['.htaccess', 'nginx.conf'];

    private string $dir = '';

    private static function guard(): string
    {
        return dirname(__DIR__, 2) . '/bin/check-published-rules.sh';
    }

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/gestalt-published-rules-' . uniqid('', true);
        mkdir($this->dir . '/app', 0755, true);
        mkdir($this->dir . '/published', 0755, true);
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    public function testTheGuardScriptExistsAndIsExecutable(): void
    {
        $this->assertFileExists(self::guard(), 'bin/check-published-rules.sh is the guard QUALITY-21 asks for');
        $this->assertTrue(is_executable(self::guard()), 'the release path has to be able to run it');
    }

    public function testIdenticalRuleSetsPass(): void
    {
        foreach (self::RULE_FILES as $file) {
            $this->write($this->dir . '/app', $file, "# current\nRewriteRule ^content/ - [F,L]\n");
            $this->write($this->dir . '/published', $file, "# current\nRewriteRule ^content/ - [F,L]\n");
        }

        $run = $this->runGuard($this->dir . '/app', $this->dir . '/published');

        $this->assertSame(0, $run['code'], 'equal rule files must pass, or the guard is noise:' . $run['output']);
    }

    /**
     * The failure that actually happened: the published copy kept an older rule
     * file, and that file — not the parent's — is what serves a request under
     * `github/`. The refusal has to name the file, because "the build differs"
     * is a message that gets rerun instead of read.
     */
    public function testAStaleRuleFileInThePublishedCopyIsRefused(): void
    {
        $this->write($this->dir . '/app', '.htaccess', "# current\nRewriteRule (^|/)\\. - [F,L]\n");
        $this->write($this->dir . '/published', '.htaccess', "# 2026-12-01\nRewriteRule ^\\.cache/ - [F,L]\n");
        $this->write($this->dir . '/app', 'nginx.conf', "location ~ /\\. {\n    deny all;\n}\n");
        $this->write($this->dir . '/published', 'nginx.conf', "location ~ /\\. {\n    deny all;\n}\n");

        $run = $this->runGuard($this->dir . '/app', $this->dir . '/published');

        $this->assertSame(1, $run['code'], 'a stale rule file in the published copy must fail the build:' . $run['output']);
        $this->assertStringContainsString('.htaccess', $run['output'], 'the message names the file that differs');
        $this->assertStringNotContainsString('nginx.conf differs', $run['output'], 'it does not blame the file that matches');
    }

    /**
     * A rule file missing from the published tree is the same exposure in a
     * different shape — the publish filter rewriting or dropping a dotfile would
     * leave the copy with no refusal at all.
     */
    public function testARuleFileMissingFromThePublishedCopyIsRefused(): void
    {
        $this->write($this->dir . '/app', '.htaccess', "RewriteRule ^content/ - [F,L]\n");
        $this->write($this->dir . '/published', '.htaccess', "RewriteRule ^content/ - [F,L]\n");
        $this->write($this->dir . '/app', 'nginx.conf', "location ^~ /content/ { deny all; }\n");
        // published/nginx.conf deliberately absent

        $run = $this->runGuard($this->dir . '/app', $this->dir . '/published');

        $this->assertSame(1, $run['code'], 'a missing rule file must fail the build:' . $run['output']);
        $this->assertStringContainsString('nginx.conf', $run['output']);
    }

    /**
     * Mirror mode: the same comparison against the generated folder on a running
     * host, so the condition can be checked without rebuilding. This is the mode
     * that would have named the exposure on 2026-12-08 before anybody probed it.
     */
    public function testMirrorModeComparesTheAttachedCopyWithTheApp(): void
    {
        $app = $this->dir . '/root';
        mkdir($app . '/github', 0755, true);
        $this->write($app, '.htaccess', "RewriteRule (^|/)\\. - [F,L]\n");
        $this->write($app, 'nginx.conf', "location ~ /\\. {\n    deny all;\n}\n");
        $this->write($app . '/github', '.htaccess', "RewriteRule ^\\.cache/ - [F,L]\n");
        $this->write($app . '/github', 'nginx.conf', "location ~ /\\. {\n    deny all;\n}\n");

        $run = $this->runGuard($app, null);

        $this->assertSame(1, $run['code'], 'the attached copy with older rules is a live exposure:' . $run['output']);
        $this->assertStringContainsString('github/.htaccess', $run['output'], 'the message names the served path');
    }

    /**
     * No mirror attached is not a failure — most checkouts have none. The guard
     * says so and exits 0, and the message is what keeps a human from reading a
     * silent pass as a verified host (the QUALITY-16 lesson: assert the subject).
     */
    public function testMirrorModeWithoutAMirrorReportsAndPasses(): void
    {
        $app = $this->dir . '/root';
        mkdir($app, 0755, true);
        $this->write($app, '.htaccess', "RewriteRule ^content/ - [F,L]\n");
        $this->write($app, 'nginx.conf', "location ^~ /content/ { deny all; }\n");

        $run = $this->runGuard($app, null);

        $this->assertSame(0, $run['code'], 'no mirror means nothing to compare:' . $run['output']);
        $this->assertStringContainsString('github', $run['output'], 'and the output says why nothing was compared');
    }

    /**
     * The build has to run the guard **before** it reports success — and since
     * QUALITY-21 (a) it never attaches the mirror at all, so the assertion
     * moved from "before the attach" to "before the build ends". Order is still
     * the whole point: a guard that reports a stale copy after the fact is a
     * post-mortem, not a guard.
     */
    public function testTheBuildGuardsBeforeItLeavesTheMirrorBehind(): void
    {
        $script = (string) file_get_contents(dirname(__DIR__, 2) . '/bin/publish-github.sh');

        $call = strpos($script, '"$APP_DIR/bin/check-published-rules.sh"');
        $detach = strpos($script, '"$APP_DIR/bin/detach-published-mirror.sh"');

        $this->assertNotFalse($call, 'the build must call the guard, not merely describe it');
        $this->assertNotFalse($detach, 'the build ends by detaching — PublishedMirrorDetachmentTest owns that act');
        $this->assertLessThan((int) $detach, (int) $call, 'the guard runs before the build finishes with the folder');
    }

    /**
     * @return array{code: int, output: string}
     */
    private function runGuard(string $appRoot, ?string $publishedRoot): array
    {
        $cmd = 'bash ' . escapeshellarg(self::guard());
        $cmd .= $publishedRoot === null
            ? ' --mirror ' . escapeshellarg($appRoot)
            : ' ' . escapeshellarg($appRoot) . ' ' . escapeshellarg($publishedRoot);
        $cmd .= ' 2>&1';

        $out = [];
        $code = 0;
        exec($cmd, $out, $code);

        return ['code' => $code, 'output' => implode("\n", $out)];
    }

    private function write(string $root, string $file, string $content): void
    {
        if (!is_dir($root)) {
            mkdir($root, 0755, true);
        }
        file_put_contents($root . '/' . $file, $content);
    }
}
