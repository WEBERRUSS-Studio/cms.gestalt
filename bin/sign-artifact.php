#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * gestalt — sign a release artifact for a GitHub Releases metadata asset.
 *
 * Usage: php bin/sign-artifact.php <secret-key-file> <artifact> [key-id]
 *
 *   secret-key-file  Secret key from bin/generate-update-keys.php (base64, chmod 600)
 *   artifact         The release ZIP to sign
 *   key-id           Identifier pinned in CMS_UPDATE_TRUSTED_KEYS (default: $UPDATE_SIGNING_KEY_ID)
 *
 * Prints one line of JSON on stdout:
 *   {"key_id":"ws-2026-05","sha256":"<hex>","signature":"<base64>"}
 *
 * The signed message is the artifact's hex SHA-256 — the exact message
 * gestalt\ArtifactVerifier verifies. Signing the ZIP bytes instead would
 * produce a signature that every installation refuses.
 *
 * Nothing about this writes to GitHub; bin/publish-release.sh combines this
 * output with the release version and requirements in the `.sig.json` asset.
 */

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "CLI only.\n");
    exit(1);
}

[$script, $keyFile, $artifact] = array_pad($argv, 3, null);
$keyId = $argv[3] ?? (getenv('UPDATE_SIGNING_KEY_ID') ?: null);

if ($keyFile === null || $artifact === null) {
    fwrite(STDERR, "Usage: php bin/sign-artifact.php <secret-key-file> <artifact> [key-id]\n");
    exit(1);
}

if (!function_exists('sodium_crypto_sign_detached')) {
    fwrite(STDERR, "The sodium extension is required (php-sodium).\n");
    exit(1);
}

if (!is_string($keyId) || $keyId === '') {
    fwrite(STDERR, "No key id: pass it as the third argument or set UPDATE_SIGNING_KEY_ID.\n");
    fwrite(STDERR, "The id must match the key pinned in every installation, otherwise every\n");
    fwrite(STDERR, "installation refuses the package: it selects the pinned key by id.\n");
    exit(1);
}

if (!is_file($artifact)) {
    fwrite(STDERR, "Artifact not found: {$artifact}\n");
    exit(1);
}

$secretB64 = trim((string) @file_get_contents($keyFile));
$secret = $secretB64 === '' ? false : base64_decode($secretB64, true);

if ($secret === false || strlen($secret) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
    fwrite(STDERR, "{$keyFile} is not a base64 ed25519 secret key (64 bytes after decoding).\n");
    fwrite(STDERR, "Generate one with bin/generate-update-keys.php — and keep it out of this repository.\n");
    exit(1);
}

$sha256 = hash_file('sha256', $artifact);

if ($sha256 === false) {
    fwrite(STDERR, "Could not read the artifact: {$artifact}\n");
    exit(1);
}

$signature = base64_encode(sodium_crypto_sign_detached($sha256, $secret));

echo json_encode([
    'key_id' => $keyId,
    'sha256' => $sha256,
    'signature' => $signature,
], JSON_UNESCAPED_SLASHES), "\n";
