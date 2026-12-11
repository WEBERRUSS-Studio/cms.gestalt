<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use gestalt\utils\ContentReader;
use PHPUnit\Framework\TestCase;

/**
 * FORMAT-05 — the docs describe the format that ships.
 *
 * The content format is YAML frontmatter (Decision 0050, FORMAT-01..04):
 * fields in a `---` fence at byte 0, the Markdown body after it. The README's
 * content example is the one place a newcomer copies from, and the house
 * doc-pin pattern (ExtensionTrustStatementTest, PhpFloorTest) says a statement
 * that must stay true gets a test — so the example's bytes go through the real
 * parser, not a reader's eyeball. Corrupting the example reddens this file.
 *
 * The second test is the tripwire AC 5: no current-product doc presents the
 * `===` block format as the format. The marker shape is scanned at line start
 * — the only shape the old grammar ever presented in a file — so the inline
 * historical mentions (the README's migration parenthetical, the developer
 * guide's migration window) stay legal: history may be named, the present may
 * not be restated.
 */
final class ContentFormatDocsTest extends TestCase
{
    private const ROOT = __DIR__ . '/../..';

    /**
     * Current-product docs: what a newcomer reads to learn the format. The
     * migration records (plan, decision, task board) and the changelog name
     * the old format as history by design and are not scanned.
     */
    private const PRODUCT_DOCS = [
        'README.md',
        'AGENTS.md',
        'project.md',
        'CONTRIBUTING.md',
        'SECURITY.md',
        'docs/README.md',
        'docs/developer-guide.md',
        'docs/user-guide.md',
        'docs/designer-guide.md',
        '.agents/rules/content-and-i18n.md',
    ];

    public function testTheReadmeContentExampleIsParsableFrontmatter(): void
    {
        $readme = (string) file_get_contents(self::ROOT . '/README.md');

        // The example in § Content structure: the first ```markdown fence.
        $this->assertMatchesRegularExpression(
            '/## Content structure.*?```markdown\r?\n(.*?)```/s',
            $readme,
            'README § Content structure must carry a markdown example'
        );
        preg_match('/## Content structure.*?```markdown\r?\n(.*?)```/s', $readme, $m);
        $example = $m[1];

        $fields = ContentReader::read($example);

        $this->assertSame('My First Post', $fields['title'] ?? null, 'the example must parse to its fields');
        $this->assertSame('published', $fields['status'] ?? null);
        $this->assertStringContainsString(
            'This content is written in **Markdown**.',
            (string) ($fields['content'] ?? ''),
            'the body after the fence is the content field'
        );
    }

    public function testNoProductDocPresentsTheBlockFormatAsTheFormat(): void
    {
        $violations = [];

        foreach (self::PRODUCT_DOCS as $doc) {
            $lines = file(self::ROOT . '/' . $doc, FILE_IGNORE_NEW_LINES) ?: [];
            foreach ($lines as $i => $line) {
                if (preg_match('/^===\s+\w/', $line)) {
                    $violations[] = $doc . ':' . ($i + 1) . ' — ' . trim($line);
                }
            }
        }

        $this->assertSame(
            [],
            $violations,
            "the `===` block format is history, not the product — these lines present it as the format"
        );
    }
}
