<?php

declare(strict_types=1);

namespace gestalt\tests\core\security;

use gestalt\Preview;
use PHPUnit\Framework\TestCase;

/**
 * Draft preview signing key: file posture and token round-trip.
 *
 * Audit 2026-11-28 (finding 9): the key was written 0644 with the comment that
 * CLI test processes must read the web-created key. It lives inside the
 * document root (.cache/preview.key), so its protection was the server's deny
 * rule, not the file mode. The panel signs and the frontend verifies — both run
 * as the same PHP user, so 0600 is enough for the feature and 0644 was only
 * convenience.
 *
 * A file generated before the fix stays world-readable unless the reader
 * tightens it, so the read path chmods as well as the write path.
 *
 * Safe to delete the key in these tests: regenerating it invalidates outstanding
 * preview links (TTL 900s), and no live server runs against a test tree.
 */
class PreviewTest extends TestCase
{
    private string $keyFile;

    protected function setUp(): void
    {
        $this->keyFile = BASE_PATH . '/.cache/preview.key';
    }

    protected function tearDown(): void
    {
        if (is_file($this->keyFile)) {
            unlink($this->keyFile);
        }
    }

    private function mode(): int
    {
        // The stat cache is part of the measurement, not an implementation detail:
        // measured 2026-12-10, PHP 8.2.36 keeps a file's cached mode after another
        // process (here: the code under test) chmods it, while 8.4.28 invalidates
        // it. Without this call the assertion below reads the mode from *before*
        // the tightening on the floor and the test fails there while the product is
        // correct — measured directly: `Preview::token()` leaves the key 0600 on
        // 8.2.36 (a third read after clearstatcache() confirms it), and the test
        // still reported 0644. QUALITY-37.
        clearstatcache(true, $this->keyFile);

        $perms = @fileperms($this->keyFile);
        $this->assertNotFalse($perms, 'the preview key file must exist');

        return $perms & 0777;
    }

    public function testTheGeneratedKeyFileIsNotReadableByOthers(): void
    {
        $this->assertFileDoesNotExist($this->keyFile);

        $token = Preview::token('news', 'some-entry');

        $this->assertMatchesRegularExpression('/^\d+\.[a-f0-9]{64}$/', $token);
        $this->assertSame(0600, $this->mode(), 'the signing key must not be group/world readable');
    }

    public function testAnExistingWorldReadableKeyIsTightenedOnNextUse(): void
    {
        if (!is_dir(dirname($this->keyFile))) {
            mkdir(dirname($this->keyFile), 0755, true);
        }
        $key = bin2hex(random_bytes(32));
        file_put_contents($this->keyFile, $key);
        chmod($this->keyFile, 0644);
        $this->assertSame(0644, $this->mode(), 'fixture must start world-readable');

        $token = Preview::token('news', 'some-entry');

        $this->assertSame(0600, $this->mode(), 'an existing 0644 key must be tightened, not left as it was');
        // Tightening must not rotate the key — the token it just signed still verifies.
        $this->assertTrue(Preview::validate('news', 'some-entry', $token));
        $this->assertSame($key, file_get_contents($this->keyFile), 'the key must be kept, not regenerated');
    }

    public function testTheTokenIsBoundToCollectionAndSlugAndExpires(): void
    {
        $token = Preview::token('news', 'some-entry', 60);

        $this->assertTrue(Preview::validate('news', 'some-entry', $token));
        $this->assertFalse(Preview::validate('news', 'other-entry', $token), 'a token must not open another entry');
        $this->assertFalse(Preview::validate('legal', 'some-entry', $token), 'a token must not cross collections');
        $this->assertFalse(Preview::validate('news', 'some-entry', null));
        $this->assertFalse(Preview::validate('news', 'some-entry', 'not-a-token'));

        $expired = Preview::token('news', 'some-entry', -10);
        $this->assertFalse(Preview::validate('news', 'some-entry', $expired), 'an expired token must be rejected');
    }
}
