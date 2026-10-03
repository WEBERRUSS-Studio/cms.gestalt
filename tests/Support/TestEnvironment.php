<?php

declare(strict_types=1);

namespace gestalt\tests\Support;

/**
 * Verwaltet temporäre Test-Umgebungen für Flat-File-Operationen.
 */
class TestEnvironment
{
    private string $baseDir;
    private bool $active = false;

    public function setUp(): void
    {
        $this->baseDir = sys_get_temp_dir() . '/gestalt-test-' . uniqid();
        $this->createContentDir();
        $this->active = true;
    }

    public function tearDown(): void
    {
        if ($this->active) {
            $this->removeDir($this->baseDir);
            $this->active = false;
        }
    }

    public function createContentDir(): string
    {
        $contentDir = $this->baseDir . '/content';
        $collectionsDir = $contentDir . '/collections';
        $pagesDir = $contentDir . '/pages';
        $trashDir = $contentDir . '/trash';
        $revisionsDir = $contentDir . '/revisions';

        foreach ([$contentDir, $collectionsDir, $pagesDir, $trashDir, $revisionsDir] as $dir) {
            mkdir($dir, 0755, true);
        }

        return $contentDir;
    }

    public function getBaseDir(): string
    {
        return $this->baseDir;
    }

    private function removeDir(string $dir): void
    {
        // is_dir() follows symlinks: a link to a directory would be walked into
        // and then rmdir'ed, which fails ("Not a directory"). Links are removed
        // as links.
        if (is_link($dir)) {
            unlink($dir);
            return;
        }
        if (!is_dir($dir)) return;
        $files = array_diff(scandir($dir), ['.', '..']);
        foreach ($files as $file) {
            $path = $dir . DIRECTORY_SEPARATOR . $file;
            if (is_link($path)) {
                unlink($path);
                continue;
            }
            is_dir($path) ? $this->removeDir($path) : unlink($path);
        }
        rmdir($dir);
    }
}
