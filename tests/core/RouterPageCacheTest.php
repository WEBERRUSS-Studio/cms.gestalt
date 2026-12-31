<?php

declare(strict_types=1);

namespace gestalt\tests\core;

use gestalt\DesignPreview;
use gestalt\Etag;
use gestalt\Headers;
use gestalt\Preview;
use gestalt\Request;
use gestalt\Response;
use gestalt\Router;
use gestalt\tests\TestCase;

// The trait's worktree copy, declared before any class compiles against it —
// an autoloaded (vendor-side) declaration would collide with this file's
// require (the worktree boot's autoload trap, the DiscoveryRoutesTest pattern).
require_once __DIR__ . '/../PreviewKeyHygiene.php';

/**
 * QUALITY-76 — the HTML cache posture, with the nonce correction.
 *
 * The router has two explicit modes:
 *  - without a request nonce, an anonymous page can use the short shared-cache
 *    TTL and a content-identity ETag; revalidation answers 304 without rendering;
 *  - with a request nonce, the answer stays no-store and has no shared-cache
 *    validator, even when the client supplies an old ETag.
 *
 * The shipped frontend entry uses the app posture because its templates and
 * activated extensions ship inline scripts. The cacheable branch remains
 * available only to an explicitly inline-free renderer. Error answers stay
 * no-store in either mode.
 */
final class RouterPageCacheTest extends TestCase
{
    use \gestalt\tests\PreviewKeyHygiene;

    private string $run = '';
    private string $slug = '';
    private string $pageDir = '';
    private string $templateFile = '';

    protected function setUp(): void
    {
        parent::setUp();
        Headers::reset();

        $this->protectPreviewKey();

        $this->run = substr(md5(uniqid('', true)), 0, 8);
        $this->slug = 'q76-' . $this->run;

        $this->pageDir = CONTENT_DIR . '/99.' . $this->slug;
        mkdir($this->pageDir, 0777, true);
        $this->writePage('Page body ' . $this->run . "\n");

        $this->templateFile = SITE_TEMPLATES_DIR . '/' . $this->slug . '.php';
        // The fixture renders the page's content body — the edit leg pins
        // that a content edit reaches the rendered answer.
        file_put_contents(
            $this->templateFile,
            '<html><body><?= "Q76-RENDERED-' . $this->run . '" ?><?= $page->content("content") ?></body></html>'
        );

        if (function_exists('cache')) {
            cache()->flush();
        }
    }

    protected function tearDown(): void
    {
        DesignPreview::end();

        foreach ([$this->pageDir] as $dir) {
            if (is_dir($dir)) {
                foreach (glob($dir . '/*') ?: [] as $file) {
                    if (is_file($file)) {
                        unlink($file);
                    }
                }
                rmdir($dir);
            }
        }
        if (is_file($this->templateFile)) {
            unlink($this->templateFile);
        }

        $this->restorePreviewKey();
        Headers::reset();

        if (function_exists('cache')) {
            cache()->flush();
        }
        parent::tearDown();
    }

    // ── the cacheable page ──────────────────────────────────────────────────

    public function testAnAnonymousPageResponseIsCacheableWithAValidator(): void
    {
        $response = $this->dispatchGet('/' . $this->slug);

        $this->assertSame(200, $response->status());
        $this->assertStringContainsString('Q76-RENDERED-' . $this->run, $response->body());

        $cacheControl = $this->header($response, 'Cache-Control');
        $this->assertNotSame('', $cacheControl, 'the page answer carries a cache posture');
        $this->assertStringNotContainsString('no-store', $cacheControl,
            'the row\'s pin: anonymous page HTML answers without no-store');
        $this->assertStringContainsString('public', $cacheControl);
        $this->assertStringContainsString('s-maxage=60', $cacheControl,
           'the shared-cache TTL is the named starting posture');
        $this->assertStringContainsString('must-revalidate', $cacheControl,
            'browsers revalidate — the validator makes revalidation correct');
        $this->assertStringContainsString('max-age=0', $cacheControl,
            'private caches revalidate every time; the 304 is the cheap half');

        $this->assertNotSame('', $this->header($response, 'ETag'),
            'the content-identity validator rides the answer');
    }

    public function testANonceAnswerIsNotSharedCacheable(): void
    {
        $cacheable = $this->dispatchGet('/' . $this->slug);
        $etag = $this->header($cacheable, 'ETag');
        $this->assertNotSame('', $etag);

        Headers::security();
        $_SERVER['HTTP_IF_NONE_MATCH'] = $etag;
        try {
            $response = $this->dispatchGet('/' . $this->slug);
        } finally {
            unset($_SERVER['HTTP_IF_NONE_MATCH']);
        }

        $this->assertSame(200, $response->status(),
            'a nonce answer must not answer a shared-cache revalidation with 304');
        $cacheControl = $this->header($response, 'Cache-Control');
        $this->assertStringContainsString('no-store', $cacheControl,
            'a response with a request nonce must never enter a shared cache');
        $this->assertStringNotContainsString('s-maxage', $cacheControl);
        $this->assertSame('', $this->header($response, 'ETag'),
            'a nonce answer has no shared-cache validator');
    }

    // ── revalidation ────────────────────────────────────────────────────────

    public function testRevalidationWithTheValidatorAnswers304WithoutRendering(): void
    {
        $first = $this->dispatchGet('/' . $this->slug);
        $etag = $this->header($first, 'ETag');
        $this->assertNotSame('', $etag);

        $_SERVER['HTTP_IF_NONE_MATCH'] = $etag;
        try {
            $second = $this->dispatchGet('/' . $this->slug);
        } finally {
            unset($_SERVER['HTTP_IF_NONE_MATCH']);
        }

        $this->assertSame(304, $second->status(),
            'the client\'s copy validates — the server answers without a body');
        $this->assertSame('', $second->body());
        $this->assertStringContainsString('must-revalidate', $this->header($second, 'Cache-Control'),
            'the 304 carries the same freshness posture as the 200');
    }

    public function testAContentEditInvalidatesTheValidator(): void
    {
        // The edit leg pins the validator at its own seam: the fixture's
        // template renders once per process (require_once — the house's
        // render shape), so the self-healing proof is the validator itself.
        // A content edit changes the hash (QUALITY-58's validator — the hash
        // of the file's bytes); a stale If-None-Match then never validates,
        // and the next answer is 200 with the fresh body (the QUALITY-73
        // lesson at the HTTP layer).
        $router = new Router(Request::create());
        $method = new \ReflectionMethod($router, 'pageCacheEtag');

        $etagBefore = (string) $method->invoke($router, $this->pageDir, $this->slug);

        $this->writePage('Page body ' . $this->run . ' — EDITED' . "\n");

        $etagAfter = (string) $method->invoke($router, $this->pageDir, $this->slug);

        $this->assertNotSame($etagBefore, $etagAfter,
            'a content edit must move the validator — staleness is self-healing');
        $this->assertFalse(Etag::validate($etagBefore, $etagAfter),
            'a stale If-None-Match must never validate against the new validator');
    }

    // ── the error answer keeps no-store ─────────────────────────────────────

    public function testTheErrorAnswerKeepsTheNoStorePosture(): void
    {
        $response = $this->dispatchGet('/zz-q76-no-such-page-' . $this->run);

        $this->assertSame(404, $response->status());
        $this->assertStringContainsString('no-store', $this->header($response, 'Cache-Control'),
            'a 404 is not the page the cache earns — the decision names it');
    }

    public function testAnAnswerWithoutItsOwnPostureTakesTheNoStoreFloor(): void
    {
       // The catch-all door : the frontend entry emits no
        // floor, so every answer that declares no Cache-Control of its own —
        // the discovery answers are the cheapest pin of that class — takes
        // the no-store floor at the dispatch boundary. No frontend answer
        // is silent about caching.
        $response = $this->dispatchGet('/robots.txt');

        $this->assertSame(200, $response->status());
        $this->assertStringContainsString('no-store', $this->header($response, 'Cache-Control'),
            'the catch-all floor covers every answer without its own posture');
    }

    // ── the preview goes around the cache ───────────────────────────────────

    public function testThePreviewAnswerGoesAroundThePageCache(): void
    {
       // DES-07's sentence at the HTTP layer : a previewed
        // variant never enters a shared cache — the preview answer carries
        // the no-store floor and no validator; the live answer carries the
        // cache posture once the preview ends. The token rides the request's
        // own door: dispatch reads the parameter itself (a direct
        // DesignPreview::begin would be reset by the dispatch).
        $preview = $this->dispatchGet('/' . $this->slug, [
            'design_preview' => Preview::designToken('default-design'),
        ]);

        $this->assertSame(200, $preview->status());
        $this->assertStringContainsString('no-store', $this->header($preview, 'Cache-Control'),
            'the preview answer never enters a shared cache');
        $this->assertSame('', $this->header($preview, 'ETag'),
            'and carries no validator — a variant\'s markup has no place in a shared cache');

        $live = $this->dispatchGet('/' . $this->slug);

        $this->assertSame(200, $live->status());
        $this->assertStringContainsString('s-maxage=60', $this->header($live, 'Cache-Control'),
            'the live answer carries the cache posture');
        $this->assertNotSame('', $this->header($live, 'ETag'));
    }

    // ── helpers ─────────────────────────────────────────────────────────────

    private function writePage(string $body): void
    {
        // The declared name wins the resolution chain (DES-06's design slot
        // ships a default.php that would otherwise answer the slug
        // convention) — the fixture pins the template it renders.
        file_put_contents(
            $this->pageDir . '/index.md',
            "---\ntitle: Q76 page\nslug: {$this->slug}\ntemplate: {$this->slug}\n---\n" . $body
        );
    }

    private function dispatchGet(string $path, array $get = []): Response
    {
        $_GET = $get;
        $_SERVER['REQUEST_URI'] = $path;
        $_SERVER['PHP_SELF'] = '/index.php';
        $_SERVER['SCRIPT_NAME'] = '/index.php';
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['HTTP_HOST'] = 'localhost';

        try {
            (new \ReflectionProperty(Request::class, 'instance'))->setValue(null, null);

            return (new Router())->dispatch();
        } finally {
            $_GET = [];
            unset($_SERVER['REQUEST_URI'], $_SERVER['PHP_SELF'], $_SERVER['SCRIPT_NAME'],
                $_SERVER['REQUEST_METHOD'], $_SERVER['HTTP_HOST']);
            DesignPreview::end();
            (new \ReflectionProperty(Request::class, 'instance'))->setValue(null, null);
        }
    }

    /** Header lookup, case-insensitive — header names are, by contract. */
    private function header(Response $response, string $name): string
    {
        foreach ($response->getHeaders() as $key => $value) {
            if (strcasecmp($key, $name) === 0) {
                return (string) $value;
            }
        }

        return '';
    }
}
