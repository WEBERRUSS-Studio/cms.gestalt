<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use PHPUnit\Framework\TestCase;

/**
 * Tripwire — the "components" vocabulary is closed (the
 * vocabulary decision, third revision): no snippet calls, no legacy part-helper calls, no
 * site/snippets/ or site/parts/ directories anywhere in code + tests,
 * and the components
 * API exists with its admin gate. This test keeps the hard renames from
 * drifting back into an alias.
 */
final class ComponentVocabularyTest extends TestCase
{
    public function testNoSnippetCallsAnywhere(): void
    {
        $root = dirname(__DIR__, 2);
        $hits = [];
        $this->scanForCalls($root, '/\bsnippet\s*\(/', $hits);

        $this->assertSame([], $hits, 'snippet calls must be gone: ' . implode(', ', $hits));
    }

    public function testNoPartCallsAnywhere(): void
    {
        $root = dirname(__DIR__, 2);
        $hits = [];
        $this->scanForCalls($root, '/\bpart\s*\(/', $hits);

        $this->assertSame([], $hits, 'part calls must be gone: ' . implode(', ', $hits));
    }

    public function testNoLegacyDirectories(): void
    {
        $root = dirname(__DIR__, 2);
        $this->assertDirectoryDoesNotExist($root . '/site/snippets');
        $this->assertDirectoryDoesNotExist($root . '/site/parts');
        $this->assertDirectoryExists($root . '/site/components');
    }

    public function testComponentsApiExistsWithAdminGate(): void
    {
        $root = dirname(__DIR__, 2);
        $file = $root . '/api/components/index.php';

        $this->assertFileExists($file);
        $source = (string) file_get_contents($file);
        $this->assertMatchesRegularExpression(
            '/Auth::requirePermission\(\s*[\'"]admin[\'"]\s*\)/',
            $source,
            'components API must be admin-only'
        );
    }

    /**
     * @param list<string> $hits
     */
    private function scanForCalls(string $dir, string $pattern, array &$hits): void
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
            if (preg_match($pattern, $content)) {
                $hits[] = str_replace($dir . '/', '', $path);
            }
        }
    }
}
