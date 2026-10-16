<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use gestalt\Sanitizer;
use gestalt\Str;
use PHPUnit\Framework\TestCase;

/**
 * Sanitizer-Tests.
 *
 * Testet XSS-Schutz, SVG-Sanitization und Markdown-Sicherheit.
 */
class SanitizerTest extends TestCase
{
    // ========================
    // Test: Sanitizer::html()
    // ========================

    public function testHtmlEscapesSpecialChars(): void
    {
        $result = Sanitizer::html('<script>alert("XSS")</script>');
        // script tags should be completely removed
        $this->assertStringNotContainsString('<script>', $result);
        $this->assertStringNotContainsString('alert', $result);
    }

    public function testHtmlPreservesAllowedTags(): void
    {
        $result = Sanitizer::html('<strong>bold</strong> <em>italic</em>');
        $this->assertStringContainsString('<strong>bold</strong>', $result);
        $this->assertStringContainsString('<em>italic</em>', $result);
    }

    public function testHtmlEscapesEventHandlers(): void
    {
        $result = Sanitizer::html('<img src="x" onerror="alert(1)">');
        // onerror should be stripped (not in allowed attributes)
        $this->assertStringNotContainsString('onerror', $result);
        $this->assertStringNotContainsString('alert', $result);
    }

    // ========================
    // Test: Sanitizer::sanitizeSvg()
    // ========================

    public function testSanitizeSvgRemovesScriptTags(): void
    {
        $svg = '<svg><script>alert("XSS")</script></svg>';
        $result = Sanitizer::sanitizeSvg($svg);
        $this->assertStringNotContainsString('<script>', $result);
    }

    public function testSanitizeSvgRemovesEventHandlers(): void
    {
        $svg = '<svg onload="alert(1)"><circle cx="50" cy="50" r="40"/></svg>';
        $result = Sanitizer::sanitizeSvg($svg);
        $this->assertStringNotContainsString('onload', $result);
    }

    public function testSanitizeSvgPreservesAllowedTags(): void
    {
        $svg = '<svg><circle cx="50" cy="50" r="40"/><path d="M10 10"/></svg>';
        $result = Sanitizer::sanitizeSvg($svg);
        $this->assertStringContainsString('<circle', $result);
        $this->assertStringContainsString('<path', $result);
    }

    public function testSanitizeSvgRemovesJavaScriptUrls(): void
    {
        $svg = '<svg><a href="javascript:alert(1)">click</a></svg>';
        $result = Sanitizer::sanitizeSvg($svg);
        $this->assertStringNotContainsString('javascript:', $result);
    }

    public function testSanitizeSvgHandlesEmptyInput(): void
    {
        $result = Sanitizer::sanitizeSvg('');
        // Empty input returns null (not a valid SVG)
        $this->assertNull($result);
    }

    public function testSanitizeSvgHandlesMalformedSvg(): void
    {
        $result = Sanitizer::sanitizeSvg('not a svg');
        // Malformed SVG returns null
        $this->assertNull($result);
    }

    // ========================
    // Test: Str::markdown() XSS protection
    // ========================

    public function testMarkdownEscapesXssInLinks(): void
    {
        $result = Str::markdown('[click](javascript:alert(1))');
        $this->assertStringNotContainsString('javascript:', $result);
        $this->assertStringContainsString('click', $result);
    }

    public function testMarkdownEscapesXssInImages(): void
    {
        $result = Str::markdown('![alt](javascript:alert(1))');
        $this->assertStringNotContainsString('javascript:', $result);
        $this->assertStringContainsString('alt', $result);
    }

    // C16: raw HTML in base text must be escaped (stored XSS)

    public function testMarkdownEscapesRawHtmlInParagraph(): void
    {
        $result = Str::markdown('<script>alert(1)</script>');
        $this->assertStringNotContainsString('<script>', $result);
        $this->assertStringContainsString('&lt;script&gt;', $result);
    }

    public function testMarkdownEscapesRawHtmlInHeading(): void
    {
        $result = Str::markdown('# <img src=x onerror=alert(1)>');
        $this->assertStringNotContainsString('<img src=x', $result);
        $this->assertStringContainsString('<h1>', $result);
    }

    public function testMarkdownEscapesRawHtmlInListItems(): void
    {
        $result = Str::markdown('- <svg/onload=alert(1)>');
        $this->assertStringNotContainsString('<svg', $result);
        $this->assertStringContainsString('&lt;svg', $result);
    }

    public function testMarkdownEscapesAngleBracketsInPlainText(): void
    {
        $result = Str::markdown('a < b and c > d');
        $this->assertStringContainsString('a &lt; b and c &gt; d', $result);
    }

    public function testMarkdownEscapesHtmlInBoldAndItalic(): void
    {
        $result = Str::markdown('**<script>alert(1)</script>** and *<b>x</b>*');
        $this->assertStringNotContainsString('<script>', $result);
        $this->assertStringContainsString('<strong>&lt;script&gt;alert(1)&lt;/script&gt;</strong>', $result);
        $this->assertStringContainsString('<em>&lt;b&gt;x&lt;/b&gt;</em>', $result);
    }

    public function testMarkdownLinkKeepsQueryParamsWithoutDoubleEscaping(): void
    {
        $result = Str::markdown('[Link](https://example.com/?a=1&b=2)');
        $this->assertStringContainsString('href="https://example.com/?a=1&amp;b=2"', $result);
        $this->assertStringNotContainsString('&amp;amp;', $result);
    }

    public function testMarkdownBlocksControlCharBypassInLinkScheme(): void
    {
        // C16: WHATWG URL parsers delete ASCII tab/newline before parsing, so
        // "jav\tascript:x" must be treated as "javascript:x". (A newline inside
        // the URL is already neutralized structurally: the line-based renderer
        // splits it into two inert lines. The tab is the live vector and the
        // one the scheme check has to catch.)
        $result = Str::markdown("[x](jav\tascript:x)");
        $this->assertStringNotContainsString('javascript:x', $result);
        $this->assertStringNotContainsString('href=', $result);
    }

    public function testMarkdownBlocksEntityEncodedLinkScheme(): void
    {
        // C16: the up-front escape re-encodes the author's & so the browser's
        // single decode leaves the inert literal "&#106;avascript:x" (no valid
        // scheme), never a live "javascript:" URL.
        $result = Str::markdown('[x](&#106;avascript:x)');
        $this->assertStringNotContainsString('javascript:x', $result);
        $this->assertStringContainsString('href="&amp;#106;avascript:x"', $result);
    }

    public function testMarkdownPreservesHeadings(): void
    {
        $result = Str::markdown('# Heading 1');
        $this->assertStringContainsString('<h1>Heading 1</h1>', $result);
    }

    public function testMarkdownPreservesLists(): void
    {
        $result = Str::markdown("- item 1\n- item 2");
        $this->assertStringContainsString('<li>', $result);
    }

    public function testMarkdownPreservesLinks(): void
    {
        $result = Str::markdown('[Click](https://example.com)');
        $this->assertStringContainsString('<a href="https://example.com">', $result);
        $this->assertStringContainsString('Click</a>', $result);
    }

    public function testMarkdownPreservesImages(): void
    {
        $result = Str::markdown('![Alt text](image.png)');
        $this->assertStringContainsString('<img src="image.png"', $result);
        $this->assertStringContainsString('alt="Alt text"', $result);
    }

    public function testMarkdownPreservesCodeBlocks(): void
    {
        $result = Str::markdown('`code`');
        $this->assertStringContainsString('<code>', $result);
    }

    public function testMarkdownHandlesEmptyInput(): void
    {
        $result = Str::markdown('');
        $this->assertEquals('', $result);
    }

    public function testMarkdownPreservesBold(): void
    {
        $result = Str::markdown('**bold text**');
        $this->assertStringContainsString('<strong>bold text</strong>', $result);
    }

    public function testMarkdownPreservesItalic(): void
    {
        $result = Str::markdown('*italic text*');
        $this->assertStringContainsString('<em>italic text</em>', $result);
    }

    public function testMarkdownPreservesInlineCode(): void
    {
        $result = Str::markdown('`code`');
        $this->assertStringContainsString('<code>', $result);
    }

    public function testMarkdownCodeEscapesHtml(): void
    {
        $result = Str::markdown('`<script>`');
        $this->assertStringContainsString('&lt;script&gt;', $result);
    }

    public function testMarkdownLinkEscapesHtml(): void
    {
        $result = Str::markdown('[<b>Bold</b>](https://example.com)');
        $this->assertStringContainsString('&lt;b&gt;', $result);
    }

    public function testMarkdownPreservesHorizontalRules(): void
    {
        $result = Str::markdown('---');
        $this->assertStringContainsString('<hr>', $result);
    }

    public function testMarkdownPreservesStrikethrough(): void
    {
        $result = Str::markdown('~~deleted~~');
        $this->assertStringContainsString('<del>deleted</del>', $result);
    }

    // ========================
    // Test: Sanitizer DOM-Fallback (reflected — HTMLPurifier ist installiert)
    // ========================

    private function sanitizeWithDomFallback(string $input): string
    {
        $method = new \ReflectionMethod(Sanitizer::class, 'htmlDomDocument');
        return $method->invoke(null, $input);
    }

    public function testDomFallbackBlocksPlainJavascriptScheme(): void
    {
        $result = $this->sanitizeWithDomFallback('<a href="javascript:alert(1)">x</a>');
        $this->assertStringNotContainsString('javascript:', $result);
    }

    public function testDomFallbackBlocksControlCharBypassInScheme(): void
    {
        // Browsers ignore tab/LF in URL schemes: "java<TAB>script:" executes as
        // javascript:. Built via concatenation so the control char is unambiguous.
        $result = $this->sanitizeWithDomFallback('<a href="java' . "\t" . 'script:alert(1)">x</a>');
        $this->assertStringNotContainsString('alert(1)', $result, 'Tab-prefixed javascript: scheme must be neutralized');
    }

    public function testDomFallbackBlocksNewlineBypassInScheme(): void
    {
        $result = $this->sanitizeWithDomFallback('<a href="java' . "\n" . 'script:alert(1)">x</a>');
        $this->assertStringNotContainsString('alert(1)', $result, 'Newline-prefixed javascript: scheme must be neutralized');
    }
}
