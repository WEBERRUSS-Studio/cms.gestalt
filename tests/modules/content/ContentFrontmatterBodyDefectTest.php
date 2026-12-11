<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use gestalt\Content;
use PHPUnit\Framework\TestCase;

/**
 * FORMAT-01 / Decision 0050 — the half-landed Content frontmatter path, pinned.
 *
 * Measured on main before this task (main @ 3022e00e): Content::parseContentFile()
 * tried frontmatter first, then re-scanned the body after the fence for `===`
 * sections — so a pure frontmatter+body file yielded a garbage field named after
 * the body's first line (`"---\ntitle: Hello\n---\n\nHello body.\n"` read as
 * `['title' => 'Hello', 'hello body.' => '']`), and a body starting with a
 * marker line yielded a field named after that line (`'not a field' => 'body
 * line'`). No writer produced either shape; the defect was latent. This file is
 * the pin (acceptance criterion 3): fence fields map to the field map, the body
 * maps to `content`, and no garbage survives the read.
 */
final class ContentFrontmatterBodyDefectTest extends TestCase
{
    private string $testDir;

    protected function setUp(): void
    {
        $this->testDir = sys_get_temp_dir() . '/gestalt-fm-defect-' . uniqid();
        mkdir($this->testDir, 0777, true);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->testDir . '/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->testDir);
    }

    private function write(string $raw): void
    {
        file_put_contents($this->testDir . '/index.md', $raw);
    }

    public function testFrontmatterPlusBodyYieldsNoGarbageField(): void
    {
        $this->write("---\ntitle: Hello\n---\n\nHello body.\n");

        $fields = (new Content($this->testDir))->toArray();

        $this->assertSame('Hello', $fields['title']);
        $this->assertSame('Hello body.', $fields['content'], 'the body is the content field');
        $this->assertArrayNotHasKey('hello body.', $fields, 'the body first line is not a field');
        $this->assertSame(
            ['title', 'content'],
            array_keys($fields),
            'measured before the fix: title + the garbage key "hello body."'
        );
    }

    public function testBodyStartingWithAMarkerIsContentNotAGrammar(): void
    {
        $this->write("---\ntitle: T\n---\n\n=== not a field\nbody line\n");

        $fields = (new Content($this->testDir))->toArray();

        $this->assertSame('T', $fields['title']);
        $this->assertSame("=== not a field\nbody line", $fields['content']);
        $this->assertArrayNotHasKey('not a field', $fields, 'a marker line in the body is not re-scanned');
    }

    public function testFenceContentKeyWinsAndTheBodyIsDropped(): void
    {
        $this->write("---\ntitle: T\ncontent: fenced\n---\n\nBody text.\n");

        $fields = (new Content($this->testDir))->toArray();

        $this->assertSame('fenced', $fields['content'], 'acceptance criterion 1: the fence carries content, the body does not override it');
    }

    public function testInternalFieldsSurviveTheRead(): void
    {
        $this->write("---\ntitle: T\n___id: 1196407ada\n___i18n_hashes: '{\"en\":\"abc\"}'\n---\n\nBody.\n");

        $fields = (new Content($this->testDir))->toArray();

        $this->assertSame('1196407ada', $fields['___id'], 'acceptance criterion 6');
        $this->assertSame('{"en":"abc"}', $fields['___i18n_hashes'], 'the JSON wire shape reads back as the string it was written as');
    }
}
