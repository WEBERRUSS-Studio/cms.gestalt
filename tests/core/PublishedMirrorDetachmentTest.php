<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use PHPUnit\Framework\TestCase;

/**
 * QUALITY-21, placement choice (a): the build leaves NO published-branch
 * checkout attached inside the served root.
 *
 * Measured 2026-12-08 with the build's own guards satisfied and every CI job
 * green — `/github/` 200 (8 156 B, a stale second CMS), `/github/panel/` 200,
 * `/github/.git` 200 (`gitdir: …/.git/worktrees/github`, an absolute
 * installation path), `/github/.github/workflows/ci.yml` 200 (the CI
 * configuration). A nested checkout answers for itself: the copy carries its
 * own `.htaccess`, and that copy is the PUBLISHED revision — `main`'s hardened
 * rule file never governs requests into `github/`. So no parent refusal,
 * however correct, can fix the surface; the surface has to not exist.
 *
 * `bin/publish-github.sh` builds the filtered branch in a temporary clone and
 * used to end by attaching it as `./github` "a folder you can look at". A
 * folder to look at does not have to be a URL surface, so the build now ends
 * by DETACHING it, through `bin/detach-published-mirror.sh` (a separate script
 * so the behaviour is testable without running a whole filtered build), and
 * prints the one command that brings the folder back for an hour of reading.
 *
 * The guards stay where they are — `PublishedRulesGuardTest` covers the
 * rule-file assertion, `HtaccessSyntaxTest` keeps pinning the `github/`
 * refusals, because an operator may still attach the folder by hand and the
 * next build must then refuse a weaker copy.
 */
final class PublishedMirrorDetachmentTest extends TestCase
{
    private string $repo = '';

    protected function setUp(): void
    {
        $this->repo = dirname(__DIR__, 2) . '/tests/tmp/q21-detach-' . uniqid();
        mkdir($this->repo, 0777, true);
        $this->git(['init', '--quiet', '--initial-branch=main', $this->repo]);
        file_put_contents($this->repo . '/index.php', "<?php echo 'x';\n");
        $this->git(['-C', $this->repo, 'add', '-A']);
        $this->git(['-C', $this->repo, '-c', 'user.email=t@example.com', '-c', 'user.name=t', 'commit', '--quiet', '-m', 'seed']);
        $this->git(['-C', $this->repo, 'branch', 'published']);
    }

    protected function tearDown(): void
    {
        $this->removeDir($this->repo);
    }

    public function testTheDetachToolExistsAndIsExecutable(): void
    {
        $tool = self::tool();
        $this->assertFileExists($tool, 'QUALITY-21 (a): the build ends by detaching the mirror, through a tool the tests can run');
        $this->assertTrue(is_executable($tool), $tool . ' must be runnable as bin/detach-published-mirror.sh');
    }

    public function testAnAttachedGeneratedMirrorIsGoneAfterwards(): void
    {
        $this->attachMirror();

        $run = $this->runTool([$this->repo]);

        $this->assertSame(0, $run['code'], "detaching must succeed:\n$run[output]");
        $this->assertFileDoesNotExist($this->repo . '/github', 'a served second copy of the product must not survive the build');
        $this->assertStringNotContainsString(
            'worktree ' . $this->repo . '/github',
            $this->git(['-C', $this->repo, 'worktree', 'list', '--porcelain']),
            'the worktree registration must go too, or the branch stays checked out and the next build is refused'
        );
        $this->assertSame(
            'published',
            trim($this->git(['-C', $this->repo, 'rev-parse', '--abbrev-ref', 'published'])),
            'the branch itself is untouched — this removes a checkout, not the published history'
        );
    }

    public function testLocalModificationsInAGeneratedMirrorAreDiscardedNotBlocking(): void
    {
        // The folder is generated output: the old attach path already discarded
        // local changes ("der Ordner ist generierter Output"). Detaching must
        // not become the thing that stops a release because someone poked at a
        // generated file.
        $this->attachMirror();
        file_put_contents($this->repo . '/github/dirty.txt', 'hand edit in generated output');

        $run = $this->runTool([$this->repo]);

        $this->assertSame(0, $run['code'], "a dirty generated mirror must not block the build:\n$run[output]");
        $this->assertFileDoesNotExist($this->repo . '/github');
        $this->assertMatchesRegularExpression('/[Dd]irty|[Aa]enderungen|discard/', $run['output'], 'the discard is reported, not silent');
    }

    public function testNothingAttachedIsNotAnError(): void
    {
        $run = $this->runTool([$this->repo]);

        $this->assertSame(0, $run['code'], "idempotent: no mirror is the normal state now\n$run[output]");
        $this->assertFileDoesNotExist($this->repo . '/github', 'detaching must not create the folder it removes');
    }

    public function testTheToolNamesHowToLookAtThePublishedBranchAgain(): void
    {
        // The row's point: the folder was kept because it is inspectable. The
        // detached state has to say what to run instead, or the next operator
        // "fixes" it by attaching the mirror permanently.
        $run = $this->runTool([$this->repo]);

        $this->assertStringContainsString('worktree add', $run['output'], 'the report names the inspection command');
        $this->assertStringContainsString('published', $run['output'], 'and names the branch to inspect');
    }

    public function testTheBuildNeverAttachesTheMirrorAndAlwaysEndsDetached(): void
    {
        $script = (string) file_get_contents(dirname(__DIR__, 2) . '/bin/publish-github.sh');

        $this->assertStringNotContainsString(
            'worktree add --quiet "$PUBLIC_DIR"',
            $script,
            'the build must not attach a served second copy at all — a guard cannot reach inside a nested checkout'
        );
        $this->assertStringContainsString(
            'detach-published-mirror.sh',
            $script,
            'the build ends by detaching, and it calls the tool rather than describing it'
        );
        // Mid-build it may still materialise the folder to prove the boot; that
        // is fine, the assertion that matters is that no path is left attached.
        $this->assertMatchesRegularExpression(
            '/detach-published-mirror\.sh[^\n]*\$MAIN_ROOT/',
            $script,
            'the detach call is bound to the repository root it was building'
        );
    }

    public function testTheRefusalGuardsSurviveTheDetach(): void
    {
        // Detaching removes the surface this build creates; it does not remove
        // the reason the surface was dangerous. An operator who attaches the
        // folder by hand must still meet both guards at the next build.
        $script = (string) file_get_contents(dirname(__DIR__, 2) . '/bin/publish-github.sh');

        $this->assertStringContainsString('check-published-rules.sh', $script, 'the copy\'s own rules are still asserted');
        // The two refusal literals the build greps for, verbatim from its guard
        // list — a reworded guard that stops checking is what this asserts.
        $this->assertStringContainsString('RewriteRule \^$WORKTREE_DIR/ - \[F,L\]', $script, 'the parent .htaccess refusal is still asserted');
        $this->assertStringContainsString('location \^~ /$WORKTREE_DIR/.*deny all', $script, 'the parent nginx refusal is still asserted');
        $call = (int) strpos($script, '"$APP_DIR/bin/check-published-rules.sh"');
        $detach = (int) strpos($script, '"$APP_DIR/bin/detach-published-mirror.sh"');
        $this->assertLessThan($detach, $call, 'a weaker copy is refused before the build reports success');
    }

    public function testTheRouteProbeStillProtectsAHandAttachedMirror(): void
    {
        // Subtask 5: the probe keeps its mirror entries, because the folder can
        // still appear by hand — and the HtaccessSyntaxTest literals stay with it.
        $probe = (string) file_get_contents(dirname(__DIR__, 2) . '/bin/check-worktree-routes.sh');
        $this->assertStringContainsString('github', $probe);

        $literals = (string) file_get_contents(dirname(__DIR__, 2) . '/tests/core/HtaccessSyntaxTest.php');
        $this->assertStringContainsString('github', $literals, 'the github/ refusal literals stay pinned while the path can exist');
    }

    public function testTheReleasePathProbesTheServedRouteOrSaysItSkipped(): void
    {
        // DoD: "the app-route probe runs in the release path, or is recorded as
        // impossible there with the skip made visible". CI cannot do it — the
        // deny rules belong to Apache/nginx and CI's own boot proof uses
        // `php -S`, which ignores `.htaccess` entirely — so the release act on
        // the served host is where it belongs, and a host without a served
        // route must hear "skipped", never a green tick.
        $script = (string) file_get_contents(dirname(__DIR__, 2) . '/bin/publish-github.sh');

        $this->assertStringContainsString(
            'check-public-paths.sh',
            $script,
            'the release path runs the app-route probe instead of leaving it to a human memory'
        );
        $this->assertMatchesRegularExpression(
            '/SKIP[^A-Z]*visible|visible[^\n]*skip/i',
            $script,
            'the no-route case is announced as a skip, not passed over'
        );

        // Pre-flight: the probe has to run BEFORE the history is rebuilt, so a
        // refusing host costs nothing.
        $probe = (int) strpos($script, 'check-public-paths.sh');
        $clone = (int) strpos($script, 'git clone --quiet --no-hardlinks "$SOURCE" "$CLONE"');
        $this->assertLessThan($clone, $probe, 'the served route is checked before the build starts');
    }

    private static function tool(): string
    {
        return dirname(__DIR__, 2) . '/bin/detach-published-mirror.sh';
    }

    private function attachMirror(): void
    {
        $this->git(['-C', $this->repo, 'worktree', 'add', '--quiet', 'github', 'published']);
    }

    /**
     * @param list<string> $args
     * @return array{code: int, output: string}
     */
    private function runTool(array $args): array
    {
        $process = proc_open(
            array_merge(['bash', self::tool()], $args),
            [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );
        if (!is_resource($process)) {
            $this->fail('cannot start ' . self::tool());
        }

        $output = (string) stream_get_contents($pipes[1]) . (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return ['code' => proc_close($process), 'output' => $output];
    }

    private function git(array $args): string
    {
        $cmd = 'git';
        foreach ($args as $arg) {
            $cmd .= ' ' . escapeshellarg($arg);
        }

        return (string) shell_exec($cmd . ' 2>&1');
    }

    private function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        ) as $item) {
            $item->isDir() ? @rmdir($item->getPathname()) : @unlink((string) $item->getPathname());
        }
        @rmdir($dir);
    }
}
