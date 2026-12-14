<?php

declare(strict_types=1);

namespace gestalt\tests\core\security;

use gestalt\Preview;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../PreviewKeyHygiene.php';

/**
 * DES-07 — the design preview token, riding v1.3's signing seam.
 *
 * The token is the whole access story of the preview: it signs
 * `slug + expiry` and nothing else. "A preview token is not an auth
 * token and must not widen access" — measured here in both directions:
 * a design token never passes the entry-preview door, an entry token
 * never passes the design door. The payloads are domain-separated
 * (design payloads carry `d1|` — a tag no collection/slug pair can
 * produce inside the entry payload's slash shape), so sharing the one
 * key file is provably safe.
 */
final class DesignPreviewTokenTest extends TestCase
{
    use \gestalt\tests\PreviewKeyHygiene;

    protected function setUp(): void
    {
        $this->protectPreviewKey();
    }

    protected function tearDown(): void
    {
        $this->restorePreviewKey();
    }

    public function testADesignTokenCarriesItsSlugBack(): void
    {
        $token = Preview::designToken('aurora-theme');

        $this->assertSame('aurora-theme', Preview::validateDesignToken($token));
    }

    public function testTheTokenCarriesTheDraftSignatureShapeWithAPlainSlug(): void
    {
        // "<slug>.<expiry>.<hmac-sha256>" — the draft token's
        // "<expiry>.<hmac>" tail, with the slug plain in front of it
        // (signature-authoritative data). One seam's shape, one more door.
        $this->assertMatchesRegularExpression(
            '/^aurora-theme\.\d+\.[a-f0-9]{64}$/',
            Preview::designToken('aurora-theme')
        );
    }

    public function testAnExpiredTokenIsRefused(): void
    {
        $token = Preview::designToken('aurora-theme', -5);

        $this->assertNull(Preview::validateDesignToken($token), 'the TTL is the whole expiry story');
    }

    public function testACustomTtlExpiresOnItsOwnClock(): void
    {
        $token = Preview::designToken('aurora-theme', 120);
        $expiry = (int) explode('.', $token)[1];

        $this->assertGreaterThanOrEqual(time() + 115, $expiry, '--ttl reaches the signed expiry');
        $this->assertLessThanOrEqual(time() + 125, $expiry);
    }

    public function testATamperedSignatureIsRefused(): void
    {
        $token = Preview::designToken('aurora-theme');
        [$slug, $expiry, $sig] = explode('.', $token);
        $flipped = $sig[0] === 'a' ? 'b' . substr($sig, 1) : 'a' . substr($sig, 1);

        $this->assertNull(Preview::validateDesignToken($slug . '.' . $expiry . '.' . $flipped));
    }

    public function testATamperedExpiryIsRefused(): void
    {
        // The expiry rides inside the HMAC — pushing it out breaks the signature.
        $token = Preview::designToken('aurora-theme');
        [$slug, $expiry, $sig] = explode('.', $token);

        $this->assertNull(
            Preview::validateDesignToken($slug . '.' . ((int) $expiry + 86400) . '.' . $sig),
            'the expiry is signed, never a free field'
        );
    }

    public function testATamperedSlugIsRefused(): void
    {
        // The plain slug is data; the signature is the authority. Swapping
        // it for another installed slug breaks the HMAC — the second package
        // is never previewed by the first one's link.
        $token = Preview::designToken('aurora-theme');
        [, $expiry, $sig] = explode('.', $token);

        $this->assertNull(Preview::validateDesignToken('other-theme.' . $expiry . '.' . $sig));
    }

    public function testADesignTokenNeverPassesTheEntryDoor(): void
    {
        // "Must not widen access", direction one: the design token is not
        // an entry preview token. The payloads are domain-separated by the
        // `d1|` tag — no collection/slug pair produces it in entry shape.
        $token = Preview::designToken('aurora-theme');

        $this->assertFalse(Preview::validate('aurora-theme', 'some-entry', $token));
        $this->assertFalse(Preview::validate('design', 'aurora-theme', $token));
    }

    public function testAnEntryTokenNeverPassesTheDesignDoor(): void
    {
        // Direction two: minting an entry draft token must not read as a
        // design preview — including a collection literally named "design".
        $entryToken = Preview::token('design', 'aurora-theme', 120);

        $this->assertNull(Preview::validateDesignToken($entryToken));
    }

    public function testAGarbageTokenIsRefusedQuietly(): void
    {
        foreach (['', 'nonsense', '9999999999', '9999999999.x', 'abc.def' . str_repeat('0', 61)] as $garbage) {
            $this->assertNull(Preview::validateDesignToken($garbage));
        }
        $this->assertNull(Preview::validateDesignToken(null));
    }
}
