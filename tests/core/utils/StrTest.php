<?php

declare(strict_types=1);

namespace gestalt\tests\core\utils;

use gestalt\Str;
use PHPUnit\Framework\TestCase;

/**
 * Str-Tests.
 *
 * Testet alle statischen Methoden der Str-Hilfsklasse:
 * slug, markdown, truncate, singular, formatFileSize.
 */
class StrTest extends TestCase
{
    // ========================
    // Str::slug() — Basic
    // ========================

    public function testSlugSimple(): void
    {
        $this->assertSame('hello-world', Str::slug('Hello World'));
    }

    public function testSlugLowercase(): void
    {
        $this->assertSame('already-lowercase', Str::slug('already-lowercase'));
    }

    public function testSlugWithNumbers(): void
    {
        $this->assertSame('test-123', Str::slug('Test 123'));
    }

    public function testSlugWithMultipleSpaces(): void
    {
        $this->assertSame('test', Str::slug('Test   '));
    }

    public function testSlugWithSpecialCharacters(): void
    {
        $this->assertSame('test-value', Str::slug('Test@Value!'));
    }

    public function testSlugEmptyString(): void
    {
        $this->assertSame('', Str::slug(''));
    }

    public function testSlugOnlySpecialChars(): void
    {
        $this->assertSame('', Str::slug('!@#$%^&*()'));
    }

    public function testSlugWithUnderscores(): void
    {
        // slug converts underscores to hyphens (non-alphanumeric → hyphen)
        $this->assertSame('test-value', Str::slug('Test_value'));
    }

    public function testSlugWithDots(): void
    {
        // slug converts dots to hyphens (non-alphanumeric → hyphen)
        $this->assertSame('test-value', Str::slug('Test.value'));
    }

    public function testSlugAlreadySlug(): void
    {
        $this->assertSame('already-a-slug', Str::slug('already-a-slug'));
    }

    public function testSlugWithLeadingTrailingDashes(): void
    {
        $slug = Str::slug('---hello---');
        $this->assertSame('hello', $slug);
    }

    // ========================
    // Str::slug() — German Umlauts
    // ========================

    public function testSlugGermanUmlautAE(): void
    {
        $this->assertSame('maennlich', Str::slug('Männlich'));
    }

    public function testSlugGermanUmlautOE(): void
    {
        $this->assertSame('woerter', Str::slug('Wörter'));
    }

    public function testSlugGermanUmlautUE(): void
    {
        $this->assertSame('schluessel', Str::slug('Schlüssel'));
    }

    public function testSlugGermanEszett(): void
    {
        $this->assertSame('strasse', Str::slug('Straße'));
    }

    public function testSlugGermanUppercaseUmlauts(): void
    {
        // Ä→Ae, Ö→Oe, Ü→Ue via transliterator, then strtolower applied
        $this->assertSame('aeoeue', Str::slug('ÄÖÜ'));
    }

    public function testSlugMixedGerman(): void
    {
        // ü→ue, ß→ss via transliterator/fallback
        $slug = Str::slug('Müllerstraße');
        $this->assertSame('muellerstrasse', $slug);
    }

    // ========================
    // Str::slug() — Other Languages
    // ========================

    public function testSlugFrenchAccents(): void
    {
        $slug = Str::slug('Élève naïve');
        $this->assertSame('eleve-naive', $slug);
    }

    public function testSlugSpanish(): void
    {
        $this->assertSame('nino', Str::slug('Niño'));
    }

    public function testSlugJapanese(): void
    {
        // Without intl, Japanese becomes empty or partial
        $slug = Str::slug('こんにちは');
        // Should not crash
        $this->assertIsString($slug);
    }

    // ========================
    // Str::slug() — Edge Cases
    // ========================

    public function testSlugWithLongString(): void
    {
        $long = str_repeat('a', 1000);
        $slug = Str::slug($long);
        $this->assertNotEmpty($slug);
    }

    public function testSlugWithWhitespace(): void
    {
        $this->assertSame('test', Str::slug('  test  '));
    }

    // ========================
    // Str::markdown() — Headings
    // ========================

    public function testMarkdownHeadingH1(): void
    {
        $this->assertSame('<h1>Heading</h1>', Str::markdown('# Heading'));
    }

    public function testMarkdownHeadingH2(): void
    {
        $this->assertSame('<h2>Subheading</h2>', Str::markdown('## Subheading'));
    }

    public function testMarkdownHeadingH3(): void
    {
        $this->assertSame('<h3>Deeper</h3>', Str::markdown('### Deeper'));
    }

    public function testMarkdownHeadingH6(): void
    {
        $this->assertSame('<h6>Smallest</h6>', Str::markdown('###### Smallest'));
    }

    public function testMarkdownHeadingInlineFormatting(): void
    {
        $this->assertStringContainsString('<strong>', Str::markdown('# **Bold** Heading'));
    }

    // ========================
    // Str::markdown() — Horizontal Rules
    // ========================

    public function testMarkdownHorizontalRule(): void
    {
        $this->assertSame('<hr>', Str::markdown('---'));
    }

    public function testMarkdownHorizontalRuleAsterisks(): void
    {
        $this->assertSame('<hr>', Str::markdown('***'));
    }

    public function testMarkdownHorizontalRuleUnderscores(): void
    {
        $this->assertSame('<hr>', Str::markdown('___'));
    }

    // ========================
    // Str::markdown() — Lists
    // ========================

    public function testMarkdownUnorderedList(): void
    {
        $content = "- Item 1\n- Item 2\n- Item 3";
        $result = Str::markdown($content);
        $this->assertStringContainsString('<li>Item 1</li>', $result);
        $this->assertStringContainsString('<li>Item 2</li>', $result);
        $this->assertStringContainsString('<li>Item 3</li>', $result);
    }

    // ========================
    // Str::markdown() — Paragraphs
    // ========================

    public function testMarkdownParagraph(): void
    {
        $this->assertStringContainsString('<p>Hello world</p>', Str::markdown('Hello world'));
    }

    public function testMarkdownMultipleParagraphs(): void
    {
        $content = "First paragraph\n\nSecond paragraph";
        $result = Str::markdown($content);
        $this->assertStringContainsString('<p>First paragraph</p>', $result);
        $this->assertStringContainsString('<p>Second paragraph</p>', $result);
    }

    // ========================
    // Str::markdown() — Inline Formatting
    // ========================

    public function testMarkdownBold(): void
    {
        $this->assertStringContainsString('<strong>bold</strong>', Str::markdown('**bold**'));
    }

    public function testMarkdownBoldUnderscores(): void
    {
        $this->assertStringContainsString('<strong>bold</strong>', Str::markdown('__bold__'));
    }

    public function testMarkdownItalic(): void
    {
        $this->assertStringContainsString('<em>italic</em>', Str::markdown('*italic*'));
    }

    public function testMarkdownItalicUnderscores(): void
    {
        $this->assertStringContainsString('<em>italic</em>', Str::markdown('_italic_'));
    }

    public function testMarkdownStrikethrough(): void
    {
        $this->assertStringContainsString('<del>deleted</del>', Str::markdown('~~deleted~~'));
    }

    public function testMarkdownCode(): void
    {
        $this->assertStringContainsString('<code>', Str::markdown('`code`'));
    }

    public function testMarkdownCodeEscapesHtml(): void
    {
        $result = Str::markdown('`<script>`');
        $this->assertStringContainsString('&lt;script&gt;', $result);
    }

    public function testMarkdownLink(): void
    {
        $result = Str::markdown('[Click](https://example.com)');
        $this->assertStringContainsString('<a href="https://example.com">', $result);
        $this->assertStringContainsString('Click</a>', $result);
    }

    public function testMarkdownLinkEscapesHtml(): void
    {
        $result = Str::markdown('[<b>Bold</b>](https://example.com)');
        // The link text should be escaped
        $this->assertStringContainsString('&lt;b&gt;', $result);
    }

    public function testMarkdownImage(): void
    {
        $result = Str::markdown('![Alt text](image.png)');
        $this->assertStringContainsString('<img src="image.png"', $result);
        $this->assertStringContainsString('alt="Alt text"', $result);
    }

    public function testMarkdownApostropheSurvivesTheEscapeDecodeReEscapeRoundTrip(): void
    {
        // markdown() escapes, decodes its captures, then re-escapes them — so the
        // dialect is load-bearing (Decision 0045). With ENT_HTML5 the apostrophe
        // became `&apos;`, htmlspecialchars_decode(…, ENT_QUOTES) does not decode
        // that, and the re-escape turned its `&` into `&amp;`. Measured on main:
        // `<a href="/x">it&amp;apos;s here</a>` — a visible entity in the label.
        $result = Str::markdown("Read [it's here](/x) and see ![alt 'tag](/i.png)");
        $this->assertStringContainsString(">it&#039;s here</a>", $result);
        $this->assertStringContainsString('alt="alt &#039;tag"', $result);
        $this->assertStringNotContainsString('&amp;apos;', $result);
        $this->assertStringNotContainsString('&amp;#039;', $result);
    }

    public function testMarkdownLinkWithBasePath(): void
    {
        // When BASE_URL is defined, root-relative links should be prefixed
        define('BASE_URL', '/myapp');
        $result = Str::markdown('[Link](/path)');
        $this->assertStringContainsString('href="/myapp/path"', $result);
        // No clean-up exists: a constant cannot be undefined, so this define
        // leaks into every test that runs after this file. Tests downstream
        // compute their expected prefix instead of assuming a clean process —
        // see the note in "Str::markdown() — BASE_URL edge cases" below and
        // .agents/memory/process-wide-constants-and-isolated-process-traps.md.
    }

    public function testMarkdownLinkWithJavasciptProtocolStripped(): void
    {
        $result = Str::markdown('[Click](javascript:alert(1))');
        $this->assertStringNotContainsString('javascript:', $result);
    }

    public function testMarkdownLinkWithDataProtocolStripped(): void
    {
        $result = Str::markdown('[Click](data:text/html,<script>)');
        $this->assertStringNotContainsString('data:text/html', $result);
    }

    public function testMarkdownEscapesBareScriptTag(): void
    {
        // v1.2 TASK-05's acceptance criteria, bare form: the payload is not
        // smuggled through a Markdown construct, it is just raw HTML in the
        // text. The escape-before-any-syntax order in Str::markdown()
        // (Decision 0045, the one-sink rule) is what must neutralise this;
        // the existing pins cover only the code-span and link-label forms.
        $result = Str::markdown('<script>alert(1)</script>');
        $this->assertStringNotContainsString('<script>', $result);
        $this->assertStringContainsString('&lt;script&gt;', $result);
    }

    public function testMarkdownEscapesBareImgOnerrorTag(): void
    {
        // The tag must not survive as a tag — `onerror=` may remain in the
        // text (escaped, inert: there is no element to attach it to), but
        // `<img` opening it must not.
        $result = Str::markdown('<img src=x onerror=alert(1)>');
        $this->assertStringNotContainsString('<img', $result);
        $this->assertStringContainsString('&lt;img', $result);
    }

    public function testMarkdownImageUrlCannotBreakOutOfItsAttribute(): void
    {
        // The attribute-injection shape: a quote inside the URL closes the
        // src attribute and attaches a live handler. markdownUrlIsSafe() and
        // the escape order defuse it — the emitted src must carry no raw
        // closing quote before the attribute ends.
        $result = Str::markdown('![x](https://x/a.png" onerror="alert(1))');
        $this->assertStringNotContainsString('src="https://x/a.png" onerror=', $result);
        $this->assertStringContainsString('&quot; onerror=&quot;', $result);
    }

    // ========================
    // Str::markdown() — Edge Cases
    // ========================

    public function testMarkdownEmptyString(): void
    {
        $this->assertSame('', Str::markdown(''));
    }

    public function testMarkdownOnlyWhitespace(): void
    {
        $this->assertSame('', Str::markdown('   '));
    }

    public function testMarkdownMixedContent(): void
    {
        $content = "# Title\n\nSome text\n\n- Item 1\n- Item 2";
        $result = Str::markdown($content);
        $this->assertStringContainsString('<h1>Title</h1>', $result);
        $this->assertStringContainsString('<p>Some text</p>', $result);
        $this->assertStringContainsString('<li>Item 1</li>', $result);
    }

    // ========================
    // Str::truncate()
    // ========================

    public function testTruncateNoTruncation(): void
    {
        $this->assertSame('Hello', Str::truncate('Hello', 10));
    }

    public function testTruncateExactLength(): void
    {
        $this->assertSame('Hello', Str::truncate('Hello', 5));
    }

    public function testTruncateShortens(): void
    {
        $result = Str::truncate('Hello World', 5);
        $this->assertSame('Hello...', $result);
    }

    public function testTruncateCustomSuffix(): void
    {
        $result = Str::truncate('Hello World', 5, '…');
        $this->assertSame('Hello…', $result);
    }

    public function testTruncateEmptyString(): void
    {
        $this->assertSame('', Str::truncate('', 10));
    }

    public function testTruncateZeroLength(): void
    {
        $result = Str::truncate('Hello', 0);
        $this->assertSame('...', $result);
    }

    public function testTruncateMultibyte(): void
    {
        $result = Str::truncate('Héllo Wörld', 5);
        $this->assertSame('Héllo...', $result);
    }

    public function testTruncateMultibyteExact(): void
    {
        // 'Héllo' is exactly 5 multibyte chars, so truncation at 5 adds suffix
        $this->assertSame('Héllo...', Str::truncate('Héllo Wörld', 5));
    }

    public function testTruncateMultibyteNoTruncation(): void
    {
        // String shorter than limit should not be truncated
        $this->assertSame('Hello', Str::truncate('Hello', 10));
    }

    // ========================
    // Str::singular()
    // ========================

    public function testSingularSimple(): void
    {
        $this->assertSame('cat', Str::singular('cats'));
    }

    public function testSingularIrregularWords(): void
    {
        $this->assertSame('news', Str::singular('news'));
        $this->assertSame('series', Str::singular('series'));
        $this->assertSame('species', Str::singular('species'));
        $this->assertSame('fish', Str::singular('fish'));
        $this->assertSame('sheep', Str::singular('sheep'));
        $this->assertSame('moose', Str::singular('moose'));
        $this->assertSame('deer', Str::singular('deer'));
    }

    public function testSingularAlreadySingular(): void
    {
        $this->assertSame('cat', Str::singular('cat'));
    }

    public function testSingularPluralWord(): void
    {
        // singular() doesn't handle irregular plurals like 'children' → returns unchanged
        $this->assertSame('children', Str::singular('children'));
    }

    public function testSingularRegularWords(): void
    {
        // singular() strips trailing 's' (simple rule, no ies→y conversion)
        $this->assertSame('categorie', Str::singular('categories'));
        $this->assertSame('buse', Str::singular('buses'));  // just removes last s
    }

    public function testSingularSimplePlural(): void
    {
        // Simple plurals (just add s) work correctly
        $this->assertSame('book', Str::singular('books'));
        $this->assertSame('cat', Str::singular('cats'));
    }

    public function testSingularWordEndingInSs(): void
    {
        // Words ending in 'ss' should not be singularized
        $this->assertSame('grass', Str::singular('grass'));
    }

    public function testSingularEmptyString(): void
    {
        $this->assertSame('', Str::singular(''));
    }

    public function testSingularUppercase(): void
    {
        $this->assertSame('Cat', Str::singular('Cats'));
    }

    // ========================
    // Str::formatFileSize()
    // ========================

    public function testFormatFileSizeBytes(): void
    {
        $this->assertSame('0 B', Str::formatFileSize(0));
        $this->assertSame('512 B', Str::formatFileSize(512));
        $this->assertSame('1023 B', Str::formatFileSize(1023));
    }

    public function testFormatFileSizeKilobytes(): void
    {
        $this->assertSame('1 KB', Str::formatFileSize(1024));
        $this->assertSame('1.5 KB', Str::formatFileSize(1536));
        $this->assertSame('10 KB', Str::formatFileSize(10240));
    }

    public function testFormatFileSizeMegabytes(): void
    {
        $this->assertSame('1 MB', Str::formatFileSize(1048576));
        $this->assertSame('1.5 MB', Str::formatFileSize(1572864));
    }

    public function testFormatFileSizeGigabytes(): void
    {
        $this->assertSame('1 GB', Str::formatFileSize(1073741824));
        $this->assertSame('1.5 GB', Str::formatFileSize(1610612736));
    }

    public function testFormatFileSizeLarge(): void
    {
        $result = Str::formatFileSize(10737418240);
        $this->assertStringContainsString('GB', $result);
    }

    public function testFormatFileSizeEdge(): void
    {
        // 1024 bytes = 1 KB, formatFileSize converts at 1024 threshold
        $this->assertSame('1 KB', Str::formatFileSize(1024));
    }

    public function testFormatFileSizeSmallBytes(): void
    {
        // Below 1024 stays in bytes
        $this->assertSame('500 B', Str::formatFileSize(500));
    }

    // ========================
    // Str::markdown() — BASE_URL edge cases
    //
    // BASE_URL is a process-wide constant: every define below leaks into all
    // tests that run after this file, and the suite order is directory-scan
    // order — a test file moving behind this one inherits '/myapp'. Two rules
    // for tests downstream of here (measured 2026-12-06, PILLAR-04 slice 1):
    // compute the expected prefix with defined('BASE_URL') ? BASE_URL : '',
    // and do NOT reach for @runInSeparateProcess — tests/bootstrap.php
    // rebuilds tests/tmp/content in every process and deletes it on exit, so
    // an isolation child tears down the scratch tree the parent still reads.
    // ========================

    public function testMarkdownLinkWithBasePathRootRelative(): void
    {
        // When BASE_URL is defined and link starts with /, prepend BASE_URL.
        // This tests the internal BASE_URL handling in parseInlineMarkdown.
        // The define leaks process-wide — see the section note below.
        if (!defined('BASE_URL')) {
            define('BASE_URL', '/myapp');
        }
        $result = Str::markdown('[Link](/path)');
        $this->assertStringContainsString('href="/myapp/path"', $result);
    }

    public function testMarkdownImageWithBasePathRootRelative(): void
    {
        if (!defined('BASE_URL')) {
            define('BASE_URL', '/myapp');
        }
        $result = Str::markdown('![Alt](/img.png)');
        $this->assertStringContainsString('src="/myapp/img.png"', $result);
    }

    // ========================
    // Str::markdown() — nginx-Routing: Bilder & Links mit BASE_URL
    // ========================

    public function testMarkdownImageStaticExtensionNoRoutePrefix(): void
    {
        // Bilder mit statischer Extension (jpg, png, etc.) erhalten KEINEN Route-Präfix.
        // BASE_URL kann bereits von einem vorherigen Test gesetzt sein.
        $baseUrl = defined('BASE_URL') ? BASE_URL : '';
        $result = Str::markdown('![Foto](/uploads/foto.jpg)');
        // Statisches Bild → BASE_URL + Pfad
        $this->assertStringContainsString('src="' . $baseUrl . '/uploads/foto.jpg"', $result);
    }

    public function testMarkdownLinkRoutePrefixForRootPath(): void
    {
        // Root-relative Links erhalten den BASE_URL-Präfix (saubere Pfade).
        $baseUrl = defined('BASE_URL') ? BASE_URL : '';
        $result = Str::markdown('[text](/about)');
        $this->assertStringContainsString('href="' . $baseUrl . '/about"', $result);
    }

    // ========================
    // Str::markdown() — List markup is well-formed
    // ========================

    public function testMarkdownWrapsListItemsInOneUl(): void
    {
        // Consecutive "- " lines used to emit bare <li> siblings — invalid
        // markup that browsers repair with an implicit <ul>.
        $result = Str::markdown("- a\n- b\n- c");
        $this->assertSame(1, substr_count($result, '<ul>'));
        $this->assertSame(1, substr_count($result, '</ul>'));
        $this->assertMatchesRegularExpression('/<ul>.*<\/ul>/s', $result);
    }

    public function testMarkdownSeparatesTwoListRuns(): void
    {
        $result = Str::markdown("- a\n- b\n\ntext\n\n- c");
        $this->assertSame(2, substr_count($result, '<ul>'));
        $this->assertSame(2, substr_count($result, '</ul>'));
        $this->assertStringContainsString('<p>text</p>', $result);
    }

    public function testMarkdownClosesListBeforeHeading(): void
    {
        $result = Str::markdown("- a\n## Head");
        $this->assertMatchesRegularExpression('/<ul>.*<\/ul>\s*<h2>Head<\/h2>/s', $result);
    }

    // ========================
    // Str::safeUrl()
    // ========================

    public function testSafeUrlAllowsHttpHttpsMailto(): void
    {
        $this->assertSame('https://example.com/a', Str::safeUrl('https://example.com/a'));
        $this->assertSame('http://example.com', Str::safeUrl('http://example.com'));
        $this->assertSame('mailto:a@b.c', Str::safeUrl('mailto:a@b.c'));
    }

    public function testSafeUrlAllowsProtocolRelativeAndRelativePaths(): void
    {
        $this->assertSame('//cdn.example.com/x', Str::safeUrl('//cdn.example.com/x'));
        $this->assertSame('/uploads/a.png', Str::safeUrl('/uploads/a.png'));
        $this->assertSame('a.png', Str::safeUrl('a.png'));
        $this->assertSame('#top', Str::safeUrl('#top'));
    }

    public function testSafeUrlRejectsOtherSchemes(): void
    {
        $this->assertSame('', Str::safeUrl('javascript:alert(1)'));
        $this->assertSame('', Str::safeUrl('JavaScript:alert(1)'));
        $this->assertSame('', Str::safeUrl('data:text/html,<script>'));
        $this->assertSame('', Str::safeUrl('vbscript:msgbox(1)'));
        $this->assertSame('', Str::safeUrl('file:///etc/passwd'));
        $this->assertSame('', Str::safeUrl('ftp://example.com'));
    }

    public function testSafeUrlRejectsControlCharObfuscatedSchemes(): void
    {
        // URL parsers delete ASCII control characters before parsing.
        $this->assertSame('', Str::safeUrl("java\tscript:alert(1)"));
        $this->assertSame('', Str::safeUrl("java\nscript:alert(1)"));
    }

    public function testSafeUrlRejectsEmptyAndWhitespace(): void
    {
        $this->assertSame('', Str::safeUrl(''));
        $this->assertSame('', Str::safeUrl('   '));
    }

    // ========================
    // Str::markdown() — QUALITY-15: identifiers survive; the parser
    // boundary is asserted as behaviour, one test per construct.
    // ========================

    public function testMarkdownKeepsIdentifiersWithUnderscores(): void
    {
        $result = Str::markdown('Der Feldname heisst entry_name und page_slug.');

        $this->assertStringNotContainsString('<em>', $result, "identifiers were mangled: {$result}");
        $this->assertStringContainsString('entry_name und page_slug', $result);
    }

    public function testMarkdownKeepsSnakeCaseWords(): void
    {
        $result = Str::markdown('snake_case_case');

        $this->assertStringNotContainsString('<em>', $result);
        $this->assertStringContainsString('snake_case_case', $result);
    }

    public function testAloneUnderscoreStaysLiteral(): void
    {
        $result = Str::markdown('_');

        $this->assertStringNotContainsString('<em>', $result);
        $this->assertStringContainsString('_', $result);
    }

    public function testDoubleUnderscoreStillMakesBold(): void
    {
        $this->assertStringContainsString('<strong>bold</strong>', Str::markdown('__bold__'));
    }

    public function testAsteriskEmphasisStillWorks(): void
    {
        $this->assertStringContainsString('<em>emphasis</em>', Str::markdown('*emphasis*'));
    }

    public function testUnderscoreEmphasisStillWorksAtWordEdges(): void
    {
        $this->assertStringContainsString('<em>emphasis</em>', Str::markdown('_emphasis_'));
        $this->assertStringContainsString('<em>world</em>', Str::markdown('hello _world_ foo'));
    }

    public function testLinkLabelWithUnderscoresIsNotEmphasised(): void
    {
        $result = Str::markdown('[my_label_here](https://example.com)');

        $this->assertStringNotContainsString('<em>', $result);
        $this->assertStringNotContainsString('&lt;em&gt;', $result, "the label shows literal em tags: {$result}");
        $this->assertStringContainsString('my_label_here', $result);
    }

    // --- The boundary: ordered lists are supported; the rest of the
    // --- constructs are documented limits, asserted so CI knows which.

    public function testMarkdownOrderedList(): void
    {
        $result = Str::markdown("1. erster\n2. zweiter");

        $this->assertStringContainsString('<ol>', $result);
        $this->assertStringContainsString('<li>erster</li>', $result);
        $this->assertStringContainsString('<li>zweiter</li>', $result);
    }

    public function testMarkdownMixedListTypesBecomeSeparateLists(): void
    {
        $result = Str::markdown("- a\n1. b");

        $this->assertStringContainsString('<ul>', $result);
        $this->assertStringContainsString('<ol>', $result);
        $this->assertLessThan(strpos($result, '<ol>'), strpos($result, '<ul>'), "list order changed: {$result}");
        $this->assertStringContainsString('<li>a</li>', $result);
        $this->assertStringContainsString('<li>b</li>', $result);
    }

    public function testMarkdownNestedListStaysFlat(): void
    {
        // Documented limit: the block parser trims indentation, so a nested
        // list renders as two flat items. Asserted as behaviour, not fixed here.
        $result = Str::markdown("- a\n  - b");

        $this->assertSame(1, substr_count($result, '<ul>'), "nesting appeared where only flat is promised: {$result}");
        $this->assertStringContainsString('<li>a</li>', $result);
        $this->assertStringContainsString('<li>b</li>', $result);
    }

    public function testMarkdownTableStaysLiteralText(): void
    {
        // Documented limit: no table syntax; the pipes are literal text.
        $result = Str::markdown('| a | b |');

        $this->assertStringNotContainsString('<table', $result);
        $this->assertStringContainsString('| a | b |', $result);
    }

    public function testMarkdownBlockquoteStaysLiteralText(): void
    {
        // Documented limit: no blockquote syntax; the > is escaped literal text.
        $result = Str::markdown('> ein Zitat');

        $this->assertStringNotContainsString('<blockquote', $result);
        $this->assertStringContainsString('&gt; ein Zitat', $result);
    }

    public function testMarkdownFencedCodeStaysParagraph(): void
    {
        // Documented limit: no fenced code blocks; only inline backticks exist,
        // measured output pinned so a future change has to decide, not drift.
        $result = Str::markdown("```\ncode\n```");

        $this->assertStringNotContainsString('<pre>', $result);
        $this->assertSame('<p><code>`</code> code <code>`</code></p>', $result);
    }
}
