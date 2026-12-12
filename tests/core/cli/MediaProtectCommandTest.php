<?php

declare(strict_types=1);

namespace gestalt\tests\core\cli;

use gestalt\CLI\Commands;
use gestalt\CLI\Console;
use PHPUnit\Framework\TestCase;

/**
 * The media:protect / media:unprotect doors (MEDIA-07) through the Console.
 *
 * The doors assemble; the tool works. The uploads side runs against the
 * real UPLOADS_DIR with a zz-* scratch scope (uploads/ is gitignored — the
 * scratch is invisible to git and torn down completely, including the
 * protected root when this test created it). The content side uses zz-*
 * scratch fixtures under the real CONTENT_DIR, the same shape the library
 * battery uses.
 */
final class MediaProtectCommandTest extends TestCase
{
    private const SCOPE = 'zz-cmd';

    /** @var resource */
    private $out;

    /** @var resource */
    private $err;

    private string $contentDirName = 'zz-cmd-test';

    private string $runtimeDir = '';

    private bool $protectedExisted = false;

    protected function setUp(): void
    {
        require_once BASE_PATH . '/cli/bootstrap.php';
        require_once BASE_PATH . '/extensions/protected-media/lib/bootstrap.php';
        $this->out = fopen('php://memory', 'r+');
        $this->err = fopen('php://memory', 'r+');

        @mkdir(UPLOADS_DIR . '/' . self::SCOPE, 0775, true);
        file_put_contents(UPLOADS_DIR . '/' . self::SCOPE . '/cover.png', 'CMD-COVER-BYTES');

        $this->protectedExisted = is_dir(UPLOADS_DIR . '/protected');

        \ProtectedMedia\TokenService::reset();
        \ProtectedMedia\TokenService::boot(BASE_PATH . '/extensions/protected-media');
        $this->runtimeDir = sys_get_temp_dir() . '/pm-cmd-runtime-' . bin2hex(random_bytes(6));
        mkdir($this->runtimeDir, 0775, true);
        \ProtectedMedia\TokenService::useRuntimeDirForTests($this->runtimeDir);

        $dir = CONTENT_DIR . '/' . $this->contentDirName;
        @mkdir($dir, 0775, true);
        file_put_contents($dir . '/index.md', "---\ntitle: Cmd test\nimage: /uploads/" . self::SCOPE . "/cover.png\n---\nBody /uploads/" . self::SCOPE . "/cover.png\n");
        $coll = CONTENT_DIR . '/collections/' . $this->contentDirName;
        @mkdir($coll, 0775, true);
        file_put_contents($coll . '/_config.yml', "name: Cmd Test\nrevisions: true\n");
        file_put_contents($coll . '/post.md', "---\ntitle: Launch\n---\nSee /uploads/" . self::SCOPE . "/cover.png\n");
    }

    protected function tearDown(): void
    {
        fclose($this->out);
        fclose($this->err);
        \ProtectedMedia\TokenService::useConfigForTests(null);
        \ProtectedMedia\TokenService::useRuntimeDirForTests(null);
        \ProtectedMedia\TokenService::reset();

        $this->rrmdir(UPLOADS_DIR . '/' . self::SCOPE);
        $this->rrmdir(UPLOADS_DIR . '/protected/' . self::SCOPE);
        if (!$this->protectedExisted) {
            $this->rrmdir(UPLOADS_DIR . '/protected');
        }
        foreach ([
            CONTENT_DIR . '/' . $this->contentDirName,
            CONTENT_DIR . '/collections/' . $this->contentDirName,
            CONTENT_REVISIONS_DIR . '/' . $this->contentDirName,
            CONTENT_REVISIONS_DIR . '/pages/' . $this->contentDirName,
        ] as $path) {
            is_dir($path) ? $this->rrmdir($path) : (@is_file($path) && @unlink($path));
        }
        $this->rrmdir($this->runtimeDir);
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

    /**
     * @return array{0: int, 1: string, 2: string}
     */
    private function runCli(string ...$args): array
    {
        $commands = new Commands();
        $commands->register(new \gestalt\CLI\MediaProtectCommand());
        $commands->register(new \gestalt\CLI\MediaUnprotectCommand());
        $exit = (new Console($commands, $this->out, $this->err))
            ->run(array_merge(['gestalt'], $args));
        rewind($this->out);
        rewind($this->err);

        return [$exit, (string) stream_get_contents($this->out), (string) stream_get_contents($this->err)];
    }

    public function testMissingScopeRefuses(): void
    {
        [$exit, $out, $err] = $this->runCli('media:protect');
        $this->assertSame(1, $exit);
        $this->assertStringContainsString('scope is required', $out . $err);
    }

    public function testInvalidScopeRefuses(): void
    {
        [$exit, $out] = $this->runCli('media:protect', '--scope=../x');
        $this->assertSame(1, $exit);
        $this->assertStringContainsString('scope', $out);
        $this->assertFileExists(UPLOADS_DIR . '/' . self::SCOPE . '/cover.png', 'a refused scope moves nothing');
    }

    public function testDryRunWritesNothing(): void
    {
        [$exit, $out] = $this->runCli('media:protect', '--scope=' . self::SCOPE, '--dry-run');

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('dry-run', $out);
        $this->assertStringContainsString('writes nothing', $out);
        $this->assertFileExists(UPLOADS_DIR . '/' . self::SCOPE . '/cover.png');
        $this->assertFileDoesNotExist(UPLOADS_DIR . '/protected/' . self::SCOPE);
    }

    public function testProtectMovesRewritesAndUnprotectRestores(): void
    {
        [$exit, $out] = $this->runCli('media:protect', '--scope=' . self::SCOPE);
        $this->assertSame(0, $exit, $out);
        $this->assertFileExists(UPLOADS_DIR . '/protected/' . self::SCOPE . '/cover.png');
        $this->assertSame('CMD-COVER-BYTES', (string) file_get_contents(UPLOADS_DIR . '/protected/' . self::SCOPE . '/cover.png'));
        $this->assertStringContainsString('/uploads/protected/' . self::SCOPE . '/cover.png', $this->pageRaw());
        $this->assertStringContainsString('postcheck', $out);

        [$exit, $out] = $this->runCli('media:protect', '--scope=' . self::SCOPE);
        $this->assertSame(0, $exit, $out);
        $this->assertStringContainsString('already protected', $out);

        [$exit, $out] = $this->runCli('media:unprotect', '--scope=' . self::SCOPE);
        $this->assertSame(0, $exit, $out);
        $this->assertFileExists(UPLOADS_DIR . '/' . self::SCOPE . '/cover.png', 'the files are back');
        $this->assertFileDoesNotExist(UPLOADS_DIR . '/protected/' . self::SCOPE);
        $this->assertStringContainsString('/uploads/' . self::SCOPE . '/cover.png', $this->pageRaw(), 'the reference rewrote back');
        $this->assertStringContainsString('publicly served again', $out);
    }

    public function testUnprotectRefusesAMissingScope(): void
    {
        [$exit, $out] = $this->runCli('media:unprotect', '--scope=zz-never-here');
        $this->assertSame(1, $exit);
        $this->assertStringContainsString('no files under', $out);
    }

    private function pageRaw(): string
    {
        return (string) file_get_contents(CONTENT_DIR . '/' . $this->contentDirName . '/index.md');
    }
}
