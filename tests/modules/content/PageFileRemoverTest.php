<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use gestalt\Page;
use PHPUnit\Framework\TestCase;

/**
 * Characterization of the page deletion mechanics (GODFILE-03 — the net
 * first). What Page::delete() does today, measured through the public
 * surface: the pre-delete backup revision under the revisions store, the
 * child recursion, the recursive directory removal and the success answer.
 * Green before AND after the move — Page::delete() stays the entry point.
 */
class PageFileRemoverTest extends TestCase
{
    private ?string $tempBase = null;
    private string $slug = '';

    protected function setUp(): void
    {
        parent::setUp();
        if (function_exists('cache')) {
            cache()->flush();
        }
        $this->tempBase = sys_get_temp_dir() . '/gestalt-page-remover-' . uniqid();
        $this->slug = 'q52char-del-' . uniqid();
        mkdir($this->tempBase . '/00.parent', 0777, true);
        mkdir($this->tempBase . '/01.probe/02.child', 0777, true);
        mkdir($this->tempBase . '/01.probe/assets', 0777, true);
        file_put_contents($this->tempBase . '/01.probe/index.md', "---\ntitle: Probe\n---\nBody.");
        file_put_contents($this->tempBase . '/01.probe/02.child/index.md', "---\ntitle: Child\n---\nBody.");
        file_put_contents($this->tempBase . '/01.probe/assets/diagram.svg', '<svg/>');
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->tempBase);
        $this->removeDirectory(CONTENT_REVISIONS_DIR . '/pages/' . $this->slug);
        if (function_exists('cache')) {
            cache()->flush();
        }
        parent::tearDown();
    }

    public function testDeleteRemovesTheTreeAndWritesTheBackupRevision(): void
    {
        $page = new Page($this->tempBase . '/01.probe', $this->slug);

        $this->assertTrue($page->delete());

        // The whole directory tree is gone — children and the plain
        // subdirectory included (the recursion answers, then the removal).
        $this->assertDirectoryDoesNotExist($this->tempBase . '/01.probe');

        // The pre-delete backup holds the captured state, under the
        // revisions store's pages/<slug>/ layout.
        $backupDir = CONTENT_REVISIONS_DIR . '/pages/' . $this->slug;
        $this->assertDirectoryExists($backupDir);
        $files = glob($backupDir . '/pre-delete-*.json');
        $this->assertNotEmpty($files, 'the pre-delete backup revision was not written');
        $state = json_decode((string) file_get_contents($files[0]), true);
        $this->assertSame('Probe', $state['title']);
    }

    public function testDeleteOfAMissingDirectoryAnswersTrue(): void
    {
        $page = new Page($this->tempBase . '/09.gone', $this->slug . '-gone');

        // Nothing on disk to remove: the is_dir guard answers true — the
        // deletion is idempotent by contract.
        $this->assertTrue($page->delete());
    }

    private function removeDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (array_diff(scandir($dir), ['.', '..']) as $entry) {
            $path = $dir . '/' . $entry;
            is_dir($path) ? $this->removeDirectory($path) : unlink($path);
        }
        rmdir($dir);
    }
}
