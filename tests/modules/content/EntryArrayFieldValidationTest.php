<?php

declare(strict_types=1);

namespace gestalt\tests\modules\content;

use gestalt\Entry;
use gestalt\EntryValidation;
use PHPUnit\Framework\TestCase;

/**
 * Array-valued fields on the save and read paths (the array-to-string cast).
 *
 * A tags field arrives as an array from the panel and over the API, and YAML
 * frontmatter carries a list natively (Decision 0050: the content format is
 * YAML frontmatter — `tags:` followed by list items is the format's own
 * syntax). Both paths cast the field with (string) unguarded:
 * entry-validation.php:69 (`strlen((string)$value)` in the 255-char check)
 * and entry.php:401 (`trim((string)$tags)` in tags()). The cast emits an
 * "Array to string conversion" warning on every such save, and the length
 * check measures the literal "Array" instead of the data — noise on the
 * error log, a check that silently never fires for array shapes.
 *
 * This is the first test to drive EntryValidation at all: no existing file
 * touched fields(), validateFields() or tags() — which is how the cast went
 * unnoticed.
 */
final class EntryArrayFieldValidationTest extends TestCase
{
    private string $testDir;

    protected function setUp(): void
    {
        $this->testDir = sys_get_temp_dir() . '/gestalt-entry-array-test-' . uniqid();
        mkdir($this->testDir, 0777, true);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->testDir . '/*') ?: []);
        @rmdir($this->testDir);
        if (function_exists('cache')) {
            cache()->flush();
        }
    }

    /**
     * @return array<int,string> the warnings raised while running $fn
     */
    private function captureWarnings(callable $fn): array
    {
        $warnings = [];
        set_error_handler(static function (int $errno, string $message) use (&$warnings): bool {
            if ($errno === E_WARNING) {
                $warnings[] = $message;
            }
            return true;
        });
        try {
            $fn();
        } finally {
            restore_error_handler();
        }
        return $warnings;
    }

    // ── write path: the standalone-mode 255-char check ──────────────────

    public function testArrayTagsOnTheSavePathEmitNoConversionWarning(): void
    {
        $result = null;
        $warnings = $this->captureWarnings(static function () use (&$result): void {
            $result = EntryValidation::fields(null, [
                'title' => 'A fine title',
                'slug'  => 'fine-title',
                'tags'  => ['red-first', 'array-cast', 'panel-sends-arrays'],
            ]);
        });

        $this->assertSame([], $warnings, 'array-valued tags must not raise an array-to-string conversion warning');
        $this->assertTrue($result['valid'], 'array tags are valid standalone data, not an error');
    }

    public function testArrayTagsBeyondTheLimitDoNotCountAsTheWordArray(): void
    {
        // strlen((string)$value) measured the literal "Array" (5 bytes) for a
        // 1 MB array — the cap checked a constant. The fixed rule counts the
        // joined payload, so a genuinely oversized tag list is still refused.
        $huge = array_fill(0, 200, str_repeat('t', 40)); // 8 000+ bytes of tags

        $result = null;
        $warnings = $this->captureWarnings(static function () use (&$result, $huge): void {
            $result = EntryValidation::fields(null, [
                'title' => 'Huge tags',
                'slug'  => 'huge-tags',
                'tags'  => $huge,
            ]);
        });

        $this->assertSame([], $warnings, 'no conversion warning on the oversized path either');
        $this->assertFalse($result['valid'], 'a tags payload past 255 chars must still be refused');
        $this->assertArrayHasKey('tags', $result['errors']);
    }

    public function testEmptyArrayTagsIsValidAndQuiet(): void
    {
        $result = null;
        $warnings = $this->captureWarnings(static function () use (&$result): void {
            $result = EntryValidation::fields(null, [
                'title' => 'No tags at all',
                'slug'  => 'no-tags-at-all',
                'tags'  => [],
            ]);
        });

        $this->assertSame([], $warnings);
        $this->assertTrue($result['valid']);
    }

    // ── read path: tags() over a YAML list in frontmatter ───────────────

    public function testTagsReadFromYamlListFrontmatterAreQuietAndIntact(): void
    {
        file_put_contents(
            $this->testDir . '/2024-06-15.array-tags.md',
            "---\ntitle: Array Tags\ntags:\n  - alpha\n  - beta\n---\nBody."
        );

        $tags = null;
        $warnings = $this->captureWarnings(function () use (&$tags): void {
            $entry = new Entry($this->testDir, '2024-06-15.array-tags.md');
            $tags = $entry->tags();
        });

        $this->assertSame([], $warnings, 'tags() must read a YAML list without an array-to-string cast');
        $this->assertSame(['alpha', 'beta'], $tags);
    }
}
