<?php

declare(strict_types=1);

namespace gestalt\tests\extensions\protectedmedia;

use PHPUnit\Framework\TestCase;
use ProtectedMedia\ScopeTool;
use ProtectedMedia\TokenService;
use gestalt\ContentReferenceRewriter;

require_once __DIR__ . '/../../../extensions/protected-media/lib/bootstrap.php';
require_once __DIR__ . '/../../../extensions/protected-media/lib/media-endpoint.php';
require_once __DIR__ . '/../../../extensions/protected-media/lib/scope-move.php';
require_once __DIR__ . '/../../../extensions/protected-media/lib/scope-tool.php';

/**
 * The protect/unprotect door (MEDIA-07), driven through the library.
 *
 * The uploads side is injected (a temp root — the mover uses plain file
 * ops, no constant pinning). The content side runs against the real
 * CONTENT_DIR with scratch fixtures (the domain save paths are constant-
 * pinned by design: Entry/Page/Revision resolve CONTENT_DIR themselves) —
 * the same shape MEDIA-06's File pins used, scoped to zz-* names and torn
 * down completely, revisions included.
 */
final class ScopeToolTest extends TestCase
{
    private const SCOPE = 'zz-scope';

    private string $uploads = '';

    private string $dir = '';

    private string $extDir = '';

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/pm-scope-' . bin2hex(random_bytes(6));
        $this->uploads = $this->dir . '/uploads';
        mkdir($this->uploads . '/' . self::SCOPE . '/sub', 0775, true);
        file_put_contents($this->uploads . '/' . self::SCOPE . '/cover.png', 'COVER-BYTES');
        file_put_contents($this->uploads . '/' . self::SCOPE . '/sub/page.bin', 'SUB-BYTES');

        $runtime = $this->dir . '/runtime';
        mkdir($runtime, 0775, true);
        $this->extDir = dirname(__DIR__, 3) . '/extensions/protected-media';

        TokenService::reset();
        TokenService::boot($this->extDir);
        TokenService::useRuntimeDirForTests($runtime);

        $this->seedContent();
    }

    protected function tearDown(): void
    {
        TokenService::useConfigForTests(null);
        TokenService::useRuntimeDirForTests(null);
        TokenService::reset();

        $this->rrmdir($this->dir);
        // Content scratch + its revision landings — scoped to zz-* names.
        foreach ([
            CONTENT_DIR . '/' . $this->contentDirName(),
            CONTENT_DIR . '/collections/' . $this->contentDirName(),
            CONTENT_DIR . '/pages/zz-legacy.md',
            CONTENT_REVISIONS_DIR . '/' . $this->contentDirName(),
            CONTENT_REVISIONS_DIR . '/pages/' . $this->contentDirName(),
        ] as $path) {
            if (is_dir($path)) {
                $this->rrmdir($path);
            } elseif (is_file($path)) {
                @unlink($path);
            }
        }
        @rmdir(CONTENT_DIR . '/pages');
    }

    private function contentDirName(): string
    {
        return 'zz-scope-test';
    }

    /**
     * The transport wires the seam the way the CLI commands do: the domain
     * implementation (the save paths) behind the extension's contract.
     *
     * @return array{0: callable(string): array<string, int>, 1: callable(string, string): array<string, mixed>}
     */
    private function seam(): array
    {
        $hits = static fn (string $needle): array => ContentReferenceRewriter::hits($needle);
        $rewriter = static fn (string $needle, string $replacement): array => ContentReferenceRewriter::rewrite($needle, $replacement);

        return [$hits, $rewriter];
    }

    private function protect(string $scope, bool $dryRun): array
    {
        [$hits, $rewriter] = $this->seam();

        return ScopeTool::protect($scope, $dryRun, $hits, $rewriter, $this->uploads);
    }

    private function unprotect(string $scope, bool $dryRun): array
    {
        [$hits, $rewriter] = $this->seam();

        return ScopeTool::unprotect($scope, $dryRun, $hits, $rewriter, $this->uploads);
    }

    private function seedContent(): void
    {
        $dir = CONTENT_DIR . '/' . $this->contentDirName();
        @mkdir($dir, 0775, true);
        file_put_contents($dir . '/index.md', "---\ntitle: Scope test\nimage: /uploads/" . self::SCOPE . "/cover.png\n---\nBody with ![cover](/uploads/" . self::SCOPE . "/cover.png) and a second mention.\n");

        $coll = CONTENT_DIR . '/collections/' . $this->contentDirName();
        @mkdir($coll, 0775, true);
        file_put_contents($coll . '/_config.yml', "name: Scope Test\nrevisions: true\nblueprint:\n  fields:\n    title:\n      type: text\n      label: Title\n");
        file_put_contents($coll . '/post.md', "---\ntitle: Launch\n---\nSee /uploads/" . self::SCOPE . "/cover.png\n");

        @mkdir(CONTENT_DIR . '/pages', 0775, true);
        file_put_contents(CONTENT_DIR . '/pages/zz-legacy.md', "---\ntitle: Legacy\n---\nOld ref /uploads/" . self::SCOPE . "/cover.png\n");
    }

    /**
     * @return void
     */
    private function rrmdir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $dir . '/' . $entry;
            is_dir($path) && !is_link($path) ? $this->rrmdir($path) : @unlink($path);
        }
        @rmdir($dir);
    }

    // ── the scope shape ──────────────────────────────────────────────────────

    public function testValidateScopeShapes(): void
    {
        foreach (['studio', 'clients/2026', 'protected-x', 'a_b'] as $scope) {
            $this->assertNull(ScopeTool::validateScope($scope), $scope . ' is a valid scope');
        }
        foreach (['', 'protected', 'protected/x', '../x', '/x', 'x/', 'a..b', 'a b'] as $scope) {
            $this->assertNotNull(ScopeTool::validateScope($scope), $scope . ' is refused');
        }
    }

    public function testScopeNotFoundIsRefused(): void
    {
        $report = $this->protect('zz-missing', false);
        $this->assertFalse($report['ok']);
        $this->assertStringContainsString('no files under', implode("\n", $report['lines']));
    }

    // ── the move (criterion 1 + 4) ───────────────────────────────────────────

    public function testProtectMovesFilesHashVerified(): void
    {
        $report = $this->protect(self::SCOPE, false);

        $this->assertTrue($report['ok'], implode("\n", $report['lines']));
        $this->assertSame(2, $report['moved']);
        $this->assertSame([], $report['failed']);
        $this->assertSame('COVER-BYTES', (string) file_get_contents($this->uploads . '/protected/' . self::SCOPE . '/cover.png'));
        $this->assertSame('SUB-BYTES', (string) file_get_contents($this->uploads . '/protected/' . self::SCOPE . '/sub/page.bin'));
        $this->assertFileDoesNotExist($this->uploads . '/' . self::SCOPE, 'the source scope is gone — no husk');
        $this->assertSame(2, $report['postcheck']['refused'], 'the postcheck refuses every moved file unsigned');
    }

    public function testSecondProtectIsANoOp(): void
    {
        $this->protect(self::SCOPE, false);
        $report = $this->protect(self::SCOPE, false);

        $this->assertTrue($report['ok']);
        $this->assertSame(0, $report['moved']);
        $this->assertStringContainsString('already protected', implode("\n", $report['lines']));
    }

    public function testPlantedFailureIsReportedByNameAndRestCompletes(): void
    {
        // Plant: the target of cover.png exists with DIFFERENT content — a
        // collision the mover must refuse by name, never overwrite.
        mkdir($this->uploads . '/protected/' . self::SCOPE, 0775, true);
        file_put_contents($this->uploads . '/protected/' . self::SCOPE . '/cover.png', 'SOMEONE-ELSES-BYTES');

        $report = $this->protect(self::SCOPE, false);

        $this->assertFalse($report['ok']);
        $this->assertSame(1, $report['moved'], 'the rest still moves');
        $this->assertCount(1, $report['failed']);
        $this->assertSame('cover.png', $report['failed'][0]['name']);
        $this->assertStringContainsString('different content', $report['failed'][0]['reason']);
        $this->assertStringContainsString('FAILED cover.png', implode("\n", $report['lines']));
        // Item-level containment: the reference rewrite did NOT run — a
        // reference to a file that never landed would be broken.
        $this->assertStringContainsString('NOT rewritten', implode("\n", $report['lines']));
        $this->assertStringContainsString('/uploads/' . self::SCOPE . '/cover.png', $this->pageRaw(), 'the page still carries its old reference');
    }

    private function pageRaw(): string
    {
        return (string) file_get_contents(CONTENT_DIR . '/' . $this->contentDirName() . '/index.md');
    }

    // ── dry-run (criterion 1) ────────────────────────────────────────────────

    public function testDryRunWritesNothing(): void
    {
        $report = $this->protect(self::SCOPE, true);

        $this->assertTrue($report['ok']);
        $this->assertFileExists($this->uploads . '/' . self::SCOPE . '/cover.png', 'the source is untouched');
        $this->assertFileDoesNotExist($this->uploads . '/protected/' . self::SCOPE, 'nothing landed');
        $out = implode("\n", $report['lines']);
        $this->assertStringContainsString('dry-run', $out);
        $this->assertStringContainsString('writes nothing', $out);
        $this->assertStringContainsString('cover.png', $out, 'the files to move are listed');
        $this->assertStringContainsString('media.php?f=' . self::SCOPE . '/', $out, 'the resulting request shape is reported');
        $this->assertStringContainsString('index.md', $out, 'the referencing documents are listed');
    }

    // ── the reference rewrite (criterion 1 + 2 + 3) ──────────────────────────

    public function testReferencesRewriteThroughTheSavePath(): void
    {
        $this->protect(self::SCOPE, false);

        $page = $this->pageRaw();
        $this->assertStringContainsString('/uploads/protected/' . self::SCOPE . '/cover.png', $page, 'the page field + body rewrote');
        $this->assertStringNotContainsString('/uploads/' . self::SCOPE . '/', $page);

        $entry = (string) file_get_contents(CONTENT_DIR . '/collections/' . $this->contentDirName() . '/post.md');
        $this->assertStringContainsString('/uploads/protected/' . self::SCOPE . '/cover.png', $entry, 'the entry body rewrote');

        $this->assertFileExists(CONTENT_REVISIONS_DIR . '/pages/' . $this->contentDirName() . '/v00001.json', 'the page save created a revision');
        $this->assertFileExists(CONTENT_REVISIONS_DIR . '/' . $this->contentDirName() . '/post/v00001.json', 'the entry save created a revision');
    }

    public function testSecondProtectRewritesNothing(): void
    {
        $this->protect(self::SCOPE, false);
        $report = $this->protect(self::SCOPE, false);

        $this->assertTrue($report['ok']);
        $this->assertSame(0, $report['rewritten'], 'no empty-revision churn on the second run');
        $versions = glob(CONTENT_REVISIONS_DIR . '/pages/' . $this->contentDirName() . '/v*.json') ?: [];
        $this->assertCount(1, $versions, 'the second run minted no revision — both save paths write one on EVERY save, so a no-op rewrite must not save');
    }

    public function testANearPrefixScopeIsNotRewritten(): void
    {
        // The needle carries the trailing slash: '/uploads/<scope>/'. A
        // DIFFERENT scope whose name merely starts with it ('zz-scopex')
        // is not touched — the FileUsage boundary lesson, carried to the
        // tool's reference shape.
        $dir = CONTENT_DIR . '/' . $this->contentDirName();
        file_put_contents($dir . '/index.md', "---\ntitle: Scope test\nother: /uploads/zz-scopex/cover.png\n---\nBody\n");

        $this->protect(self::SCOPE, false);

        $page = $this->pageRaw();
        $this->assertStringContainsString('/uploads/zz-scopex/cover.png', $page, 'the near-prefix scope is untouched');
    }

    public function testUnprotectRoundTripsEverything(): void
    {
        $this->protect(self::SCOPE, false);
        $report = $this->unprotect(self::SCOPE, false);

        $this->assertTrue($report['ok'], implode("\n", $report['lines']));
        $this->assertSame(2, $report['moved']);
        $this->assertSame('COVER-BYTES', (string) file_get_contents($this->uploads . '/' . self::SCOPE . '/cover.png'));
        $this->assertFileDoesNotExist($this->uploads . '/protected/' . self::SCOPE, 'the protected scope is gone');

        $page = $this->pageRaw();
        $this->assertStringContainsString('/uploads/' . self::SCOPE . '/cover.png', $page, 'the page reference rewrote back');
        $this->assertStringNotContainsString('/uploads/protected/' . self::SCOPE . '/', $page);
        $this->assertStringContainsString('publicly served again', implode("\n", $report['lines']), 'the report says so in plain words');

        $dirs = TokenService::config()['protected_dirs'] ?? [];
        $this->assertNotContains('protected/' . self::SCOPE, (array) $dirs, 'the scope left protected_dirs');
    }

    public function testLegacyDocsAreReportedNotRewritten(): void
    {
        // content/pages/*.md — no runtime loader reads it, no save path:
        // named in the report, never silently rewritten or skipped.
        $report = $this->protect(self::SCOPE, false);

        $this->assertContains('pages/zz-legacy.md', $report['legacy']);
        $this->assertStringContainsString('legacy document NOT rewritten', implode("\n", $report['lines']));
        $this->assertStringContainsString('/uploads/' . self::SCOPE . '/cover.png', (string) file_get_contents(CONTENT_DIR . '/pages/zz-legacy.md'), 'the legacy bytes are untouched');
    }

    // ── the registration (the scope joins protected_dirs) ────────────────────

    public function testRegistrationJoinsAndLeavesProtectedDirs(): void
    {
        $this->protect(self::SCOPE, false);
        $this->assertContains('protected/' . self::SCOPE, (array) TokenService::config()['protected_dirs']);

        $this->unprotect(self::SCOPE, false);
        $this->assertNotContains('protected/' . self::SCOPE, (array) TokenService::config()['protected_dirs']);
    }
}
