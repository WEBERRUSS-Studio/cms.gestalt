<?php

declare(strict_types=1);

namespace gestalt\tests\extensions\protectedmedia;

use PHPUnit\Framework\TestCase;
use ProtectedMedia\RenderRewrite;
use ProtectedMedia\TokenService;

require_once __DIR__ . '/../../../extensions/protected-media/lib/bootstrap.php';
require_once __DIR__ . '/../../../extensions/protected-media/lib/render-rewrite.php';

/**
 * The render rewrite (MEDIA-05): protected references in rendered HTML
 * become freshly signed endpoint URLs, public references pass through
 * byte-identical, text is never mangled.
 *
 * Driven through the pure library (RenderRewrite) AND through the hook
 * closure the manifest registers (hooks/page-html.php) — the seam the CMS
 * filter chain actually calls.
 */
final class RenderRewriteTest extends TestCase
{
    /** @var string */
    private $dir = '';

    /** @var string */
    private $extDir = '';

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/pm-rewrite-' . bin2hex(random_bytes(6));
        mkdir($this->dir . '/runtime', 0775, true);
        $this->extDir = dirname(__DIR__, 3) . '/extensions/protected-media';

        TokenService::reset();
        TokenService::boot($this->extDir);
        TokenService::useRuntimeDirForTests($this->dir . '/runtime');
        TokenService::useConfigForTests($this->config());
    }

    protected function tearDown(): void
    {
        TokenService::useConfigForTests(null);
        TokenService::useRuntimeDirForTests(null);
        TokenService::reset();
        $this->rrmdir($this->dir);
    }

    /**
     * @return void
     */
    private function rrmdir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $dir . '/' . $entry;
            is_dir($path) && !is_link($path) ? $this->rrmdir($path) : @unlink($path);
        }
        @rmdir($dir);
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function config(array $overrides = []): array
    {
        return array_merge([
            'protected_dirs' => ['protected/studio'],
            'auth_mode' => TokenService::MODE_SIGNED,
            'link_ttl' => 3600,
            'audience_ttl_max' => 604800,
        ], $overrides);
    }

    /**
     * Extract the query of the signed media.php URL in $html. The serializer
     * escapes '&' to '&amp;' inside attributes (correct HTML) — decode before
     * parsing, the way any consumer's browser would.
     *
     * @return array<string, string>
     */
    private function signedQuery(string $html): array
    {
        $this->assertMatchesRegularExpression('/media\.php\?/', $html, 'a signed URL is in the output');
        preg_match('/media\.php\?([^"\' >]*)/', $html, $m);
        $query = [];
        parse_str(html_entity_decode((string) ($m[1] ?? ''), ENT_QUOTES | ENT_HTML5), $query);

        return $query;
    }

    // ── 1/2. the rewrite itself (criteria 1 + 2) ────────────────────────────

    public function testProtectedImageSrcBecomesASignedUrlThatVerifies(): void
    {
        $html = '<img src="/uploads/protected/studio/book.png" alt="Book">';
        $out = RenderRewrite::rewrite($html, $this->config());
        $this->assertNotNull($out, 'a protected reference rewrites');

        $query = $this->signedQuery((string) $out);
        $this->assertSame('studio/book.png', $query['f'] ?? '', 'f is the path relative to the protected root');
        $this->assertSame(
            TokenService::VALID,
            TokenService::verify((string) $query['f'], (string) $query['e'], (string) $query['s']),
            'the minted URL verifies against the library — the endpoint will serve it'
        );
        $this->assertStringNotContainsString('/uploads/protected/studio/book.png', (string) $out, 'the raw reference is gone');
        $this->assertStringContainsString('alt="Book"', (string) $out, 'neighbouring attributes are untouched');
    }

    public function testAudioVideoSourceAndPosterAllRewrite(): void
    {
        $html = '<audio src="/uploads/protected/studio/talk.mp3"></audio>'
            . '<video poster="/uploads/protected/studio/poster.jpg" src="/uploads/protected/studio/talk.mp3"></video>'
            . '<video><source src="/uploads/protected/studio/talk.webm" type="video/webm"></video>';
        $out = (string) RenderRewrite::rewrite($html, $this->config());

        $this->assertStringNotContainsString('/uploads/protected/', $out, 'every media reference in scope rewrites');
        $this->assertGreaterThanOrEqual(4, substr_count($out, 'media.php?'), 'audio, poster, video src, source src');
        $this->assertStringContainsString('type="video/webm"', $out, 'non-src attributes survive');
    }

    public function testReferencesOutsideTheConfiguredDirsStay(): void
    {
        // Criterion 2's "iff": under the protected root but NOT under a
        // configured entry stays byte-identical — the rewrite signs the
        // configured scope, not the whole root.
        $html = '<img src="/uploads/protected/gallery/x.png"><img src="/uploads/protected/studio/book.png">';
        $out = (string) RenderRewrite::rewrite($html, $this->config());

        $this->assertStringContainsString('src="/uploads/protected/gallery/x.png"', $out, 'out-of-scope stays');
        $this->assertStringContainsString('media.php?f=studio%2Fbook.png', $out, 'in-scope rewrites');
    }

    public function testPublicAndExternalReferencesAreUntouched(): void
    {
        $html = '<img src="/uploads/public/cat.png">'
            . '<img src="https://cdn.example.com/x.png">'
            . '<img src="//cdn.example.com/y.png">'
            . '<img src="data:image/png;base64,AAAA">'
            . '<a href="/uploads/protected/studio/book.png">a protected path as a LINK is a reference too</a>';
        // The media elements above carry no protected src — the rewrite is a
        // no-op and answers null (byte-identical by contract).
        $this->assertNull(RenderRewrite::rewrite($html, $this->config()));
    }

    public function testAMixedPageKeepsEverythingButTheProtectedReferenceByteIdentical(): void
    {
        $html = '<p>Hi</p><img src="/uploads/public/cat.png" alt="Cat">'
            . '<img src="/uploads/protected/studio/book.png" alt="Book">';
        $out = (string) RenderRewrite::rewrite($html, $this->config());

        $this->assertStringContainsString('<p>Hi</p>', $out);
        $this->assertStringContainsString('src="/uploads/public/cat.png" alt="Cat"', $out, 'the public reference is byte-identical');
        $this->assertStringNotContainsString('/uploads/protected/studio/book.png', $out);
        $this->assertStringContainsString('alt="Book"', $out);
    }

    public function testAProtectedPathAsTextIsNeverMangled(): void
    {
        // The DOM walk's whole point: a protected path appearing as TEXT is
        // not a reference and stays verbatim — string-replace would mangle it.
        $html = '<p>The path /uploads/protected/studio/book.png is text, not a reference.</p>'
            . '<img src="/uploads/protected/studio/book.png">';
        $out = (string) RenderRewrite::rewrite($html, $this->config());
        $this->assertStringContainsString('/uploads/protected/studio/book.png is text', $out);
    }

    public function testTextContentSurvivesTheRoundTripByteIdentical(): void
    {
        $html = '<div class="essay"><h1>Hällo — 日本語 🎉</h1><p>Text mit &amp;entity und &lt;tag&gt;.</p>'
            . '<img src="/uploads/protected/studio/book.png"></div>';
        $out = (string) RenderRewrite::rewrite($html, $this->config());
        $this->assertStringContainsString('<h1>Hällo — 日本語 🎉</h1>', $out, 'UTF-8 survives the DOM round-trip');
        $this->assertStringContainsString('<p>Text mit &amp;entity und &lt;tag&gt;.</p>', $out, 'entities survive the round-trip');
    }

    // ── 3. fresh signatures + idempotence (criterion 3) ─────────────────────

    public function testTwoRendersProduceValidURLs(): void
    {
        $html = '<img src="/uploads/protected/studio/book.png">';
        $cfg = $this->config();

        $first = $this->signedQuery((string) RenderRewrite::rewrite($html, $cfg));
        $second = $this->signedQuery((string) RenderRewrite::rewrite($html, $cfg));

        foreach ([$first, $second] as $query) {
            $this->assertSame(
                TokenService::VALID,
                TokenService::verify((string) $query['f'], (string) $query['e'], (string) $query['s']),
                'every render mints a valid URL (identical within the same second — valid, not necessarily distinct)'
            );
        }
    }

    public function testTheSecondPassIsByteIdentical(): void
    {
        // Idempotence, pinned: an already-signed URL is not a portable
        // reference — the second pass finds nothing to change and answers
        // null, and in the filter chain null means "keep the value": the
        // effective output is byte-identical.
        $html = '<img src="/uploads/protected/studio/book.png"><img src="/uploads/public/cat.png">';
        $once = RenderRewrite::rewrite($html, $this->config());
        $twice = RenderRewrite::rewrite((string) $once, $this->config());
        $this->assertSame($once, $twice ?? $once, 'the filter is idempotent in the chain');
    }

    // ── inertness + failure modes (criteria 4 + 5) ──────────────────────────

    public function testNoProtectedDirsConfiguredIsInert(): void
    {
        $html = '<img src="/uploads/protected/studio/book.png">';
        $this->assertNull(
            RenderRewrite::rewrite($html, $this->config(['protected_dirs' => []])),
            'a fresh install protects nothing until told — and rewrites nothing'
        );
    }

    public function testSignFailureLeavesTheOriginal(): void
    {
        // Criterion 4's "the original stays" case: when the signature cannot
        // be minted (here: a TTL below the floor), the reference stays as it
        // is — no half URL, no render exception.
        $html = '<img src="/uploads/protected/studio/book.png">';
        $this->assertNull(
            RenderRewrite::rewrite($html, $this->config(['link_ttl' => 5])),
            'sign() refused — the original stays'
        );
    }

    public function testNeverThrowsOnMalformedInput(): void
    {
        $shapes = [
            '',
            ' ',
            '<img',
            '<img src>',
            '<img src="">',
            '<<<>>>',
            '<img src="/uploads/protected/studio/book.png"',
            str_repeat('<img src="/uploads/protected/studio/a.png">', 50),
            '<!-- comment -->',
            '<p>unclosed <div>tags',
        ];
        foreach ($shapes as $html) {
            $out = RenderRewrite::rewrite($html, $this->config());
            $this->assertTrue($out === null || is_string($out), 'a malformed page never throws, it answers null or HTML');
        }
    }

    // ── the scope vocabulary (criterion 2) ──────────────────────────────────

    public function testScopeMatchHasABoundary(): void
    {
        $dirs = ['protected/studio'];
        $this->assertTrue(RenderRewrite::matchesScope('protected/studio/x.png', $dirs));
        $this->assertTrue(RenderRewrite::matchesScope('protected/studio', $dirs));
        $this->assertTrue(RenderRewrite::matchesScope('protected/studio/a/b.png', $dirs));
        $this->assertFalse(RenderRewrite::matchesScope('protected/studiox/y.png', $dirs), 'a prefix is not a directory');
        $this->assertFalse(RenderRewrite::matchesScope('protected/gallery/x.png', $dirs));
        $this->assertFalse(RenderRewrite::matchesScope('protected/x.png', $dirs));

        // The whole root is an entry too.
        $this->assertTrue(RenderRewrite::matchesScope('protected/anything/x.png', ['protected']));
    }

    public function testNormalizeRefShapes(): void
    {
        $this->assertSame('protected/studio/book.png', RenderRewrite::normalizeRef('/uploads/protected/studio/book.png'));

        // The FileUrls lesson: stored references are portable (root-absolute
        // /uploads/...), but panel-inserted URLs can carry the install base —
        // strip exactly THAT base, never anything else.
        $this->assertSame(
            'protected/studio/book.png',
            RenderRewrite::normalizeRef('/base/uploads/protected/studio/book.png', '/base')
        );
        $this->assertNull(
            RenderRewrite::normalizeRef('/base/uploads/x.png', '/other'),
            'a base that is not THE base does not strip'
        );

        // Everything else never matches — byte-identical by contract.
        $this->assertNull(RenderRewrite::normalizeRef('https://example.com/uploads/x.png'));
        $this->assertNull(RenderRewrite::normalizeRef('//example.com/uploads/x.png'));
        $this->assertNull(RenderRewrite::normalizeRef('data:image/png;base64,x'));
        $this->assertNull(RenderRewrite::normalizeRef('mailto:x@y.z'));
        $this->assertNull(RenderRewrite::normalizeRef('uploads/protected/x.png'), 'only the portable root-absolute shape matches');
        $this->assertNull(RenderRewrite::normalizeRef('/content/page.md'));
        $this->assertNull(RenderRewrite::normalizeRef(''));
    }

    // ── the config gate widened by this row ─────────────────────────────────

    public function testConfigGateRefusesDirsTheEndpointCouldNeverServe(): void
    {
        // The gate's round-trip needs the real merge — the test override
        // short-circuits config() and would mask the write.
        TokenService::useConfigForTests(null);

        $bad = TokenService::updateConfig(['protected_dirs' => ['family']]);
        $this->assertFalse($bad['ok'], 'an entry outside the protected root is refused — the door could never serve it');

        $bad = TokenService::updateConfig(['protected_dirs' => ['protected/../secret']]);
        $this->assertFalse($bad['ok'], 'traversal entries are refused');

        $bad = TokenService::updateConfig(['protected_dirs' => ['/uploads/protected']]);
        $this->assertFalse($bad['ok'], 'a leading slash is not the portable shape');

        $ok = TokenService::updateConfig(['protected_dirs' => ['protected', 'protected/studio/']]);
        $this->assertTrue($ok['ok'], implode(',', $ok['errors'] ?? []));
        $this->assertSame(
            ['protected', 'protected/studio'],
            TokenService::config()['protected_dirs'],
            'a trailing slash normalizes away'
        );
    }

    // ── the manifest seam ────────────────────────────────────────────────────

    public function testTheHookClosureRewritesThroughTheManifestSeam(): void
    {
        $hook = require $this->extDir . '/hooks/page-html.php';
        $this->assertIsCallable($hook, 'the hook file returns one closure (the img-alt pattern)');

        $html = '<img src="/uploads/protected/studio/book.png" alt="B"><img src="/uploads/public/cat.png">';
        $out = $hook($html, ['status' => 200]);
        $this->assertNotNull($out, 'the closure rewrites under the test config override');
        $this->assertStringContainsString('media.php?f=', (string) $out);
        $this->assertStringContainsString('src="/uploads/public/cat.png"', (string) $out);
    }

    public function testTheManifestDeclaresThePageHtmlHook(): void
    {
        $manifest = json_decode((string) file_get_contents($this->extDir . '/extension.json'), true);
        $this->assertIsArray($manifest);
        $this->assertSame('hooks/page-html.php', $manifest['hooks']['page.html'] ?? '', 'page.html is the registered seam');
        $this->assertFileExists($this->extDir . '/hooks/page-html.php');
    }
}
