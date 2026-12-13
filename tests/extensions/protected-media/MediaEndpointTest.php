<?php

declare(strict_types=1);

namespace gestalt\tests\extensions\protectedmedia;

use PHPUnit\Framework\TestCase;
use ProtectedMedia\MediaEndpoint;
use ProtectedMedia\TokenService;

require_once __DIR__ . '/../../../extensions/protected-media/lib/bootstrap.php';
require_once __DIR__ . '/../../../extensions/protected-media/lib/media-endpoint.php';

/**
 * extensions/protected-media/media.php — the decision surface (MEDIA-04).
 *
 * The endpoint is thin HTTP wiring; every decision is a pure method driven
 * here without a request (the password gate's pattern): decide() answers the
 * status + facts, headers() the full contract, serve() the stream. The
 * integration layer (a real php -S answering on the wire) belongs to
 * MEDIA-08's live battery — this file pins the decision surface the wire
 * must not diverge from.
 *
 * Isolation: every fixture (protected root, signing key, settings) lands in
 * a scratch tree — a test never writes into the live tree.
 */
final class MediaEndpointTest extends TestCase
{
    /** @var string */
    private $dir = '';

    /** @var string */
    private $root = '';

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/pm-endpoint-' . bin2hex(random_bytes(6));
        mkdir($this->dir . '/uploads/protected/studio', 0775, true);
        // A small fixture with position-based known bytes: 1 KiB, byte i =
        // A + (i % 26) — a slice at any offset is distinguishable from the
        // whole file (a repeated-block fixture would prove nothing).
        $fixture = '';
        for ($i = 0; $i < 1020; $i++) {
            $fixture .= chr(65 + ($i % 26));
        }
        file_put_contents($this->dir . '/uploads/protected/studio/book.png', $fixture);
        mkdir($this->dir . '/runtime', 0775, true);
        $this->root = $this->dir . '/uploads/protected';

        TokenService::reset();
        TokenService::boot(dirname(__DIR__, 3) . '/extensions/protected-media');
        TokenService::useRuntimeDirForTests($this->dir . '/runtime');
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
     * The facts bag decide() consumes — everything request- or
     * install-specific is injected, so the decision is pure.
     *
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
            'now' => 1000000,
        ], $overrides);
    }

    /**
     * A valid signed decision for the fixture path.
     *
     * @return array{query: array<string, string>, facts: array<string, mixed>}
     */
    private function signedRequest(string $path = 'studio/book.png', int $ttl = 3600, int $now = 1000000): array
    {
        $pair = TokenService::sign($path, $ttl, $now);
        $this->assertNotNull($pair, 'the fixture signs under the test config');

        return [
            'query' => ['f' => $path, 'e' => (string) $pair['e'], 's' => $pair['s']],
            'facts' => $this->facts(['now' => $now]),
        ];
    }

    // ── 1. verification order + the refusal set (criterion 1) ───────────────

    public function testDeactivatedAnswers404WithTheFullHeaderSet(): void
    {
        $request = $this->signedRequest();
        $decision = MediaEndpoint::decide($request['query'], [], $this->facts(['activated' => false]));
        $this->assertSame(404, $decision['status'], 'inert means inert — nothing about the root leaks');
        MediaEndpointTest::assertFullHeaderSet(MediaEndpoint::headers($decision));
    }

    public function testMissingPathAnswers400(): void
    {
        $decision = MediaEndpoint::decide([], [], $this->facts());
        $this->assertSame(400, $decision['status']);
        MediaEndpointTest::assertFullHeaderSet(MediaEndpoint::headers($decision));
    }

    public function testTamperedSignatureAnswers403WithoutDisclosingThePath(): void
    {
        $request = $this->signedRequest();
        $request['query']['s'][3] = $request['query']['s'][3] === 'a' ? 'b' : 'a';
        $decision = MediaEndpoint::decide($request['query'], [], $request['facts']);
        $this->assertSame(403, $decision['status']);
        MediaEndpointTest::assertFullHeaderSet(MediaEndpoint::headers($decision));
        $this->assertArrayNotHasKey('path', $decision, 'a refusal discloses no path');
    }

    public function testWellFormedButExpiredAnswers410(): void
    {
        // Signed at now=1000000 with ttl 60; verified at e == now: expired.
        $request = $this->signedRequest('studio/book.png', 60, 1000000);
        $request['facts']['now'] = 1000060;
        $decision = MediaEndpoint::decide($request['query'], [], $request['facts']);
        $this->assertSame(410, $decision['status'], 'the de-indexing signal');
        MediaEndpointTest::assertFullHeaderSet(MediaEndpoint::headers($decision));
        $this->assertArrayNotHasKey('path', $decision, 'the 410 also discloses no path');
    }

    public function testSignedModeRefusesWithoutASignature(): void
    {
        $decision = MediaEndpoint::decide(['f' => 'studio/book.png'], [], $this->facts());
        $this->assertSame(403, $decision['status'], 'the signature is the door in signed mode');
    }

    public function testSessionModeHonoursTheGateSeam(): void
    {
        $facts = $this->facts(['authMode' => TokenService::MODE_SESSION, 'gateAuthed' => true]);
        $decision = MediaEndpoint::decide(['f' => 'studio/book.png'], [], $facts);
        $this->assertSame(200, $decision['status'], 'a covered session serves without a signature');

        $decision = MediaEndpoint::decide(['f' => 'studio/book.png'], [], $this->facts([
            'authMode' => TokenService::MODE_SESSION,
            'gateAuthed' => false,
        ]));
        $this->assertSame(403, $decision['status'], 'without the gate, session mode denies');

        // A signature does not open the session door.
        $request = $this->signedRequest();
        $decision = MediaEndpoint::decide($request['query'], [], $this->facts([
            'authMode' => TokenService::MODE_SESSION,
            'gateAuthed' => false,
        ]));
        $this->assertSame(403, $decision['status'], 'session mode ignores the signature');
    }

    public function testEitherModeTakesEitherDoor(): void
    {
        $request = $this->signedRequest();
        $facts = $this->facts(['authMode' => TokenService::MODE_EITHER, 'gateAuthed' => false, 'now' => 1000000]);

        // Signature door: valid signature, no gate session.
        $this->assertSame(200, MediaEndpoint::decide($request['query'], [], $facts)['status']);

        // Session door: no signature at all, covered session.
        $facts['gateAuthed'] = true;
        $this->assertSame(200, MediaEndpoint::decide(['f' => 'studio/book.png'], [], $facts)['status']);

        // Tampered signature + covered session: the session door still serves.
        $tampered = $request['query'];
        $tampered['s'][3] = $tampered['s'][3] === 'a' ? 'b' : 'a';
        $this->assertSame(200, MediaEndpoint::decide($tampered, [], $facts)['status']);

        // Well-formed expired + no session: 410 — the de-indexing signal
        // survives in either mode.
        $expired = $this->signedRequest('studio/book.png', 60, 1000000);
        $noSession = $this->facts(['authMode' => TokenService::MODE_EITHER, 'gateAuthed' => false, 'now' => 1000060]);
        $this->assertSame(410, MediaEndpoint::decide($expired['query'], [], $noSession)['status']);
    }

    public function testUnknownModeFailsClosed(): void
    {
        $request = $this->signedRequest();
        $facts = $this->facts(['authMode' => 'banana', 'now' => 1000000]);
        $this->assertSame(403, MediaEndpoint::decide($request['query'], [], $facts)['status']);

        // Fail closed regardless of any session fact.
        $facts['gateAuthed'] = true;
        $this->assertSame(403, MediaEndpoint::decide($request['query'], [], $facts)['status']);
    }

    public function testTraversalShapesAnswer403(): void
    {
        // The spec's bypass shapes — driven through the SESSION door on
        // purpose, so the auth step passes and the PATH checks are the ones
        // that must refuse. Each a named pin; none may serve bytes.
        $shapes = [
            '../site/config.php',
            'studio/../../../etc/passwd',
            '..%2f..%2fetc%2fpasswd',
            '%2e%2e/etc/passwd',
            "studio\0book.png",
            '/etc/passwd',
            'studio/book.png/../../..',
        ];
        $facts = $this->facts(['authMode' => TokenService::MODE_SESSION, 'gateAuthed' => true]);
        foreach ($shapes as $f) {
            $decision = MediaEndpoint::decide(['f' => $f], [], $facts);
            $this->assertSame(403, $decision['status'], 'traversal shape served: ' . $f);
            MediaEndpointTest::assertFullHeaderSet(MediaEndpoint::headers($decision));
            $this->assertArrayNotHasKey('path', $decision, 'a refusal discloses no path');
        }
    }

    public function testASymlinkEscapingTheRootIsRefused(): void
    {
        // The containment layer's own pin — the shape checks catch '..'
        // and encoding shapes, but a symlink INSIDE the root pointing
        // outside walks out without either shape. Only containment sees it.
        $secret = $this->dir . '/secret.txt';
        file_put_contents($secret, 'top secret');
        symlink($secret, $this->root . '/studio/escape.txt');

        $facts = $this->facts(['authMode' => TokenService::MODE_SESSION, 'gateAuthed' => true]);
        $decision = MediaEndpoint::decide(['f' => 'studio/escape.txt'], [], $facts);
        $this->assertSame(403, $decision['status'], 'a symlink escape must not serve bytes');
        MediaEndpointTest::assertFullHeaderSet(MediaEndpoint::headers($decision));
        $this->assertArrayNotHasKey('path', $decision, 'the refusal discloses no path');
    }

    public function testMissingFileInsideTheRootAnswers404(): void
    {
        $request = $this->signedRequest('studio/nope.png');
        $decision = MediaEndpoint::decide($request['query'], [], $request['facts']);
        $this->assertSame(404, $decision['status']);
        MediaEndpointTest::assertFullHeaderSet(MediaEndpoint::headers($decision));
    }

    public function testDirectoryInsideTheRootAnswers403(): void
    {
        $request = $this->signedRequest('studio');
        $decision = MediaEndpoint::decide($request['query'], [], $request['facts']);
        $this->assertSame(403, $decision['status'], 'no directory listing, no directory bytes');
        MediaEndpointTest::assertFullHeaderSet(MediaEndpoint::headers($decision));
    }

    public function testValidRequestAnswers200WithTheResolvedPath(): void
    {
        $request = $this->signedRequest();
        $decision = MediaEndpoint::decide($request['query'], [], $request['facts']);
        $this->assertSame(200, $decision['status']);
        $this->assertSame($this->root . '/studio/book.png', $decision['path']);
        $this->assertSame(1020, $decision['total']);
    }

    // ── 2/3. the header contract (criteria 2 + 3) ───────────────────────────

    /**
     * @return void
     */
    public static function assertFullHeaderSet(array $headers): void
    {
        self::assertSame(
            'noindex, nosnippet, noarchive, noimageindex',
            $headers['X-Robots-Tag'] ?? '',
            'a denial is exactly when a crawler must learn not to come back'
        );
        self::assertSame('private, no-store', $headers['Cache-Control'] ?? '');
        self::assertSame('nosniff', $headers['X-Content-Type-Options'] ?? '');
        self::assertSame('same-origin', $headers['Cross-Origin-Resource-Policy'] ?? '');
    }

    public function testSuccessCarriesTheServingHeaders(): void
    {
        $request = $this->signedRequest();
        $decision = MediaEndpoint::decide($request['query'], [], $request['facts']);
        $headers = MediaEndpoint::headers($decision, 'image/png');
        MediaEndpointTest::assertFullHeaderSet($headers);
        $this->assertSame('image/png', $headers['Content-Type'] ?? '');
        $this->assertSame('1020', (string) ($headers['Content-Length'] ?? ''));
        $this->assertSame('bytes', $headers['Accept-Ranges'] ?? '');
        $this->assertSame('inline', $headers['Content-Disposition'] ?? '');
    }

    // ── 4. Range (criterion 4) ──────────────────────────────────────────────

    public function testSingleRangeAnswers206WithTheSlice(): void
    {
        $request = $this->signedRequest();
        $decision = MediaEndpoint::decide($request['query'], ['HTTP_RANGE' => 'bytes=10-19'], $request['facts']);
        $this->assertSame(206, $decision['status']);
        $this->assertSame(['start' => 10, 'end' => 19], $decision['range']);
        $headers = MediaEndpoint::headers($decision, 'image/png');
        $this->assertSame('bytes 10-19/1020', $headers['Content-Range'] ?? '');
        $this->assertSame('10', (string) ($headers['Content-Length'] ?? ''));
    }

    public function testOpenEndedAndSuffixRangesFollowRfc9110(): void
    {
        $request = $this->signedRequest();

        $decision = MediaEndpoint::decide($request['query'], ['HTTP_RANGE' => 'bytes=1000-'], $request['facts']);
        $this->assertSame(206, $decision['status']);
        $this->assertSame(['start' => 1000, 'end' => 1019], $decision['range']);

        $decision = MediaEndpoint::decide($request['query'], ['HTTP_RANGE' => 'bytes=-20'], $request['facts']);
        $this->assertSame(206, $decision['status']);
        $this->assertSame(['start' => 1000, 'end' => 1019], $decision['range'], 'a suffix of the whole file is the file');

        $decision = MediaEndpoint::decide($request['query'], ['HTTP_RANGE' => 'bytes=0-0'], $request['facts']);
        $this->assertSame(206, $decision['status']);
        $this->assertSame(['start' => 0, 'end' => 0], $decision['range']);

        // An over-long range clamps to the file, it is not unsatisfiable.
        $decision = MediaEndpoint::decide($request['query'], ['HTTP_RANGE' => 'bytes=1000-2000'], $request['facts']);
        $this->assertSame(206, $decision['status']);
        $this->assertSame(['start' => 1000, 'end' => 1019], $decision['range']);
    }

    public function testUnsatisfiableRangeAnswers416(): void
    {
        $request = $this->signedRequest();
        $decision = MediaEndpoint::decide($request['query'], ['HTTP_RANGE' => 'bytes=2000-3000'], $request['facts']);
        $this->assertSame(416, $decision['status']);
        $headers = MediaEndpoint::headers($decision, 'image/png');
        $this->assertSame('bytes */1020', $headers['Content-Range'] ?? '');
        MediaEndpointTest::assertFullHeaderSet($headers);

        // A zero-length suffix is unsatisfiable (RFC 9110).
        $decision = MediaEndpoint::decide($request['query'], ['HTTP_RANGE' => 'bytes=-0'], $request['facts']);
        $this->assertSame(416, $decision['status']);
    }

    public function testMalformedAndMultiRangeFallBackToAFull200(): void
    {
        // The row's pinned decision: a range the endpoint cannot honour is
        // ignored — the full representation answers, never a half slice.
        $request = $this->signedRequest();
        foreach (['bytes=abc', 'garbage', 'bytes=50-10', 'bytes=0-1,3-4', 'bytes=', 'bytes=-'] as $range) {
            $decision = MediaEndpoint::decide($request['query'], ['HTTP_RANGE' => $range], $request['facts']);
            $this->assertSame(200, $decision['status'], 'range ' . $range . ' must fall back to the full 200');
            $this->assertArrayNotHasKey('range', $decision, 'range ' . $range . ' must not carry a slice');
        }
    }

    // ── serve(): streaming + the memory ceiling ─────────────────────────────

    public function testServeStreamsTheWholeFileAndTheSlice(): void
    {
        $path = $this->root . '/studio/book.png';

        $out = fopen($this->dir . '/out-full.bin', 'wb');
        $this->assertIsResource($out);
        MediaEndpoint::serve($path, null, $out);
        fclose($out);
        $this->assertSame(1020, (int) filesize($this->dir . '/out-full.bin'));

        $out = fopen($this->dir . '/out-slice.bin', 'wb');
        $this->assertIsResource($out);
        MediaEndpoint::serve($path, ['start' => 10, 'end' => 19], $out);
        fclose($out);
        $this->assertSame('KLMNOPQRST', (string) file_get_contents($this->dir . '/out-slice.bin'));
    }

    /**
     * The row's note: streaming is fopen/fread chunks, never readfile
     * whole-file. A 6 MiB fixture through the chunk loop must not grow
     * the peak anywhere near the file size. The $out seam keeps the
     * harness's output buffering out too.
     *
     * Measured against a CONTROL pass of the same chunk loop, not an
     * absolute headroom: the allocator grows by a whole chunk (2 MiB)
     * when no freed bin fits the read buffer, and how many bins the tests
     * before this one left behind is the harness's state, not the stream's
     * behaviour. The CI 8.3 runner measured a clean 2 MiB chunk growth
     * against the old 1 MiB headroom — deterministic, on two runs
     * (2026-12-13); the merge run of the day before turned red the same
     * way on 8.4. The control warms the allocator exactly the way serve()
     * does, so the measured delta is serve()'s own.
     *
     * The headroom is 4 MiB, not 1: the QUALITY-54 corpus (megabyte-scale
     * draws running earlier in the suite) shifts the freed-bin state far
     * enough that the 8.4 runner's serve() call takes one whole fresh
     * chunk over the control — a clean, deterministic 2 MiB, measured on
     * two consecutive CI runs of the QUALITY-54 PR (2026-12-13). Chunk
     * growth is the harness's state, exactly as the paragraph above says;
     * the headroom must absorb it or the test measures the wrong thing.
     * 4 MiB absorbs two chunks and still catches the row's note: a
     * whole-file retention (6 MiB+) — or any retention of 4 MiB+, two
     * thirds of the fixture — fails. A whole-file readfile() would answer
     * ~6 MiB and stays red.
     */
    public function testServeStaysInsideTheMemoryCeiling(): void
    {
        $big = $this->root . '/studio/big.bin';
        file_put_contents($big, str_repeat('x', 6 * 1024 * 1024));

        // The control: serve()'s loop, hand-rolled, same chunk size — it
        // leaves the allocator in the state serve() finds anyway.
        $out = fopen($this->dir . '/out-ctrl.bin', 'wb');
        $this->assertIsResource($out);
        $handle = fopen($big, 'rb');
        while (!feof($handle)) {
            $chunk = fread($handle, 65536);
            if ($chunk === false || $chunk === '') {
                break;
            }
            fwrite($out, $chunk);
        }
        fclose($handle);
        fclose($out);

        $out = fopen($this->dir . '/out-big.bin', 'wb');
        $this->assertIsResource($out);
        $baseline = memory_get_usage(true);
        memory_reset_peak_usage();
        MediaEndpoint::serve($big, null, $out);
        $peak = memory_get_peak_usage(true);
        fclose($out);

        $this->assertLessThan(
            $baseline + 4 * 1024 * 1024,
            $peak,
            'the stream must not hold the file in memory (peak grew ' . ($peak - $baseline) . ' bytes for a 6 MiB file)'
        );
        unlink($big);
    }

    // ── the activation reader + the travelling guard ────────────────────────

    public function testIsActivatedReadsTheSettingsFile(): void
    {
        $file = $this->dir . '/.settings.json';
        file_put_contents($file, json_encode(['protected-media' => ['activated' => true]]));
        $this->assertTrue(MediaEndpoint::isActivated($file));

        file_put_contents($file, json_encode(['protected-media' => ['activated' => false]]));
        $this->assertFalse(MediaEndpoint::isActivated($file));

        file_put_contents($file, json_encode(['other' => ['activated' => true]]));
        $this->assertFalse(MediaEndpoint::isActivated($file), 'another extension says nothing about this one');

        @unlink($file);
        $this->assertFalse(MediaEndpoint::isActivated($file), 'a missing file is "nothing activated" (C39)');

        file_put_contents($file, 'not json');
        $this->assertFalse(MediaEndpoint::isActivated($file), 'a broken file is "nothing activated" (C39)');
    }

    public function testGuardIsWrittenIntoTheProtectedTree(): void
    {
        $root = $this->dir . '/uploads/protected2';
        $result = MediaEndpoint::ensureProtectedGuard($root);
        $this->assertTrue($result['ok'], (string) ($result['message'] ?? ''));
        $this->assertFileExists($root . '/.htaccess');
        $this->assertStringContainsString('Require all denied', (string) file_get_contents($root . '/.htaccess'));

        // Idempotent: a second boot leaves the tree alone.
        $again = MediaEndpoint::ensureProtectedGuard($root);
        $this->assertTrue($again['ok']);
        $this->assertStringContainsString('Require all denied', (string) file_get_contents($root . '/.htaccess'));
    }

    public function testAGuardThatStoppedDenyingIsRewritten(): void
    {
        $root = $this->dir . '/uploads/protected3';
        mkdir($root, 0775, true);
        file_put_contents($root . '/.htaccess', "# hand-edited: allow everything\n");

        $result = MediaEndpoint::ensureProtectedGuard($root);
        $this->assertTrue($result['ok']);
        $this->assertStringContainsString('Require all denied', (string) file_get_contents($root . '/.htaccess'));
    }
}
