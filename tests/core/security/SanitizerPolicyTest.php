<?php

declare(strict_types=1);

namespace gestalt\tests\core\security;

use gestalt\Sanitizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The HTML sanitising policy — one policy, stated by these tests.
 *
 * Why this file exists (QUALITY-13, decision 0034): `Sanitizer::html()` used to run one of two
 * policies, chosen at load time by `file_exists()` on `vendor/ezyang/htmlpurifier/` — a package
 * declared in no `composer.json`, no `composer.lock` and no `installed.json`. A clean
 * `composer install` and every release ZIP ran the DOMDocument path; the dev host and every task
 * worktree (which symlinks `vendor/` from the main checkout) ran the other. Nothing reported
 * which one an installation was under.
 *
 * The DOMDocument path also had an unwrapping defect: a non-allowed element was moved up one
 * level and the walk then recursed into the moved node's *children*, never the node itself, so
 * it skipped both the tag check and the attribute check. The payloads below are the measured
 * ones (audit 2026-12-07, findings F2/F3).
 *
 * Every assertion goes through the public `Sanitizer::html()` — no reflection — because the
 * contract an installation sees is the public one.
 */
final class SanitizerPolicyTest extends TestCase
{
    // ==================================================================
    // Subtask 1: the payloads. No on* attribute and no javascript:/
    // vbscript:/data: URL survives, at nesting depth 1, 2 and 5.
    // ==================================================================

    /**
     * Nesting carriers are elements outside the allowlist: they exercise the unwrap path, which
     * is where the defect lived. The carrier chain ends in an *allowed* element (div, img) that
     * gets moved up — an element that must then still pass the attribute check.
     *
     * @return array<string, array{string}>
     */
    public static function handlerProvider(): array
    {
        return [
            'depth 1, allowed element' => ['<div onclick="alert(1)">T</div>'],
            'depth 2, moved up' => ['<p><font><div onclick="alert(1)">T</div></font></p>'],
            'depth 5, moved up' => [
                '<p><font><font><font><font><div onclick="alert(1)">T</div>'
                . '</font></font></font></font></p>',
            ],
            'onerror on an allowed tag' => ['<img src="/a.png" onerror="alert(1)" alt="a">'],
            'onload on an allowed tag' => ['<p onload="alert(1)">T</p>'],
            'two handlers, one element' => ['<p onclick="alert(1)" onload="alert(2)">T</p>'],
            'handler inside a removed wrapper' => ['<template><p onclick="alert(1)">T</p></template>'],
            'the payload as recorded (F2)' => ['<p><div><div onclick="alert(1)">T</div></div></p>'],
        ];
    }

    #[DataProvider('handlerProvider')]
    public function testNoEventHandlerSurvivesAtAnyNestingDepth(string $input): void
    {
        $output = Sanitizer::html($input);

        foreach (['onclick', 'onerror', 'onload', 'onmouseover'] as $handler) {
            $this->assertStringNotContainsStringIgnoringCase(
                $handler,
                $output,
                "an event handler survived sanitising — {$handler} in: {$output}"
            );
        }
    }

    /**
     * @return array<string, array{string}>
     */
    public static function schemeProvider(): array
    {
        return [
            'javascript: on a link' => ['<a href="javascript:alert(1)">L</a>'],
            'javascript: split by a tab' => ['<a href="java' . "\t" . 'script:alert(1)">L</a>'],
            'vbscript:' => ['<a href="vbscript:msgbox(1)">L</a>'],
            'data:text/html' => ['<a href="data:text/html,<script>alert(1)</script>">L</a>'],
            'data:image/svg+xml' => ['<img src="data:image/svg+xml;base64,AAAA" alt="a">'],
            'javascript: on an image, moved up' => [
                '<p><center><img src="javascript:alert(1)" alt="a"></center></p>',
            ],
            'javascript: inside a removed wrapper' => [
                '<picture><source src="javascript:alert(1)"><img src="/a.png" alt="a"></picture>',
            ],
            'the payload as recorded (F2)' => [
                '<picture><source src="javascript:alert(1)"></picture>',
            ],
        ];
    }

    #[DataProvider('schemeProvider')]
    public function testNoExecutableUrlSchemeSurvives(string $input): void
    {
        $output = Sanitizer::html($input);

        foreach (['javascript:', 'vbscript:', 'data:text/html', 'data:image/svg+xml'] as $scheme) {
            $this->assertStringNotContainsStringIgnoringCase(
                $scheme,
                $output,
                "a {$scheme} URL survived sanitising: {$output}"
            );
        }
    }

    public function testASafeUrlSurvives(): void
    {
        $output = Sanitizer::html('<a href="https://example.com/a?b=1" title="t">L</a>');

        $this->assertStringContainsString('https://example.com/a?b=1', $output);
        $this->assertStringContainsString('title="t"', $output);
    }

    public function testRelativeAndFragmentUrlsSurvive(): void
    {
        $this->assertStringContainsString('/news/a', Sanitizer::html('<a href="/news/a">L</a>'));
        $this->assertStringContainsString('#top', Sanitizer::html('<a href="#top">L</a>'));
    }

    // ==================================================================
    // Subtask 4: the comment question. F2 measured that the DOMDocument
    // path passed comments through verbatim — an internal note typed
    // into a field reached the public frontend. A comment never ships.
    // ==================================================================

    public function testACommentNeverReachesTheOutput(): void
    {
        $output = Sanitizer::html('<!-- internal note: password abc --><p>T</p>');

        $this->assertStringNotContainsString('<!--', $output);
        $this->assertStringNotContainsString('password abc', $output, "a comment's text leaked: {$output}");
        $this->assertStringContainsString('<p>T</p>', $output);
    }

    public function testACommentInsideAWrappedElementIsAlsoDropped(): void
    {
        $output = Sanitizer::html('<font><!-- note --><p>T</p></font>');

        $this->assertStringNotContainsString('note', $output);
        $this->assertStringContainsString('<p>T</p>', $output);
    }

    // ==================================================================
    // Subtask 4: the allowlist census — one case per element, each with
    // its reason. The twelve elements decision 0034 names get an explicit
    // yes/no here; the rest of the list is the union of the two policies
    // that existed before (audit F4), made explicit.
    // ==================================================================

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function allowedElementProvider(): array
    {
        return [
            // Block and structure.
            'p' => ['<p>T</p>', 'p', 'the base block of editorial content'],
            'div' => ['<div>T</div>', 'div', '0034: yes — generic block container, no executable attribute of its own'],
            'section' => ['<section>T</section>', 'section', '0034: yes — semantic block, editors structure pages with it'],
            'h1' => ['<h1>T</h1>', 'h1', 'heading'],
            'h2' => ['<h2>T</h2>', 'h2', 'heading'],
            'h3' => ['<h3>T</h3>', 'h3', 'heading'],
            'h4' => ['<h4>T</h4>', 'h4', 'heading'],
            'h5' => ['<h5>T</h5>', 'h5', 'heading'],
            'h6' => ['<h6>T</h6>', 'h6', 'heading'],
            'blockquote' => ['<blockquote>T</blockquote>', 'blockquote', 'quoted content'],
            'pre' => ['<pre>T</pre>', 'pre', 'preformatted text'],
            'code' => ['<code>T</code>', 'code', 'inline code'],
            'hr' => ['<hr>', 'hr', 'thematic break — Str::markdown() emits it, round-trip parity'],
            'br' => ['<p>a<br>b</p>', 'br', 'line break'],
            // Lists and tables.
            'ul' => ['<ul><li>T</li></ul>', 'ul', 'list'],
            'ol' => ['<ol><li>T</li></ol>', 'ol', 'list'],
            'li' => ['<ul><li>T</li></ul>', 'li', 'list item'],
            'table' => ['<table><tr><td>T</td></tr></table>', 'table', 'table'],
            'thead' => ['<table><thead><tr><td>T</td></tr></thead></table>', 'thead', 'table section'],
            'tbody' => ['<table><tbody><tr><td>T</td></tr></tbody></table>', 'tbody', 'table section'],
            'tfoot' => ['<table><tfoot><tr><td>T</td></tr></tfoot></table>', 'tfoot', 'table section — the pre-0034 richer policy listed it; a table without it is half a table'],
            'tr' => ['<table><tr><td>T</td></tr></table>', 'tr', 'table row'],
            'th' => ['<table><tr><th>T</th></tr></table>', 'th', 'table header cell'],
            'td' => ['<table><tr><td>T</td></tr></table>', 'td', 'table cell'],
            // Figure — 0034 named it: the richer policy listed figure/figcaption but its XHTML
            // 1.0 Strict doctype removed them (audit F4); this policy has no doctype transform.
            'figure' => [
                '<figure><img src="/a.png" alt="a"><figcaption>C</figcaption></figure>',
                'figure',
                '0034: yes — image plus caption pairing',
            ],
            'figcaption' => [
                '<figure><figcaption>C</figcaption></figure>',
                'figcaption',
                '0034: yes — the caption of a figure',
            ],
            // Inline semantics — text-only, no URL attribute of their own.
            'strong' => ['<strong>T</strong>', 'strong', 'inline emphasis'],
            'b' => ['<b>T</b>', 'b', 'inline emphasis'],
            'em' => ['<em>T</em>', 'em', 'inline emphasis'],
            'i' => ['<i>T</i>', 'i', 'inline emphasis'],
            'u' => ['<u>T</u>', 'u', '0034: yes — inline semantics'],
            's' => ['<s>T</s>', 's', '0034: yes — inline semantics'],
            'del' => ['<del>T</del>', 'del', 'inline semantics — Str::markdown() emits it, round-trip parity'],
            'ins' => ['<ins>T</ins>', 'ins', 'inline semantics'],
            'sub' => ['<sub>T</sub>', 'sub', '0034: yes — inline semantics'],
            'sup' => ['<sup>T</sup>', 'sup', '0034: yes — inline semantics'],
            'small' => ['<small>T</small>', 'small', 'inline semantics'],
            'abbr' => ['<abbr title="Hyper Text">HT</abbr>', 'abbr', '0034: yes — carries its definition in title'],
            'cite' => ['<cite>T</cite>', 'cite', '0034: yes — inline semantics'],
            'q' => ['<q>T</q>', 'q', 'inline semantics'],
            'span' => ['<span class="c">T</span>', 'span', '0034: yes — inline container, attribute map limits it'],
            // Links and images — URL attributes, scheme-checked.
            'a' => ['<a href="https://example.com">T</a>', 'a', 'link — href is scheme-checked'],
            'img' => ['<img src="/a.png" alt="a">', 'img', 'image — src is scheme-checked, data: blocked'],
        ];
    }

    #[DataProvider('allowedElementProvider')]
    public function testAnAllowedElementSurvives(string $input, string $element, string $reason): void
    {
        $output = Sanitizer::html($input);

        $this->assertStringContainsString(
            "<{$element}",
            $output,
            "the allowlist promises <{$element}> ({$reason}), the policy dropped it: {$output}"
        );
    }

    /**
     * The other direction. Removed-with-subtree and unwrap are both decided answers for an
     * unlisted element, and the reason differs: an executable or media element's children are
     * part of its payload (subtree removal, the precedent of the SVG path in the same file);
     * a legacy presentational tag only wraps text (unwrap keeps the text).
     *
     * @return array<string, array{string, string, string, string}>
     */
    public static function disallowedElementProvider(): array
    {
        return [
            // Executable or document-in-document — removed with subtree.
            'iframe' => ['<iframe src="https://www.youtube.com/embed/x">fallback</iframe>', 'iframe', 'fallback', 'executable frame'],
            'object' => ['<object data="/a.swf">fallback</object>', 'object', 'fallback', 'executable plugin'],
            'embed' => ['<embed src="/a.swf">', 'embed', '', 'executable plugin — void element, no subtree to remove'],
            'svg' => ['<svg onload="alert(1)"><circle/></svg>', 'svg', '', 'foreign content — Sanitizer::sanitizeSvg() is its own policy for uploads'],
            // Interactive controls — a content field is not a form.
            'form' => ['<form action="/x">fallback</form>', 'form', 'fallback', 'interactive control'],
            'input' => ['<input name="a" value="v">fallback</input>', 'input', '', 'interactive control'],
            'button' => ['<button>T</button>', 'button', 'T', 'interactive control'],
            // Document-level — they change how the page loads.
            'link' => ['<link rel="stylesheet" href="/a.css">', 'link', '', 'document-level'],
            'meta' => ['<meta http-equiv="refresh" content="0">', 'meta', '', 'document-level'],
            'base' => ['<base href="//evil.example/">', 'base', '', 'document-level'],
            // Parser-level trickery — template content re-parses differently.
            'template' => ['<template><script>alert(1)</script></template>', 'template', 'alert', 'parser-level trickery'],
            'noscript' => ['<noscript><img src=x onerror=alert(1)></noscript>', 'noscript', 'onerror', 'parser-level trickery'],
            // Media embeds — 0034 named picture/source: no, until a srcset/source policy
            // exists. Removed with subtree, not unwrapped: unwrapping a video leaves fallback
            // text that looks like content but was marked up as media.
            'picture' => ['<picture><source srcset="/a.png"><img src="/a.png" alt="a"></picture>', 'picture', 'srcset', 'media embed — undecided policy'],
            'source' => ['<source src="/a.mp4">', 'source', '', 'media embed — undecided policy'],
            'audio' => ['<audio src="/a.mp3">fallback</audio>', 'audio', 'fallback', 'media embed — undecided policy'],
            'video' => ['<video src="/a.mp4">fallback</video>', 'video', 'fallback', 'media embed — undecided policy'],
            // Legacy presentational tags — unwrapped, their text survives.
            'font' => ['<font face="arial">T</font>', 'font', '', 'legacy presentational — unwrap keeps the text'],
            'center' => ['<center>T</center>', 'center', '', 'legacy presentational — unwrap keeps the text'],
        ];
    }

    #[DataProvider('disallowedElementProvider')]
    public function testAnUnlistedElementIsHandledAsDecided(
        string $input,
        string $tag,
        string $textThatMustDie,
        string $reason
    ): void {
        $output = Sanitizer::html($input);

        $this->assertStringNotContainsString(
            "<{$tag}",
            $output,
            "an unlisted <{$tag}> survived ({$reason}): {$output}"
        );

        if ($textThatMustDie !== '') {
            $this->assertStringNotContainsString(
                $textThatMustDie,
                $output,
                "the subtree of an unlisted <{$tag}> survived ({$reason}): {$output}"
            );
        }
    }

    public function testAnUnwrappedLegacyTagKeepsItsText(): void
    {
        $this->assertSame('T', trim(Sanitizer::html('<font face="arial">T</font>')));
    }

    // ==================================================================
    // Subtask 4: the attribute rule. A tag with an entry in the policy map
    // keeps only its listed attributes; a tag without an entry keeps every
    // attribute except on* handlers and URL attributes with an unsafe scheme
    // — the allowed tag set carries no other executable attribute (audit
    // F4: style/expression() is dead in every browser this product supports).
    // ==================================================================

    public function testATagWithAnAttributeMapKeepsOnlyListedAttributes(): void
    {
        $output = Sanitizer::html('<a href="https://example.com" ping="https://track.example" title="t">L</a>');

        $this->assertStringContainsString('href="https://example.com"', $output);
        $this->assertStringContainsString('title="t"', $output);
        $this->assertStringNotContainsString('ping', $output, "a ping attribute survived: {$output}");
    }

    public function testImgKeepsItsListedAttributesOnly(): void
    {
        $output = Sanitizer::html('<img src="/a.png" srcset="/a.png 2x" alt="a" width="10">');

        $this->assertStringContainsString('src="/a.png"', $output);
        $this->assertStringContainsString('alt="a"', $output);
        $this->assertStringNotContainsString('srcset', $output, "a srcset attribute survived: {$output}");
    }

    public function testSpanKeepsClassStyleTitleOnly(): void
    {
        $output = Sanitizer::html('<span class="c" style="color:red" data-x="1">T</span>');

        $this->assertStringContainsString('class="c"', $output);
        $this->assertStringContainsString('style="color:red"', $output);
        $this->assertStringNotContainsString('data-x', $output, "a data-x attribute survived: {$output}");
    }

    public function testATagWithoutAnEntryKeepsNonExecutableAttributes(): void
    {
        $output = Sanitizer::html('<p class="lead" id="x" style="color:red">T</p>');

        $this->assertStringContainsString('class="lead"', $output);
        $this->assertStringContainsString('id="x"', $output);
        $this->assertStringContainsString('style="color:red"', $output);
    }

    public function testTheRemovedListIsAbsoluteEvenWhenACallerOverridesTheAllowlist(): void
    {
        $output = Sanitizer::html('<script>alert(1)</script><p>T</p>', ['script', 'p']);

        $this->assertStringNotContainsString('script', $output);
        $this->assertStringNotContainsString('alert', $output);
        $this->assertStringContainsString('<p>T</p>', $output);
    }

    // ==================================================================
    // Structure: removed elements take their subtree with them.
    // ==================================================================

    public function testScriptStyleAndSvgAreRemovedWithTheirSubtree(): void
    {
        foreach (['<script>alert(1)</script>', '<style>body{color:red}</style>', '<svg onload="alert(1)"><circle/></svg>'] as $input) {
            $output = Sanitizer::html($input);

            $this->assertSame('', trim(strip_tags($output)), "element survived: {$input} -> {$output}");
        }
    }

    public function testLegitimateEditorialContentIsPreserved(): void
    {
        $input = '<h2>Überschrift</h2><p>Ein <strong>fetter</strong> und ein '
            . '<a href="https://example.com" title="t">Link</a>, ein <em>Kursiv-</em>'
            . ' und ein <code>Inline</code>-Snippet.</p><ul><li>eins</li><li>zwei</li></ul>';

        $this->assertSame($input, Sanitizer::html($input));
    }

    /**
     * Found while making this policy the only one: the pre-fix path parsed the
     * fragment without an encoding declaration, so libxml read UTF-8 as
     * Latin-1 and saved it back double-encoded — measured on the path every
     * release ZIP ran: "Überschrift" -> "Ãœberschrift". Every markdown/content
     * field passes through Sanitizer::html() (blueprint.php), so every
     * non-ASCII character of stored content was affected on every delivery
     * line except the dev host, which carried the orphan directory.
     */
    public function testNonAsciiContentIsNotDoubleEncoded(): void
    {
        $input = '<p>Überschrift — Straße</p>';

        $this->assertSame($input, Sanitizer::html($input));
    }

    // ==================================================================
    // Subtask 5: the policy is stated at runtime — one line a test, an
    // operator or a panel diagnostic can read, so a future second policy
    // cannot hide the way the load-time switch did.
    // ==================================================================

    public function testThePolicyIsStatedAtRuntime(): void
    {
        $this->assertSame('domdocument allowlist, single policy (decision 0034)', Sanitizer::policy());
    }

    /**
     * The guard against the failure that started the row: a security control whose behaviour
     * depends on a directory the repository does not control. No code outside tests/ may
     * reference the removed package or its vendor path.
     */
    public function testThePolicyHasNoDependencyOnAVendorDirectory(): void
    {
        $root = dirname(__DIR__, 3);
        $hits = [];

        foreach (['core', 'modules', 'extensions', 'api'] as $dir) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/' . $dir)) as $file) {
                if ($file->isFile() && $file->getExtension() === 'php') {
                    $body = (string) file_get_contents($file->getPathname());
                    if (stripos($body, 'htmlpurifier') !== false || str_contains($body, 'vendor/ezyang')) {
                        $hits[] = str_replace($root . '/', '', $file->getPathname());
                    }
                }
            }
        }

        $this->assertSame([], $hits, "a sanitising policy must not depend on an undeclared package: " . implode(', ', $hits));
    }
}
