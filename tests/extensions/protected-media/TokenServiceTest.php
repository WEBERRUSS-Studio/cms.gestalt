<?php

declare(strict_types=1);

namespace gestalt\tests\extensions\protectedmedia;

use PHPUnit\Framework\TestCase;
use ProtectedMedia\TokenService;

require_once __DIR__ . '/../../../extensions/protected-media/lib/bootstrap.php';

/**
 * extensions/protected-media — the token service (MEDIA-03).
 *
 * The contract is docs/protected-media.md § 2/§ 3 (Decision 0057): the token
 * shape is Preview's (<expiry>.<hmac-sha256>, hash_equals, 0600 key, touch →
 * chmod → write order), the audience links are hashes only (argon2id via the
 * house Auth::hash pattern) and revocable without rotating any file signature,
 * and the auth_mode decision is one pure method the endpoint (MEDIA-04)
 * consumes.
 *
 * Isolation (house rule): every write lands in a scratch runtime dir
 * (useRuntimeDirForTests) — a test never writes into the live tree. The config
 * override replaces the merged config wholesale; the committed config.json is
 * only ever read.
 */
final class TokenServiceTest extends TestCase
{
    /** @var string */
    private $runtime = '';

    protected function setUp(): void
    {
        $this->runtime = sys_get_temp_dir() . '/pm-token-' . bin2hex(random_bytes(6));
        mkdir($this->runtime . '/runtime', 0775, true);
        TokenService::reset();
        TokenService::boot(dirname(__DIR__, 3) . '/extensions/protected-media');
        TokenService::useRuntimeDirForTests($this->runtime . '/runtime');
    }

    protected function tearDown(): void
    {
        TokenService::useConfigForTests(null);
        TokenService::useRuntimeDirForTests(null);
        TokenService::reset();
        $this->rrmdir($this->runtime);
    }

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

    private function keyFile(): string
    {
        return $this->runtime . '/runtime/signing.key';
    }

    // ── 1. sign / verify ────────────────────────────────────────────────────

    public function testSignVerifyRoundTrip(): void
    {
        $pair = TokenService::sign('studio/book-a.png');
        $this->assertIsArray($pair);
        $this->assertArrayHasKey('e', $pair);
        $this->assertArrayHasKey('s', $pair);
        $this->assertSame(
            TokenService::VALID,
            TokenService::verify('studio/book-a.png', $pair['e'], $pair['s']),
            'a freshly signed path verifies'
        );
    }

    public function testSignatureBindsPathToExpiry(): void
    {
        // The signature is over path + expiry together: swapping either one
        // invalidates the other (spec § 3). The canonical string itself is
        // pinned by these tests, not by prose.
        $pair = TokenService::sign('studio/book-a.png', 3600);
        $this->assertSame(
            TokenService::INVALID,
            TokenService::verify('studio/book-b.png', $pair['e'], $pair['s']),
            'a different path under the same expiry must not verify'
        );
        $this->assertSame(
            TokenService::INVALID,
            TokenService::verify('studio/book-a.png', $pair['e'] + 1, $pair['s']),
            'a later expiry under the same signature must not verify'
        );
    }

    public function testTamperedSignatureFails(): void
    {
        $pair = TokenService::sign('studio/book-a.png');
        $tampered = $pair['s'];
        $flip = $tampered[0] === 'a' ? 'b' : 'a';
        $tampered = $flip . substr($tampered, 1);
        $this->assertSame(
            TokenService::INVALID,
            TokenService::verify('studio/book-a.png', $pair['e'], $tampered),
            'one flipped hex character must not verify (hash_equals, constant time)'
        );
    }

    public function testCaseVariantOfTheSignatureFails(): void
    {
        $pair = TokenService::sign('studio/book-a.png');
        $this->assertSame(
            TokenService::INVALID,
            TokenService::verify('studio/book-a.png', $pair['e'], strtoupper($pair['s'])),
            'the signature is lowercase hex; an uppercase variant is not the signature'
        );
    }

    public function testExpiryBoundaryValidAtEminusOneInvalidAtE(): void
    {
        // The row's named boundary: valid at e-1, invalid at e. The now seam
        // makes it deterministic — no sleeps, no load-machine flake.
        $pair = TokenService::sign('studio/book-a.png', 100, 1000);
        $this->assertSame(1100, $pair['e']);
        $this->assertSame(
            TokenService::VALID,
            TokenService::verify('studio/book-a.png', $pair['e'], $pair['s'], 1099)
        );
        $this->assertSame(
            TokenService::EXPIRED,
            TokenService::verify('studio/book-a.png', $pair['e'], $pair['s'], 1100),
            'at t == e the token is expired (a well-formed but expired signature answers 410 upstream)'
        );
        $this->assertSame(
            TokenService::EXPIRED,
            TokenService::verify('studio/book-a.png', $pair['e'], $pair['s'], 99999)
        );
    }

    public function testExpiredSignatureIsNotReportedValid(): void
    {
        // Expiry is checked AFTER the signature: a tampered token that is also
        // expired reports INVALID (403 upstream), not EXPIRED (410) — the
        // de-indexing signal is reserved for well-formed signatures.
        $pair = TokenService::sign('studio/book-a.png', 100, 1000);
        $tampered = $pair['s'];
        $flip = $tampered[0] === 'a' ? 'b' : 'a';
        $tampered = $flip . substr($tampered, 1);
        $this->assertSame(
            TokenService::INVALID,
            TokenService::verify('studio/book-a.png', $pair['e'], $tampered, 99999)
        );
    }

    public function testMalformedTokensAreInvalid(): void
    {
        $path = 'studio/book-a.png';
        $this->assertSame(TokenService::INVALID, TokenService::verify($path, 1100, ''));
        $this->assertSame(TokenService::INVALID, TokenService::verify($path, 1100, 'xyz'));
        $this->assertSame(TokenService::INVALID, TokenService::verify($path, 1100, str_repeat('a', 63)));
        $this->assertSame(TokenService::INVALID, TokenService::verify($path, 1100, str_repeat('a', 65)));
        $this->assertSame(TokenService::INVALID, TokenService::verify($path, 'abc', str_repeat('a', 64)));
        $this->assertSame(TokenService::INVALID, TokenService::verify($path, '', str_repeat('a', 64)));
        $this->assertSame(TokenService::INVALID, TokenService::verify($path, -5, str_repeat('a', 64)));
    }

    public function testSignRefusesTtlOutsideTheBounds(): void
    {
        // Spec § 3: TTL bounds 60 s … 604800 s (1 min … 7 days).
        $this->assertNull(TokenService::sign('studio/book-a.png', 59));
        $this->assertNull(TokenService::sign('studio/book-a.png', 604801));
        $this->assertNotNull(TokenService::sign('studio/book-a.png', 60));
        $this->assertNotNull(TokenService::sign('studio/book-a.png', 604800));
    }

    // ── 2. key custody ──────────────────────────────────────────────────────

    public function testKeyFileIsGenerated0600OnFirstUse(): void
    {
        $this->assertFileDoesNotExist($this->keyFile(), 'no key before first use');
        TokenService::sign('studio/book-a.png');
        $this->assertFileExists($this->keyFile());
        $perms = fileperms($this->keyFile()) & 0777;
        $this->assertSame(0600, $perms, 'the key file is owner-only from the first byte (touch → chmod → write order)');
        $key = (string) file_get_contents($this->keyFile());
        $this->assertSame(64, strlen($key), '32 random bytes, hex — the Preview shape');
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $key);
    }

    public function testKeyFileIsTightenedOnRead(): void
    {
        TokenService::sign('studio/book-a.png');
        chmod($this->keyFile(), 0644);
        TokenService::sign('studio/book-b.png');
        $perms = fileperms($this->keyFile()) & 0777;
        $this->assertSame(0600, $perms, 'a looser mode found at read is pulled back (the Preview lesson)');
    }

    public function testRotationKillsOutstandingTokens(): void
    {
        $pair = TokenService::sign('studio/book-a.png');
        $this->assertSame(TokenService::VALID, TokenService::verify('studio/book-a.png', $pair['e'], $pair['s']));
        $result = TokenService::rotateKey();
        $this->assertTrue($result['ok']);
        $this->assertSame(
            TokenService::INVALID,
            TokenService::verify('studio/book-a.png', $pair['e'], $pair['s']),
            'rotation is the documented operator act: every outstanding URL dies — stated, not hidden'
        );
        // And the new key works for new signatures.
        $fresh = TokenService::sign('studio/book-a.png');
        $this->assertSame(TokenService::VALID, TokenService::verify('studio/book-a.png', $fresh['e'], $fresh['s']));
    }

    // ── 3. audience links ───────────────────────────────────────────────────

    public function testAudienceCreateStoresHashOnly(): void
    {
        $created = TokenService::createAudience('family-meyer');
        $this->assertTrue($created['ok'], (string) ($created['error'] ?? ''));
        $this->assertArrayHasKey('id', $created);
        $this->assertArrayHasKey('token', $created);

        $file = $this->runtime . '/runtime/audiences.json';
        $this->assertFileExists($file);
        $raw = (string) file_get_contents($file);
        $this->assertStringNotContainsString(
            $created['token'],
            $raw,
            'the token is stored as a hash only — the plaintext never touches the state file'
        );
        $this->assertStringContainsString('$argon2id$', $raw, 'the house hash pattern');
    }

    public function testAudienceVerifyRoundTripAndListStripsHashes(): void
    {
        $created = TokenService::createAudience('family-meyer');
        $record = TokenService::verifyAudienceToken($created['token']);
        $this->assertIsArray($record);
        $this->assertSame($created['id'], $record['id']);
        $this->assertSame('family-meyer', $record['label']);

        $listed = TokenService::listAudiences();
        $this->assertCount(1, $listed);
        $this->assertArrayNotHasKey('hash', $listed[0], 'the listing never carries the hash');
        $this->assertSame('family-meyer', $listed[0]['label']);
    }

    public function testRevokedAudienceFailsImmediatelyAndFileSignaturesSurvive(): void
    {
        $created = TokenService::createAudience('family-meyer');
        $pair = TokenService::sign('studio/book-a.png');

        $result = TokenService::revokeAudience($created['id']);
        $this->assertTrue($result['ok']);
        $this->assertNull(
            TokenService::verifyAudienceToken($created['token']),
            'a revoked audience fails verification immediately'
        );
        $this->assertSame(
            TokenService::VALID,
            TokenService::verify('studio/book-a.png', $pair['e'], $pair['s']),
            'revoking an audience rotates no file signature'
        );
    }

    public function testAudienceExpiryBoundary(): void
    {
        $created = TokenService::createAudience('family-meyer', 3600, 1000);
        $this->assertIsArray(TokenService::verifyAudienceToken($created['token'], 4599));
        $this->assertNull(
            TokenService::verifyAudienceToken($created['token'], 4600),
            'an expired audience fails, the same boundary as a file token'
        );
    }

    public function testAudienceTtlIsCappedByConfig(): void
    {
        TokenService::useConfigForTests([
            'protected_dirs' => ['studio'],
            'auth_mode' => 'signed',
            'link_ttl' => 3600,
            'audience_ttl_max' => 7200,
        ]);
        $created = TokenService::createAudience('family-meyer', 7201);
        $this->assertFalse($created['ok']);
        $this->assertArrayHasKey('error', $created);
        $ok = TokenService::createAudience('family-meyer', 7200);
        $this->assertTrue($ok['ok']);
    }

    public function testAudienceLabelIsRequired(): void
    {
        $this->assertFalse(TokenService::createAudience('')['ok']);
        $this->assertFalse(TokenService::createAudience('   ')['ok'] ?? false);
        $this->assertFalse(TokenService::createAudience("\t\n")['ok']);
    }

    // ── 4. auth_mode decision ───────────────────────────────────────────────

    public function testResolveAccessMatrix(): void
    {
        // The one pure decision (row acceptance 4), every cell named:
        // signed → the signature only; session → the gate session only;
        // either → either door; unknown mode → fail closed.
        $this->assertTrue(TokenService::resolveAccess('signed', true, false));
        $this->assertFalse(TokenService::resolveAccess('signed', false, true));
        $this->assertFalse(TokenService::resolveAccess('signed', false, false));
        $this->assertTrue(TokenService::resolveAccess('session', false, true));
        $this->assertFalse(TokenService::resolveAccess('session', true, false));
        $this->assertTrue(TokenService::resolveAccess('either', true, false));
        $this->assertTrue(TokenService::resolveAccess('either', false, true));
        $this->assertFalse(TokenService::resolveAccess('either', false, false));
        $this->assertFalse(TokenService::resolveAccess('bogus', true, true), 'an unknown mode fails closed');
    }

    public function testGateSessionSeamFailsClosedWithoutTheGate(): void
    {
        // The read-only coupling: the password gate class is not loaded in
        // this suite, so the seam answers false — session mode without the
        // gate denies, which is the honest answer. The endpoint (MEDIA-04)
        // owns the wiring that makes the seam real.
        $this->assertFalse(TokenService::gateSessionAuthed());
    }

    // ── 5. config gate ──────────────────────────────────────────────────────

    public function testConfigGateRejectsInvalidPatches(): void
    {
        $bad = TokenService::updateConfig(['auth_mode' => 'bogus']);
        $this->assertFalse($bad['ok']);
        $this->assertNotEmpty($bad['errors']);

        $bad = TokenService::updateConfig(['link_ttl' => 10]);
        $this->assertFalse($bad['ok'], 'link_ttl below the 60 s floor');

        $bad = TokenService::updateConfig(['link_ttl' => 604801]);
        $this->assertFalse($bad['ok'], 'link_ttl above the 7-day cap');

        $bad = TokenService::updateConfig(['protected_dirs' => 'studio']);
        $this->assertFalse($bad['ok'], 'protected_dirs must be a list');

        $bad = TokenService::updateConfig(['protected_dirs' => ['ok', '']]);
        $this->assertFalse($bad['ok'], 'empty directory entries are refused');
    }

    public function testConfigGateAppliesValidPatches(): void
    {
        $result = TokenService::updateConfig(['auth_mode' => 'either', 'link_ttl' => 7200]);
        $this->assertTrue($result['ok'], implode(',', $result['errors'] ?? []));
        $config = TokenService::config();
        $this->assertSame('either', $config['auth_mode']);
        $this->assertSame(7200, $config['link_ttl']);
    }

    public function testDefaultsArePortable(): void
    {
        TokenService::useConfigForTests(null);
        TokenService::reset();
        TokenService::boot(dirname(__DIR__, 3) . '/extensions/protected-media');
        TokenService::useRuntimeDirForTests($this->runtime . '/runtime');
        $config = TokenService::config();
        $this->assertSame('signed', $config['auth_mode'], 'signed is the default door (Decision 0057)');
        $this->assertSame(3600, $config['link_ttl']);
        $this->assertSame([], $config['protected_dirs'], 'a fresh install protects nothing until told');
    }

    // ── 6. the runtime guard + the log tripwire ─────────────────────────────

    public function testRuntimeGuardTravelsWithTheTree(): void
    {
        // The C23 lesson: the guard travels. The first runtime write drops a
        // deny .htaccess into the tree next to the key and the audience store.
        TokenService::sign('studio/book-a.png');
        $guard = $this->runtime . '/runtime/.htaccess';
        $this->assertFileExists($guard, 'the runtime dir carries its own deny guard');
        $content = (string) file_get_contents($guard);
        $this->assertStringContainsString('Require all denied', $content);
    }

    public function testNoLogCallCarriesSignatureMaterial(): void
    {
        // Row acceptance 5: log lines carry audience label + decision, never
        // `s`. The tripwire (Decision 0008): a line that hands signature
        // material to the logger reddens this test — the shape must change.
        $lib = dirname(__DIR__, 3) . '/extensions/protected-media/lib';
        $offenders = [];
        foreach (glob($lib . '/*.php') ?: [] as $file) {
            foreach (file($file) as $no => $line) {
                if (str_contains($line, 'Log::') && preg_match('/\$(s|sig|signature|token)\b/i', $line)) {
                    $offenders[] = basename($file) . ':' . ($no + 1);
                }
            }
        }
        $this->assertSame([], $offenders, 'no Log:: call may name signature material');
    }
}