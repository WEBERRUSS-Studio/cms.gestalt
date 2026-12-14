<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - Artifact Verifier
 *
 * The last gate before a downloaded release ZIP is applied to a live
 * installation. Two independent proofs must hold, in this order:
 *
 * 1. The bytes are the bytes the platform described — SHA-256 over the file,
 *    compared against the digest the platform reported for that artifact.
 * 2. The digest was published by a key this installation trusts — the
 *    platform's Ed25519 signature, verified against a key pinned in the code.
 *
 * The signed message is the ASCII **hex digest**, not the ZIP itself. That is
 * the platform's contract (publishing/sign.php signs `hash_file()` output), and
 * it is why a mismatch between the two digests below is fatal rather than
 * curious: the signature attests to one specific digest string.
 *
 * There is no permissive path. A missing digest, an unknown key id, an absent
 * signature or a missing sodium extension all end the same way: refused.
 * (`.agents/decisions/0032-update-channel-is-the-release-platform.md`)
 */
class ArtifactVerifier
{
    /**
     * @param string             $zipPath        the downloaded package
     * @param string|null        $expectedSha256 hex digest as reported by the platform
     * @param array|null         $signature      {key_id: string, signature: base64}
     * @param array<string,string> $trustedKeys  pinned key_id => base64 public key
     * @return array{valid: bool, message: string, sha256: string|null}
     */
    public static function verify(
        string $zipPath,
        ?string $expectedSha256,
        ?array $signature,
        array $trustedKeys
    ): array {
        if (!is_file($zipPath)) {
            return self::fail('Update package is missing.', null);
        }

        $actual = hash_file('sha256', $zipPath);

        if ($actual === false) {
            return self::fail('Could not read the update package to verify it.', null);
        }

        if (!self::isHexDigest($expectedSha256)) {
            return self::fail(
                'The update platform reported no usable SHA-256 digest — update refused.',
                $actual
            );
        }

        if (!hash_equals(strtolower($expectedSha256), $actual)) {
            Log::warning('SHA-256 mismatch for the downloaded update package', [
                'expected' => $expectedSha256,
                'actual' => $actual,
            ]);

            return self::fail('Update package integrity check failed (SHA-256 hash mismatch).', $actual);
        }

        if ($trustedKeys === []) {
            return self::fail(
                'No update signing key is pinned in this installation (CMS_UPDATE_TRUSTED_KEYS) '
                . '— applying an update would mean trusting whoever served the file.',
                $actual
            );
        }

        $keyId = is_string($signature['key_id'] ?? null) ? $signature['key_id'] : '';
        $signatureValue = is_string($signature['signature'] ?? null) ? $signature['signature'] : '';

        if ($keyId === '' || $signatureValue === '') {
            return self::fail('The update package carries no signature — update refused.', $actual);
        }

        if (!array_key_exists($keyId, $trustedKeys)) {
            Log::warning('Update package was signed with a key this installation does not trust', [
                'key_id' => $keyId,
                'pinned' => array_keys($trustedKeys),
            ]);

            return self::fail(
                'Update package was signed with the key "' . $keyId . '", which this installation does not trust.',
                $actual
            );
        }

        if (!self::signatureIsValid($signatureValue, $actual, (string) $trustedKeys[$keyId])) {
            return self::fail('Update package signature is INVALID — update refused.', $actual);
        }

        return [
            'valid' => true,
            'message' => 'Package integrity and signature verified (key ' . $keyId . ').',
            'sha256' => $actual,
        ];
    }

    /**
     * One ed25519 verify over the hex digest. Kept separate so a test can drive
     * the exact bytes without a download in the way.
     */
    public static function signatureIsValid(string $signatureB64, string $hexSha256, string $publicKeyB64): bool
    {
        if (!function_exists('sodium_crypto_sign_verify_detached')) {
            Log::warning('sodium extension missing — cannot verify the update package signature');
            return false;
        }

        $signature = base64_decode($signatureB64, true);
        $publicKey = base64_decode($publicKeyB64, true);

        if ($signature === false || $publicKey === false
            || strlen($signature) !== SODIUM_CRYPTO_SIGN_BYTES
            || strlen($publicKey) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
            return false;
        }

        try {
            return sodium_crypto_sign_verify_detached($signature, $hexSha256, $publicKey);
        } catch (\SodiumException) {
            return false;
        }
    }

    /**
     * The keys this installation trusts: the config override (test/staging
     * injection seam), else the union of the code pin and the operator file
     * (Decision 0064).
     *
     * The union is keyed by key_id and fails closed on collision: a key_id in
     * both sources with identical material is trusted once; with different
     * material the id is refused — an operator file (or a config override)
     * shadowing the official pin with different bytes is a key-confusion
     * attempt, never silently honoured. The operator file is additive: it can
     * never remove or disable the code pin (0064 §4).
     *
     * @return array<string,string>
     */
    public static function trustedKeys(): array
    {
        $override = config(
            'update.trusted_keys',
            defined('CMS_UPDATE_TRUSTED_KEYS') ? constant('CMS_UPDATE_TRUSTED_KEYS') : null
        );

        $keys = self::wellFormedKeys(is_array($override) ? $override : []);
        $fileKeys = self::wellFormedKeys(self::readTrustFile());

        foreach ($fileKeys as $keyId => $publicKey) {
            if (isset($keys[$keyId])) {
                if (!hash_equals($keys[$keyId], $publicKey)) {
                    Log::warning(
                        'Update trust key_id collision between the code pin and the operator anchor — the id is refused',
                        ['key_id' => $keyId]
                    );
                    unset($keys[$keyId]);
                }

                continue;
            }

            $keys[$keyId] = $publicKey;
        }

        return $keys;
    }

    /**
     * Read the operator trust file (site/update-trust.php, Decision 0064).
     *
     * Missing file is the normal state — an empty map, silence. A malformed
     * file is logged and treated as empty: the anchor is additive, so a broken
     * operator file never takes the code pin's keys down with it, and it never
     * lets an unverifiable package in.
     *
     * @return array<array-key,mixed>
     */
    private static function readTrustFile(): array
    {
        if (!function_exists('site_update_trust_file')) {
            return [];
        }

        $file = site_update_trust_file();

        if (!is_file($file)) {
            return [];
        }

        if (!is_readable($file)) {
            Log::warning('Operator update-trust anchor is unreadable — ignored', ['file' => $file]);

            return [];
        }

        try {
            $contents = include $file;
        } catch (\Throwable $error) {
            Log::warning('Operator update-trust anchor is malformed — ignored', [
                'file' => $file,
                'error' => $error->getMessage(),
            ]);

            return [];
        }

        return is_array($contents) ? $contents : [];
    }

    /**
     * Keep only well-formed entries: a non-empty string key_id mapped to
     * strict base64 of exactly one ed25519 public key.
     *
     * @param array<array-key,mixed> $keys
     * @return array<string,string>
     */
    private static function wellFormedKeys(array $keys): array
    {
        $wellFormed = [];

        foreach ($keys as $keyId => $publicKey) {
            if (!is_string($keyId) || $keyId === '' || !is_string($publicKey)) {
                continue;
            }

            $raw = base64_decode($publicKey, true);

            if ($raw === false || strlen($raw) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
                continue;
            }

            $wellFormed[$keyId] = $publicKey;
        }

        return $wellFormed;
    }

    private static function isHexDigest(?string $value): bool
    {
        return is_string($value) && preg_match('/^[0-9a-f]{64}$/i', $value) === 1;
    }

    /**
     * @return array{valid: bool, message: string, sha256: string|null}
     */
    private static function fail(string $message, ?string $sha256): array
    {
        return ['valid' => false, 'message' => $message, 'sha256' => $sha256];
    }
}
