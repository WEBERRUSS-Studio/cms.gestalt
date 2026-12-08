<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use gestalt\Sanitizer;
use gestalt\Str;
use PHPUnit\Framework\TestCase;

/**
 * Sanitizer tests.
 *
 * Covers XSS protection, SVG sanitization and Markdown safety. The HTML
 * sanitising policy itself is stated test by test in
 * tests/core/security/SanitizerPolicyTest.php (decision 0034).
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

    // Defect (measured 2026-10-29 on main@262e71f): every element-removal rule
    // needed a CLOSING tag, so a script element without one survived and was
    // written to uploads/, which the server serves inline with no CSP. The rule
    // is structural now: the SVG is parsed, only graphic elements remain.

    public function testSanitizeSvgRejectsUnclosedScriptElement(): void
    {
        $result = Sanitizer::sanitizeSvg('<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</svg>');
        // Not well-formed XML: rejected outright, never written to disk.
        $this->assertNull($result);
    }

    public function testSanitizeSvgRejectsScriptElementWithoutClosingAngle(): void
    {
        $result = Sanitizer::sanitizeSvg(
            '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)<!--</svg>--></svg>'
        );
        $this->assertNull($result);
    }

    public function testSanitizeSvgRemovesSelfClosingScriptElement(): void
    {
        // Well-formed, needs no closing tag: SVG 1.1 loads the external script.
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink">'
             . '<script xlink:href="https://evil.example/x.js"/></svg>';
        $result = Sanitizer::sanitizeSvg($svg);
        $this->assertNotNull($result);
        $this->assertStringNotContainsString('script', $result);
        $this->assertStringNotContainsString('evil.example', $result);
    }

    public function testSanitizeSvgRemovesXmlEventsHandlerElement(): void
    {
        // <handler> carries inline script through the XML Events namespace.
        $svg = '<svg xmlns="http://www.w3.org/2000/svg">'
             . '<handler xmlns:ev="http://www.w3.org/2001/xml-events" event="load">alert(1)</handler></svg>';
        $result = Sanitizer::sanitizeSvg($svg);
        $this->assertNotNull($result);
        $this->assertStringNotContainsString('handler', $result);
        $this->assertStringNotContainsString('alert', $result);
    }

    public function testSanitizeSvgRemovesSmilAnimationEventInjection(): void
    {
        // SMIL writes the event handler at render time, so no static on* regex
        // ever sees it in the file.
        $svg = '<svg xmlns="http://www.w3.org/2000/svg"><circle cx="5" cy="5" r="4">'
             . '<set attributeName="onload" to="alert(1)"/></circle></svg>';
        $result = Sanitizer::sanitizeSvg($svg);
        $this->assertNotNull($result);
        $this->assertStringNotContainsString('onload', $result);
        $this->assertStringNotContainsString('<set', $result);
    }

    public function testSanitizeSvgRejectsEntityDeclarations(): void
    {
        // Entity declarations are the XXE / entity-expansion entry point.
        $svg = '<svg xmlns="http://www.w3.org/2000/svg">'
             . '<!DOCTYPE svg [<!ENTITY x "injected">]><text>&x;</text></svg>';
        $this->assertNull(Sanitizer::sanitizeSvg($svg));
    }

    public function testSanitizeSvgKeepsDataImageAndExternalLink(): void
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink">'
             . '<image xlink:href="data:image/png;base64,AAA=" width="4" height="4"/>'
             . '<a href="https://example.com">go</a></svg>';
        $result = Sanitizer::sanitizeSvg($svg);
        $this->assertNotNull($result);
        $this->assertStringContainsString('data:image/png;base64,AAA=', $result);
        $this->assertStringContainsString('https://example.com', $result);
    }

    public function testSanitizeSvgAcceptsExporterPrologAndDtd(): void
    {
        // What an exporter writes (prolog, comment, SVG DTD) is not a threat, and
        // the old byte gate rejected it — every Inkscape upload with it.
        $svg = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
             . '<!-- Created with Inkscape -->' . "\n"
             . '<!DOCTYPE svg PUBLIC "-//W3C//DTD SVG 1.1//EN" '
             . '"http://www.w3.org/Graphics/SVG/1.1/DTD/svg11.dtd">' . "\n"
             . '<svg xmlns="http://www.w3.org/2000/svg"><path d="M0 0L1 1"/></svg>';
        $result = Sanitizer::sanitizeSvg($svg);
        $this->assertNotNull($result);
        $this->assertStringStartsWith('<svg', $result);
        $this->assertStringNotContainsString('DOCTYPE', $result);
        $this->assertStringNotContainsString('Inkscape', $result);
        $this->assertStringContainsString('<path', $result);
        // The stored file must pass the sanitizer again (upload of a download).
        $this->assertSame($result, Sanitizer::sanitizeSvg($result));
    }

    public function testSanitizeSvgRejectsPathologicallyNestedMarkup(): void
    {
        // The DOM walk recurses, so a nested bomb is the one shape that could
        // bring the process down. libxml refuses it first (measured: loadXML fails
        // from about 2 000 levels), which pins that it stays a rejection, not a 500.
        $svg = '<svg xmlns="http://www.w3.org/2000/svg">'
             . str_repeat('<g>', 20000) . '<rect width="1" height="1"/>'
             . str_repeat('</g>', 20000) . '</svg>';
        $this->assertNull(Sanitizer::sanitizeSvg($svg));
    }

    public function testSanitizeSvgRejectsXmlThatIsNotAnSvg(): void
    {
        $this->assertNull(Sanitizer::sanitizeSvg('<?xml version="1.0"?><html><body>x</body></html>'));
    }

    public function testSanitizeSvgPreservesRealWorldDesignSvg(): void
    {
        // The allowlist must not cost designers their exports: every element a
        // Penpot/Figma SVG uses stays in place.
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" '
             . 'viewBox="0 0 100 100" width="100" height="100">'
             . '<title>T</title><desc>D</desc>'
             . '<defs><linearGradient id="g"><stop offset="0" stop-color="#fff"/></linearGradient>'
             . '<clipPath id="c"><rect width="10" height="10"/></clipPath>'
             . '<mask id="m"><rect width="10" height="10"/></mask>'
             . '<marker id="k"><path d="M0 0"/></marker>'
             . '<pattern id="p"><circle r="1"/></pattern>'
             . '<filter id="f"><feGaussianBlur stdDeviation="1"/><feOffset dx="1"/>'
             . '<feFlood flood-color="#000"/><feComposite operator="over"/><feMerge><feMergeNode/></feMerge></filter>'
             . '<symbol id="s"><use xlink:href="#s"/></symbol></defs>'
             . '<g clip-path="url(#c)" filter="url(#f)">'
             . '<rect width="10" height="10" fill="url(#g)"/><circle r="1"/><ellipse rx="1" ry="1"/>'
             . '<line x1="0" y1="0" x2="1" y2="1"/><polyline points="0,0 1,1"/><polygon points="0,0 1,1"/>'
             . '<path d="M0 0L1 1" stroke-dasharray="2 2"/>'
             . '<text x="0" y="0"><tspan>a</tspan><textPath href="#p">b</textPath></text>'
             . '<switch><text>fallback</text></switch>'
             . '<foreignObject width="1" height="1"><div/></foreignObject>'
             . '</g></svg>';
        $result = Sanitizer::sanitizeSvg($svg);
        $this->assertNotNull($result);
        foreach (['title', 'desc', 'defs', 'linearGradient', 'stop', 'clipPath', 'mask', 'marker', 'pattern',
                  'filter', 'feGaussianBlur', 'feOffset', 'feFlood', 'feComposite', 'feMerge', 'feMergeNode',
                  'symbol', 'use', 'g', 'rect', 'circle', 'ellipse', 'line', 'polyline', 'polygon', 'path',
                  'text', 'tspan', 'textPath', 'switch'] as $element) {
            $this->assertStringContainsString('<' . $element, $result, $element . ' must survive');
        }
        $this->assertStringContainsString('url(#g)', $result);
        $this->assertStringContainsString('stroke-dasharray="2 2"', $result);
        // foreignObject is the HTML/JS embedding vector — subtree gone.
        $this->assertStringNotContainsString('foreignObject', $result);
        $this->assertStringNotContainsString('<div', $result);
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
    // Test: the DOMDocument policy (reflected — the same path Sanitizer::html() runs,
    // decision 0034 made it the single policy)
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
