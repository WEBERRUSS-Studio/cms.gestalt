<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use PHPUnit\Framework\TestCase;

/**
 * E19 tripwire — the "parts" vocabulary is closed (Decision 0003):
 * no snippet calls anywhere in code + tests, no site/snippets/ directory,
 * and the parts API exists with its admin gate. This test keeps the hard
 * rename from drifting back into an alias.
 */
final class PartVocabularyTest extends TestCase
{
    public function testNoSnippetCallsAnywhere(): void
    {
        $root = dirname(__DIR__, 2);
        $hits = [];
        $this->scanForSnippet($root, $hits);

        $this->assertSame([], $hits, 'snippet calls must be gone: ' . implode(', ', $hits));
    }

    public function testNoSnippetsDirectory(): void
    {
        $root = dirname(__DIR__, 2);
        $this->assertDirectoryDoesNotExist($root . '/site/snippets');
    }

    public function testPartsApiExistsWithAdminGate(): void
    {
        $root = dirname(__DIR__, 2);
        $file = $root . '/api/parts/index.php';

        $this->assertFileExists($file);
        $source = (string) file_get_contents($file);
        $this->assertMatchesRegularExpression(
            '/Auth::requirePermission\(\s*[\'"]admin[\'"]\s*\)/',
            $source,
            'parts API must be admin-only'
        );
    }

    /**
     * @param list<string> $hits
     */
    private function scanForSnippet(string $dir, array &$hits): void
    {
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            if (!$file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }
            $path = $file->getPathname();
            if (str_contains($path, '/vendor/')) {
                continue;
            }
            $content = (string) file_get_contents($path);
            // Strict scan: zero occurrences of the old call, in code, tests
            // and strings alike (acceptance: 0 in the repo).
            if (preg_match('/\bsnippet\s*\(/', $content)) {
                $hits[] = str_replace($dir . '/', '', $path);
            }
        }
    }
}
