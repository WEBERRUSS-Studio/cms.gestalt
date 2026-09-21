<?php

declare(strict_types=1);

use gestalt\FileUsage;

/**
 * Unit tests for FileUsage — the pure scan core.
 */
class FileUsageTest extends PHPUnit\Framework\TestCase
{
    public function testScanFindsImageFieldReference(): void
    {
        $docs = [
            'collections/news/2026-09-20.a.md' => "---\ntitle: A\nimage: hero.jpg\n---\nBody",
        ];
        $usage = FileUsage::scan($docs, ['hero.jpg', 'unused.png']);

        $this->assertCount(1, $usage['hero.jpg']);
        $this->assertSame('collections/news/2026-09-20.a.md', $usage['hero.jpg'][0]['path']);
        $this->assertSame('A', $usage['hero.jpg'][0]['title']);
        $this->assertSame([], $usage['unused.png']);
    }

    public function testScanFindsMarkdownAndBlocksReferences(): void
    {
        $docs = [
            'pages/01.home/page.md' => "Hello ![cover](uploads/pic.jpg)",
            'collections/cases/x.md' => "---\ntitle: X\nblocks: '[{\"type\":\"image\",\"src\":\"pic.jpg\"}]'\n---\n",
        ];
        $usage = FileUsage::scan($docs, ['pic.jpg']);

        $this->assertCount(2, $usage['pic.jpg']);
    }

    public function testScanCountsEachDocumentOnce(): void
    {
        $docs = ['p.md' => "a pic.jpg b pic.jpg c pic.jpg"];
        $usage = FileUsage::scan($docs, ['pic.jpg']);

        $this->assertCount(1, $usage['pic.jpg']);
    }

    public function testTitleOfReadsGestaltBlockStyleTitle(): void
    {
        $body = "=== ___id\n1196407ada\n\n=== title\nDas ist ein Test\n\n=== date\n2026-09-20\n";
        $this->assertSame('Das ist ein Test', FileUsage::titleOf($body));
    }

    public function testTitleOfReadsFrontmatterTitle(): void
    {
        $body = "---\nstatut: draft\ntitle: \"Hallo Welt\"\n---\nText";
        $this->assertSame('Hallo Welt', FileUsage::titleOf($body));
    }

    public function testTitleOfFallsBackToEmptyWithoutFrontmatter(): void
    {
        $this->assertSame('', FileUsage::titleOf("no frontmatter here"));
    }

    public function testTitleOfIgnoresTitleInBody(): void
    {
        $body = "---\nstatut: draft\n---\ntitle: not really mine\n";
        $this->assertSame('', FileUsage::titleOf($body));
    }

    public function testScanSkipsNonMatchingSubstringsOfLongerNames(): void
    {
        // "pic.jpg" must not match merely because "pic.jpgw" exists — matching
        // is per-basename and each name is looked up on its own.
        $docs = ['p.md' => "uses pic.jpgw only"];
        $usage = FileUsage::scan($docs, ['pic.jpg']);

        $this->assertSame([], $usage['pic.jpg']);
    }
}
