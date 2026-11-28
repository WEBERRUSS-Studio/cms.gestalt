<?php

declare(strict_types=1);

namespace gestalt\tests\core\update;

use gestalt\Updater;
use gestalt\tests\TestCase;

/**
 * Vertrauenskette des Self-Updates.
 *
 * Zwei Invarianten, die das Release-Readiness-Audit 2026-09-09 (Blocker #2)
 * gefordert hat und die dieser Test als Regression absichert:
 *  1. Ausgeliefert ist ein ed25519-Public-Key — damit ist die
 *     Manifest-Verifikation aktiv, ein unsigniertes oder mit einem fremden
 *     Secret Key signiertes Manifest wird abgelehnt.
 *  2. Self-update ist opt-in: ohne `'update' => ['enabled' => true]` in
 *     site/config.php bleibt die Installation unberührt.
 *  3. Secret Keys gehören nicht ins Repository (kein *.key unter BASE_PATH).
 */
class UpdateTrustChainTest extends TestCase
{
    private string $tmpDir = '';

    protected function setUp(): void
    {
        parent::setUp();

        // core/version.php is not part of the autoloaded bootstrap; the trust
        // anchor under test is exactly what that file ships.
        require_once BASE_PATH . '/core/version.php';

        $this->tmpDir = sys_get_temp_dir() . '/gestalt-trust-' . uniqid();
        mkdir($this->tmpDir, 0777, true);
    }

    protected function tearDown(): void
    {
        if (is_dir($this->tmpDir)) {
            rmdir($this->tmpDir);
        }
        parent::tearDown();
    }

    public function testShippedPublicKeyIsWellFormed(): void
    {
        $this->assertTrue(
            defined('CMS_UPDATE_PUBLIC_KEY'),
            'CMS_UPDATE_PUBLIC_KEY must be defined in core/version.php'
        );
        $this->assertNotEmpty(
            CMS_UPDATE_PUBLIC_KEY,
            'A null public key switches signature verification off — never ship that.'
        );

        $raw = base64_decode((string) CMS_UPDATE_PUBLIC_KEY, true);

        $this->assertNotFalse($raw, 'public key must be strict base64');
        $this->assertSame(
            SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES,
            strlen((string) $raw),
            'ed25519 public keys are 32 bytes'
        );
    }

    /**
     * Audit 2026-11-28 (finding 6): the whole signature check sat inside
     * `if (!empty($publicKey))`. A build whose shipped constant was emptied and
     * whose site/config.php carries `'update.public_key' => ''` therefore used
     * the manifest unverified — and the manifest names the ZIP that gets
     * installed into the document root. Key resolution is now a rule with one
     * outcome: a key, or no manifest.
     */
    public function testTheConfiguredKeyWinsOverTheShippedConstant(): void
    {
        $this->assertSame(
            'a fork signing its own releases',
            Updater::manifestPublicKey('a fork signing its own releases'),
            'a deployment with its own signing key must be able to name it'
        );
    }

    public function testWithoutAConfiguredKeyTheShippedConstantIsUsed(): void
    {
        $this->assertSame((string) CMS_UPDATE_PUBLIC_KEY, Updater::manifestPublicKey(null));
    }

    public function testAnEmptyConfiguredKeyFallsBackToTheShippedKeyInsteadOfDisablingVerification(): void
    {
        $this->assertSame((string) CMS_UPDATE_PUBLIC_KEY, Updater::manifestPublicKey(''));
        $this->assertSame((string) CMS_UPDATE_PUBLIC_KEY, Updater::manifestPublicKey('   '));
    }

    /**
     * Source-of-record guard — same technique as
     * tests/api/UploadsPathContainmentTest.php. The null case (no shipped key,
     * no configured key) is a build-time state this checkout cannot produce, so
     * what can be pinned is the shape: verification is unconditional.
     */
    public function testVerificationIsNeverSkippedBecauseNoKeyWasConfigured(): void
    {
        // Comments stripped: this guard is about the code shape, and the fix
        // message explaining the old shape quotes it.
        $source = (string) php_strip_whitespace(BASE_PATH . '/core/update/updater.php');
        $this->assertNotSame('', $source, 'the updater source must be readable and valid PHP');

        $this->assertStringNotContainsString(
            'if (!empty($publicKey))',
            $source,
            'verification wrapped in a key-presence test is the fail-open shape this fix removed'
        );
        $this->assertStringContainsString(
            'self::manifestPublicKey(',
            $source,
            'fetchRemoteManifest() must resolve the key through manifestPublicKey() and refuse without one'
        );
    }

    public function testManifestSignedWithForeignKeyIsRejected(): void
    {
        if (!function_exists('sodium_crypto_sign_keypair')) {
            $this->markTestSkipped('sodium extension not available');
        }

        $manifest = json_encode([
            'version' => '99.9.9',
            'download_url' => 'https://evil.example/gestalt-99.9.9.zip',
            'sha256' => str_repeat('b', 64),
        ]);
        $signature = base64_encode(
            sodium_crypto_sign_detached((string) $manifest, sodium_crypto_sign_secretkey(sodium_crypto_sign_keypair()))
        );

        $this->assertFalse(
            Updater::verifyManifestSignature((string) $manifest, $signature, (string) CMS_UPDATE_PUBLIC_KEY),
            'a manifest signed with any other key must not pass the shipped trust anchor'
        );
    }

    public function testSelfUpdateIsOptInByDefault(): void
    {
        if ((bool) config('update.enabled', false)) {
            $this->markTestSkipped('local site/config.php enables self-update explicitly');
        }

        $reason = Updater::instance()->selfUpdateBlockedReason($this->tmpDir);

        $this->assertNotNull($reason, 'without update.enabled = true the updater must stay blocked');
        $this->assertStringContainsString('update.enabled', $reason);
    }

    public function testEnabledFlagAllowsSelfUpdateOnCleanInstallation(): void
    {
        $this->assertNull(
            Updater::instance()->selfUpdateBlockedReason($this->tmpDir, true),
            'an opt-in, non-git installation must be allowed'
        );
    }

    public function testNoSigningKeyInsideRepository(): void
    {
        $found = $this->findKeyFiles(BASE_PATH, 0);

        $this->assertSame(
            [],
            $found,
            'Secret signing keys must live outside the repository (bin/generate-update-keys.php)'
        );
    }

    /**
     * @return list<string> paths of *.key files below $dir (vendor/node_modules skipped)
     */
    private function findKeyFiles(string $dir, int $depth): array
    {
        if ($depth > 4 || !is_dir($dir)) {
            return [];
        }

        $keys = [];
        $skip = ['vendor', 'node_modules', '.git', '.cache', '.backups', 'dist'];

        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..' || in_array($entry, $skip, true)) {
                continue;
            }
            $path = $dir . '/' . $entry;
            if (is_dir($path)) {
                $keys = array_merge($keys, $this->findKeyFiles($path, $depth + 1));
            } elseif (str_ends_with($entry, '.key')) {
                $keys[] = $path;
            }
        }

        return $keys;
    }
}
