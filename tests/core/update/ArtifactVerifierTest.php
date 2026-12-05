<?php

declare(strict_types=1);

namespace gestalt\tests\core\update;

use gestalt\ArtifactVerifier;
use gestalt\tests\TestCase;

/**
 * The last gate before an update touches the installation: bytes the platform
 * handed over, judged against a key the installation pinned itself
 * (.agents/decisions/0027).
 *
 * What this suite refuses to let through:
 *  - bytes whose digest differs from the announced one;
 *  - a signature from any key that is not pinned, including a well-formed one;
 *  - a package with no signature at all;
 *  - the failure of every one of those being indistinguishable from success.
 */
class ArtifactVerifierTest extends TestCase
{
    private string $tmpDir = '';

    /** @var array<string, string> key_id => secret key (base64) */
    private array $secrets = [];

    /** @var array<string, string> key_id => public key (base64) — the pinned map */
    private array $trusted = [];

    protected function setUp(): void
    {
        parent::setUp();

        if (!function_exists('sodium_crypto_sign_keypair')) {
            $this->markTestSkipped('sodium extension not available');
        }

        $this->tmpDir = BASE_PATH . '/tests/tmp/artifact-verifier-' . uniqid();
        mkdir($this->tmpDir, 0777, true);

        $this->addKey('ws-test-01');
    }

    protected function tearDown(): void
    {
        $this->removeDir($this->tmpDir);
        parent::tearDown();
    }

    /**
     * Generate a key pair. Only a pinned key enters the installation's trust
     * map — a key generated for the "someone else signed this" cases must stay
     * outside it, or the test would prove nothing.
     */
    private function addKey(string $keyId, bool $pin = true): void
    {
        $pair = sodium_crypto_sign_keypair();
        $this->secrets[$keyId] = base64_encode(sodium_crypto_sign_secretkey($pair));

        if ($pin) {
            $this->trusted[$keyId] = base64_encode(sodium_crypto_sign_publickey($pair));
        }
    }

    /**
     * A package plus the signature the platform would have stored for it.
     *
     * @return array{path: string, sha256: string, signature: array{key_id: string, signature: string}}
     */
    private function package(string $bytes, string $keyId = 'ws-test-01'): array
    {
        $path = $this->tmpDir . '/package.zip';
        file_put_contents($path, $bytes);

        $sha256 = hash_file('sha256', $path);

        return [
            'path' => $path,
            'sha256' => (string) $sha256,
            'signature' => [
                'key_id' => $keyId,
                'signature' => base64_encode(
                    sodium_crypto_sign_detached((string) $sha256, $this->secretKey($keyId))
                ),
            ],
        ];
    }

    /** @return string raw ed25519 secret key bytes */
    private function secretKey(string $keyId): string
    {
        if (!isset($this->secrets[$keyId])) {
            $this->addKey($keyId, false);
        }

        return (string) base64_decode($this->secrets[$keyId], true);
    }

    public function testPackageSignedWithPinnedKeyIsAccepted(): void
    {
        $package = $this->package('the release bytes');

        $result = ArtifactVerifier::verify(
            $package['path'],
            $package['sha256'],
            $package['signature'],
            $this->trusted
        );

        $this->assertTrue($result['valid'], $result['message']);
        $this->assertSame($package['sha256'], $result['sha256']);
    }

    public function testTamperedPackageIsRefused(): void
    {
        $package = $this->package('the release bytes');

        // Same path, different content: the digest no longer matches what was announced.
        file_put_contents($package['path'], 'the release bytes, plus one line of PHP');

        $result = ArtifactVerifier::verify(
            $package['path'],
            $package['sha256'],
            $package['signature'],
            $this->trusted
        );

        $this->assertFalse($result['valid']);
        $this->assertStringContainsString('SHA-256', $result['message']);
    }

    public function testAnnouncedDigestMustMatchTheFileEvenWithoutTampering(): void
    {
        $package = $this->package('the release bytes');

        $result = ArtifactVerifier::verify(
            $package['path'],
            str_repeat('0', 64),
            $package['signature'],
            $this->trusted
        );

        $this->assertFalse($result['valid']);
        $this->assertStringContainsString('SHA-256', $result['message']);
    }

    public function testSignatureFromAnUnpinnedKeyIsRefused(): void
    {
        // A second, well-formed key that this installation never pinned.
        $package = $this->package('the release bytes', 'ws-unknown');

        $result = ArtifactVerifier::verify(
            $package['path'],
            $package['sha256'],
            $package['signature'],
            $this->trusted
        );

        $this->assertFalse($result['valid']);
        $this->assertStringContainsString('does not trust', $result['message']);
    }

    public function testMissingSignatureIsRefused(): void
    {
        $package = $this->package('the release bytes');

        $this->assertFalse(
            ArtifactVerifier::verify($package['path'], $package['sha256'], null, $this->trusted)['valid']
        );
        $this->assertFalse(
            ArtifactVerifier::verify($package['path'], $package['sha256'], ['key_id' => 'ws-test-01'], $this->trusted)['valid']
        );
        $this->assertFalse(
            ArtifactVerifier::verify($package['path'], $package['sha256'], ['signature' => 'AAAA'], $this->trusted)['valid']
        );
    }

    public function testNoPinnedKeysMeansNothingIsEverAccepted(): void
    {
        $package = $this->package('the release bytes');

        $result = ArtifactVerifier::verify($package['path'], $package['sha256'], $package['signature'], []);

        $this->assertFalse($result['valid']);
        $this->assertStringContainsString('CMS_UPDATE_TRUSTED_KEYS', $result['message']);
    }

    public function testGarbageSignatureMaterialIsRefused(): void
    {
        $package = $this->package('the release bytes');

        foreach (['not base64!!', base64_encode('too short'), base64_encode(str_repeat('s', 65))] as $value) {
            $result = ArtifactVerifier::verify(
                $package['path'],
                $package['sha256'],
                ['key_id' => 'ws-test-01', 'signature' => $value],
                $this->trusted
            );

            $this->assertFalse($result['valid'], 'refused: ' . $value);
        }
    }

    public function testSignatureIsVerifiedOverTheDigestAndNotTheBytes(): void
    {
        // A signature over the file content — the other obvious reading of the
        // contract — must not pass, so the test cannot silently drift with it.
        $bytes = 'the release bytes';
        $path = $this->tmpDir . '/package.zip';
        file_put_contents($path, $bytes);

        $result = ArtifactVerifier::verify(
            $path,
            hash('sha256', $bytes),
            [
                'key_id' => 'ws-test-01',
                'signature' => base64_encode(
                    sodium_crypto_sign_detached($bytes, $this->secretKey('ws-test-01'))
                ),
            ],
            $this->trusted
        );

        $this->assertFalse($result['valid']);
    }

    public function testMissingFileIsRefused(): void
    {
        $this->assertFalse(
            ArtifactVerifier::verify($this->tmpDir . '/nope.zip', str_repeat('a', 64), null, $this->trusted)['valid']
        );
    }

    public function testTrustedKeysAreThePinnedMapOnly(): void
    {
        // The shipped anchor is empty until the product publishes; the point of
        // this assertion is that nothing else (no platform answer) can fill it.
        require_once BASE_PATH . '/core/version.php';

        $this->assertIsArray(CMS_UPDATE_TRUSTED_KEYS);

        foreach (CMS_UPDATE_TRUSTED_KEYS as $keyId => $publicKey) {
            $this->assertIsString($keyId);
            $raw = base64_decode((string) $publicKey, true);
            $this->assertNotFalse($raw, 'a pinned key must be strict base64');
            $this->assertSame(SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES, strlen((string) $raw));
        }
    }

    private function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }

        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $dir . '/' . $entry;
            is_dir($path) ? $this->removeDir($path) : @unlink($path);
        }

        @rmdir($dir);
    }
}
