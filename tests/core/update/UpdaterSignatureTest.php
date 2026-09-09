<?php

declare(strict_types=1);

namespace gestalt\tests\core\update;

use gestalt\Updater;
use gestalt\tests\TestCase;

/**
 * Manifest-Signaturprüfung (ed25519 via sodium).
 *
 * Kerninvariante: Nur ein mit dem passenden Secret Key signiertes Manifest
 * passiert die Prüfung — Manipulation an Manifest, Signatur oder Key ⇒ false.
 */
class UpdaterSignatureTest extends TestCase
{
    private string $secretKey;
    private string $publicKeyB64;
    private string $manifest;
    private string $signatureB64;

    protected function setUp(): void
    {
        parent::setUp();

        if (!function_exists('sodium_crypto_sign_keypair')) {
            $this->markTestSkipped('sodium extension not available');
        }

        $keyPair = sodium_crypto_sign_keypair();
        $this->secretKey = sodium_crypto_sign_secretkey($keyPair);
        $this->publicKeyB64 = base64_encode(sodium_crypto_sign_publickey($keyPair));

        $this->manifest = json_encode([
            'version' => '9.9.9',
            'download_url' => 'https://updates.gestalt.page/releases/gestalt-9.9.9.zip',
            'sha256' => str_repeat('a', 64),
        ]);
        $this->signatureB64 = base64_encode(
            sodium_crypto_sign_detached($this->manifest, $this->secretKey)
        );
    }

    public function testValidSignaturePasses(): void
    {
        $this->assertTrue(
            Updater::verifyManifestSignature($this->manifest, $this->signatureB64, $this->publicKeyB64)
        );
    }

    public function testTamperedManifestFails(): void
    {
        $tampered = str_replace('9.9.9', '9.9.8', $this->manifest);

        $this->assertFalse(
            Updater::verifyManifestSignature($tampered, $this->signatureB64, $this->publicKeyB64)
        );
    }

    public function testWrongPublicKeyFails(): void
    {
        $otherKey = base64_encode(sodium_crypto_sign_publickey(sodium_crypto_sign_keypair()));

        $this->assertFalse(
            Updater::verifyManifestSignature($this->manifest, $this->signatureB64, $otherKey)
        );
    }

    public function testGarbageSignatureFails(): void
    {
        $this->assertFalse(
            Updater::verifyManifestSignature($this->manifest, 'not-base64!!!', $this->publicKeyB64)
        );
        $this->assertFalse(
            Updater::verifyManifestSignature($this->manifest, base64_encode('too short'), $this->publicKeyB64)
        );
    }

    public function testGarbagePublicKeyFails(): void
    {
        $this->assertFalse(
            Updater::verifyManifestSignature($this->manifest, $this->signatureB64, 'not-base64!!!')
        );
        $this->assertFalse(
            Updater::verifyManifestSignature($this->manifest, $this->signatureB64, base64_encode('short'))
        );
    }

    public function testSignManifestScriptOutputVerifies(): void
    {
        // Round-trip through the actual CLI tooling: sign-manifest.php output
        // must verify with verifyManifestSignature().
        $tmpDir = sys_get_temp_dir() . '/gestalt-sig-' . uniqid();
        mkdir($tmpDir, 0700, true);
        $keyFile = $tmpDir . '/key';
        $manifestFile = $tmpDir . '/manifest.json';
        file_put_contents($keyFile, base64_encode($this->secretKey) . "\n");
        file_put_contents($manifestFile, $this->manifest);

        exec(
            'php ' . escapeshellarg(BASE_PATH . '/bin/sign-manifest.php') . ' '
            . escapeshellarg($keyFile) . ' ' . escapeshellarg($manifestFile) . ' 2>&1',
            $output,
            $exitCode
        );

        $this->assertSame(0, $exitCode, implode("\n", $output));
        $sig = trim((string) file_get_contents($manifestFile . '.sig'));
        $this->assertTrue(
            Updater::verifyManifestSignature($this->manifest, $sig, $this->publicKeyB64)
        );

        unlink($manifestFile . '.sig');
        unlink($manifestFile);
        unlink($keyFile);
        rmdir($tmpDir);
    }
}
