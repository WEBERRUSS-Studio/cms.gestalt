<?php

declare(strict_types=1);

namespace gestalt\tests\extensions\protectedmedia;

use PHPUnit\Framework\TestCase;
use ProtectedMedia\MediaEndpoint;
use ProtectedMedia\TokenService;

require_once __DIR__ . '/../../../extensions/protected-media/lib/bootstrap.php';
require_once __DIR__ . '/../../../extensions/protected-media/lib/media-endpoint.php';
require_once __DIR__ . '/../../../core/files/file-service.php';
require_once __DIR__ . '/../../../core/utils/path-validator.php';
require_once __DIR__ . '/MediaEndpointTest.php';

/**
 * extensions/protected-media — the bypass battery (MEDIA-08).
 *
 * The plan § 5 shapes, one named test each: each shape is a named test before
 * it is a claim (the house Iron Loop). Plus the wire-wiring pin the live
 * battery caught (2026-12-12): the endpoint's require set must carry the
 * audit-log dependency by itself. This file is the unit/integration
 * layer — the decision surface the wire must not diverge from. The live
 * layer (a running server answering on the wire — Apache on the dev host,
 * the main checkout AND the worktree route, and an nginx container for the
 * config layer) is recorded in the ops row with its dates and route shapes.
 *
 * Isolation (house rule): every fixture lands in a scratch tree — a test
 * never writes into the live tree.
 */
final class BypassBatteryTest extends TestCase
{
    private const NOW = 1000000;

    /** @var string */
    private $dir = '';

    /** @var string */
    private $root = '';

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/pm-bypass-' . bin2hex(random_bytes(6));
        mkdir($this->dir . '/uploads/protected/studio', 0775, true);
        file_put_contents($this->dir . '/uploads/protected/studio/book.png', $this->imageFixture());
        file_put_contents($this->dir . '/uploads/protected/studio/tale.mp3', $this->audioFixture());
        file_put_contents($this->dir . '/uploads/protected/studio/tale.mp4', $this->videoFixture());
        mkdir($this->dir . '/runtime', 0775, true);
        $this->root = $this->dir . '/uploads/protected';

        TokenService::reset();
        TokenService::boot(dirname(__DIR__, 3) . '/extensions/protected-media');
        TokenService::useRuntimeDirForTests($this->dir . '/runtime');
        // The render-rewrite hook reads the config (shape 7); the decision
        // surface takes its facts as arguments, so this is inert for shapes
        // 2–5.
        TokenService::useConfigForTests([
            'protected_dirs' => ['protected/studio'],
            'auth_mode' => TokenService::MODE_SIGNED,
            'link_ttl' => 3600,
            'audience_ttl_max' => 604800,
        ]);
    }

    protected function tearDown(): void
    {
        TokenService::useConfigForTests(null);
        TokenService::useRuntimeDirForTests(null);
        TokenService::reset();
        $this->rrmdir($this->dir);
    }

    // ── Fixtures ──────────────────────────────────────────────────────────

    /**
     * 1 KiB with position-based known bytes: byte i = A + (i % 26) — a slice
     * at any offset is distinguishable from the whole file.
     */
    private function imageFixture(): string
    {
        $bytes = '';
        for ($i = 0; $i < 1020; $i++) {
            $bytes .= chr(65 + ($i % 26));
        }

        return $bytes;
    }

    /**
     * 2 KiB audio fixture — a different byte pattern, so a slice of the audio
     * can never be mistaken for the image's.
     */
    private function audioFixture(): string
    {
        $bytes = '';
        for ($i = 0; $i < 2048; $i++) {
            $bytes .= chr(0x40 + ($i % 32));
        }

        return $bytes;
    }

    /**
     * 4 KiB video fixture — a third pattern for the same reason.
     */
    private function videoFixture(): string
    {
        $bytes = '';
        for ($i = 0; $i < 4096; $i++) {
            $bytes .= chr(0x60 + ($i % 20));
        }

        return $bytes;
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function facts(array $overrides = []): array
    {
        return array_merge([
            'activated' => true,
            'gateAuthed' => false,
            'authMode' => TokenService::MODE_SIGNED,
            'protectedRoot' => $this->root,
            'now' => self::NOW,
        ], $overrides);
    }

    /**
     * @return array{query: array<string, string>, facts: array<string, mixed>}
     */
    private function signedRequest(string $path = 'studio/book.png', int $ttl = 3600): array
    {
        $pair = TokenService::sign($path, $ttl, self::NOW);
        $this->assertNotNull($pair, 'the fixture signs under the test config');

        return [
            'query' => ['f' => $path, 'e' => (string) $pair['e'], 's' => (string) $pair['s']],
            'facts' => $this->facts(),
        ];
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

    private function flipChar(string $hex): string
    {
        $flip = $hex[0] === 'a' ? 'b' : 'a';

        return $flip . substr($hex, 1);
    }

    // ── Wire wiring — caught by the live battery (2026-12-12) ─────────────

    public function testTheWireRequireSetCarriesTheLogPathDependency(): void
    {
        // Measured fact from the live battery: media.php's require set lacked
        // core/helpers.php, so every decision's logDecision() — which runs
        // BEFORE serve() — fataled on site_config_file() over the wire: the
        // signed body never served and every refusal carried the error HTML
        // instead of its empty body. The unit battery drives decide()/serve()
        // directly under tests/bootstrap.php (helpers preloaded) and never
        // saw it.
        //
        // The pin replays media.php's OWN require_once statements in a fresh
        // process — no test bootstrap, no preloaded helpers — and asks the
        // exact question the wire asked.
        $source = (string) file_get_contents(dirname(__DIR__, 3) . '/extensions/protected-media/media.php');
        // Top-level requires only (column 0): the wire contract is what the
        // endpoint loads unconditionally. The conditional password-bootstrap
        // require inside the run() is a runtime decision, guarded by is_file.
        preg_match_all('/^require_once\s+(.+?);\s*$/m', $source, $matches);
        $requires = $matches[1] ?? [];
        $this->assertNotEmpty($requires, 'media.php carries require_once statements to replay');

        $extDir = var_export(dirname(__DIR__, 3) . '/extensions/protected-media', true);
        $code = 'define("BASE_PATH", ' . var_export(BASE_PATH, true) . ");\n";
        foreach ($requires as $require) {
            $code .= 'require_once ' . str_replace('__DIR__', $extDir, $require) . ";\n";
        }
        $code .= "echo function_exists('site_config_file') ? 'WIRE-OK' : 'WIRE-MISSING';\n";

        $out = (string) shell_exec('php -r ' . escapeshellarg($code) . ' 2>&1');
        $this->assertStringNotContainsString('Fatal', $out, 'the replay must not fatal');
        $this->assertStringContainsString('WIRE-OK', $out, 'the wire require set defines the log path dependency');
    }

    // ── Shape 1 — direct storage URL, refused by server config ───────────

    public function testShape1TheDirectStorageUrlIsDeniedByTheShippedConfigs(): void
    {
        // The two shipped configs carry the deny (MEDIA-02); the probe list
        // is single-sourced and carries the planted original AND derivative
        // shapes (the file shape is the finding — a nonexistent path answers
        // 404 either way).
        $htaccess = (string) file_get_contents(BASE_PATH . '/.htaccess');
        $this->assertStringContainsString('uploads/protected/', $htaccess, 'the Apache config denies the protected tree');

        $nginx = (string) file_get_contents(BASE_PATH . '/nginx.conf');
        $this->assertStringContainsString('location ^~ /uploads/protected/', $nginx, 'the nginx config denies the protected tree');

        $probe = (string) file_get_contents(BASE_PATH . '/bin/check-public-paths.sh');
        $this->assertStringContainsString('"/uploads/protected/probe/probe.png"', $probe, 'the probe list carries the original shape');
        $this->assertStringContainsString('"/uploads/protected/probe/.variants/probe.png"', $probe, 'the probe list carries the derivative shape');
    }

    // ── Shape 2 — endpoint without signature; expired signature ──────────

    public function testShape2UnsignedIs403AndExpiredIs410BothCarryTheHeaderSet(): void
    {
        $decision = MediaEndpoint::decide(['f' => 'studio/book.png'], [], $this->facts());
        $this->assertSame(403, $decision['status'], 'the door refuses an unsigned request');
        $headers = MediaEndpoint::headers($decision);
        $this->assertSame('noindex, nosnippet, noarchive, noimageindex', $headers['X-Robots-Tag'] ?? '');
        $this->assertArrayHasKey('Cache-Control', $headers);
        $this->assertArrayHasKey('X-Content-Type-Options', $headers);
        $this->assertArrayHasKey('Cross-Origin-Resource-Policy', $headers);

        // The de-indexing signal is reserved for well-formed expired
        // signatures (verify()'s order pins that): signed at NOW with a 60 s
        // TTL, one second past expiry.
        $pair = TokenService::sign('studio/book.png', 60, self::NOW);
        $this->assertNotNull($pair);
        $decision = MediaEndpoint::decide(
            ['f' => 'studio/book.png', 'e' => (string) $pair['e'], 's' => (string) $pair['s']],
            [],
            $this->facts(['now' => self::NOW + 61])
        );
        $this->assertSame(410, $decision['status']);
        $headers = MediaEndpoint::headers($decision);
        $this->assertSame('noindex, nosnippet, noarchive, noimageindex', $headers['X-Robots-Tag'] ?? '', 'a denial carries the header set too');
    }

    // ── Shape 3 — tampered path / signature / expiry ─────────────────────

    public function testShape3TamperedPathSignatureAndExpiryAreAll403(): void
    {
        $pair = TokenService::sign('studio/book.png', 3600, self::NOW);
        $this->assertNotNull($pair);
        $base = ['f' => 'studio/book.png', 'e' => (string) $pair['e'], 's' => (string) $pair['s']];

        // The signature binds path to expiry — every path shape below is
        // refused, whatever the signature says.
        $tampered = [
            '../uploads/protected/studio/book.png',
            '%2e%2e%2fuploads%2fprotected%2fstudio%2fbook.png',
            "studio/book.png\0.php",
            'Studio/book.png',
            'studio/book.PNG',
        ];
        foreach ($tampered as $path) {
            $query = $base;
            $query['f'] = $path;
            $decision = MediaEndpoint::decide($query, [], $this->facts());
            $this->assertSame(403, $decision['status'], 'refused: ' . str_replace("\0", '\0', $path));
        }

        // A flipped signature character.
        $query = $base;
        $query['s'] = $this->flipChar((string) $pair['s']);
        $this->assertSame(403, MediaEndpoint::decide($query, [], $this->facts())['status']);

        // A tampered expiry — the signature no longer matches the token.
        $query = $base;
        $query['e'] = (string) ((int) $pair['e'] + 1);
        $this->assertSame(403, MediaEndpoint::decide($query, [], $this->facts())['status']);
    }

    // ── Shape 4 — crawler simulation ─────────────────────────────────────

    public function testShape4CrawlerWithoutSignatureIsDeniedWithSignatureServesWithTheFullSet(): void
    {
        // No cookie, no signature — the crawler's only two shapes.
        $decision = MediaEndpoint::decide([], [], $this->facts());
        $this->assertSame(400, $decision['status'], 'no path at all is refused');

        $decision = MediaEndpoint::decide(['f' => 'studio/book.png'], [], $this->facts());
        $this->assertSame(403, $decision['status'], 'a path without a signature is refused');
        MediaEndpointTest::assertFullHeaderSet(MediaEndpoint::headers($decision));

        // With a valid signature the file serves — and carries the full
        // no-index header set on the success side too.
        $request = $this->signedRequest();
        $decision = MediaEndpoint::decide($request['query'], [], $request['facts']);
        $this->assertSame(200, $decision['status']);
        $headers = MediaEndpoint::headers($decision, 'image/png');
        MediaEndpointTest::assertFullHeaderSet($headers);
        $this->assertSame('image/png', $headers['Content-Type'] ?? '');
        $this->assertSame('1020', (string) ($headers['Content-Length'] ?? ''));
        $this->assertSame('private, no-store', $headers['Cache-Control'] ?? '', 'a signed success is never cacheable publicly');

        $out = fopen('php://memory', 'r+');
        $sent = MediaEndpoint::serve($this->root . '/studio/book.png', null, $out);
        rewind($out);
        $this->assertSame(1020, $sent);
        $this->assertSame($this->imageFixture(), stream_get_contents($out), 'the served bytes are the stored bytes');
    }

    // ── Shape 5 — Range on audio/video ───────────────────────────────────

    public function testShape5RangeSlicesServeCorrectBytesOnAudioAndVideo(): void
    {
        // Audio: a slice serves exactly the fixture's slice.
        $request = $this->signedRequest('studio/tale.mp3');
        $decision = MediaEndpoint::decide($request['query'], ['HTTP_RANGE' => 'bytes=100-199'], $request['facts']);
        $this->assertSame(206, $decision['status']);
        $this->assertSame(['start' => 100, 'end' => 199], $decision['range']);

        $out = fopen('php://memory', 'r+');
        $sent = MediaEndpoint::serve($this->root . '/studio/tale.mp3', $decision['range'], $out);
        rewind($out);
        $this->assertSame(100, $sent);
        $this->assertSame(substr($this->audioFixture(), 100, 100), stream_get_contents($out));

        // Video: suffix range, open-ended range and the clamp.
        $request = $this->signedRequest('studio/tale.mp4');
        $decision = MediaEndpoint::decide($request['query'], ['HTTP_RANGE' => 'bytes=-50'], $request['facts']);
        $this->assertSame(206, $decision['status']);
        $this->assertSame(['start' => 4046, 'end' => 4095], $decision['range']);

        $decision = MediaEndpoint::decide($request['query'], ['HTTP_RANGE' => 'bytes=4000-'], $request['facts']);
        $this->assertSame(['start' => 4000, 'end' => 4095], $decision['range']);

        $decision = MediaEndpoint::decide($request['query'], ['HTTP_RANGE' => 'bytes=0-99999'], $request['facts']);
        $this->assertSame(206, $decision['status'], 'an over-long range clamps, it is not unsatisfiable');
        $this->assertSame(['start' => 0, 'end' => 4095], $decision['range']);

        // Malformed and multi-range are ignored (the full 200 answers);
        // unsatisfiable answers 416 — pinned either way, per RFC 9110.
        $decision = MediaEndpoint::decide($request['query'], ['HTTP_RANGE' => 'bytes=abc'], $request['facts']);
        $this->assertSame(200, $decision['status'], 'a malformed range is ignored');
        $this->assertArrayNotHasKey('range', $decision);

        $decision = MediaEndpoint::decide($request['query'], ['HTTP_RANGE' => 'bytes=0-10,20-30'], $request['facts']);
        $this->assertSame(200, $decision['status'], 'a multi-range is ignored');

        $decision = MediaEndpoint::decide($request['query'], ['HTTP_RANGE' => 'bytes=5000-6000'], $request['facts']);
        $this->assertSame(416, $decision['status']);
        $this->assertSame('bytes */4096', MediaEndpoint::headers($decision, 'video/mp4')['Content-Range'] ?? '');
    }

    // ── Shape 6 — the panel read path is untouched ───────────────────────

    public function testShape6ThePanelReadPathIsUntouchedByTheProtection(): void
    {
        // The panel's authenticated browsing path still reaches a protected
        // scope's files (FileService::list, inside-root checked) — the
        // media browser lists protected/<scope> subdirs.
        $listing = \gestalt\FileService::list($this->dir . '/uploads', 'protected/studio', '');
        $this->assertSame(200, $listing['status'], 'the panel browse path reaches the protected scope');
        $names = array_column($listing['body']['data']['files'] ?? [], 'filename');
        $this->assertContains('book.png', $names);
        $this->assertContains('tale.mp3', $names);

        // The thumbnail endpoint stays flat-only — the measured MEDIA-06 gap,
        // kept honest: no silent widening, and the flat shape still works.
        $check = \gestalt\PathValidator::validateFilename('protected/studio/book.png');
        $this->assertFalse($check['valid'], 'a subpath is not a flat filename');
        $check = \gestalt\PathValidator::validateFilename('book.png');
        $this->assertTrue($check['valid'], 'the flat shape still works');

        // The endpoint's own door never consults the panel session for an
        // unsigned request — the two paths stay separate (the gate authed
        // fact is the config's, not a cookie's).
        $decision = MediaEndpoint::decide(['f' => 'studio/book.png'], [], $this->facts(['gateAuthed' => false]));
        $this->assertSame(403, $decision['status']);
    }

    // ── Shape 7 — public files render byte-identical ─────────────────────

    public function testShape7PublicMediaReferencesRenderByteIdentical(): void
    {
        $hook = require dirname(__DIR__, 3) . '/extensions/protected-media/hooks/page-html.php';
        $this->assertIsCallable($hook);

        $html = '<img src="/uploads/public/cat.png" alt="C">'
            . '<img src="/uploads/protected/studio/book.png" alt="B">'
            . '<p>A public mention: /uploads/public/cat.png stays.</p>';
        $out = (string) $hook($html, ['status' => 200]);

        // The public reference survives byte-identical — no signature, no
        // mangling; the protected one becomes a signed endpoint URL.
        $this->assertStringContainsString('src="/uploads/public/cat.png"', $out);
        $this->assertStringContainsString('/uploads/public/cat.png stays.', $out);
        $this->assertStringContainsString('media.php?f=', $out);
        $this->assertStringNotContainsString('public/cat.png?f=', $out, 'a public reference never gains a signature');
    }
}