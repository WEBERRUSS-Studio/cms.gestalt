#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * gestalt — generate the ed25519 key pair that signs release artifacts.
 *
 * Usage: php bin/generate-update-keys.php [key-file]
 *   key-file  Where to store the SECRET key (default:
 *             ~/.config/gestalt/update-signing.key, chmod 600)
 *
 * The key has two uses and both must be told the same key id (ws-YYYY-NN):
 *   - the release platform registers the PUBLIC half, so its publishing API
 *     accepts signed artifacts and its download response can name the key;
 *   - every installation pins the PUBLIC half in CMS_UPDATE_TRUSTED_KEYS
 *     (core/version.php) — that map, not the platform, is what an update is
 *     trusted against (.agents/decisions/0027).
 *
 * The secret key must NEVER enter the repository or the webroot. It lives as a
 * CI secret of this repository (UPDATE_SIGNING_KEY) and nowhere else. Keep an
 * offline copy (password manager / printout) — if it is lost, existing
 * installations can never verify another update.
 */

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "CLI only.\n");
    exit(1);
}

if (!function_exists('sodium_crypto_sign_keypair')) {
    fwrite(STDERR, "The sodium extension is required (php-sodium).\n");
    exit(1);
}

$keyFile = $argv[1] ?? (getenv('HOME') ?: sys_get_temp_dir()) . '/.config/gestalt/update-signing.key';

if (file_exists($keyFile)) {
    fwrite(STDERR, "Refusing to overwrite existing key file: {$keyFile}\n");
    fwrite(STDERR, "Losing a signing key strands every installation — delete it manually if you really mean it.\n");
    exit(1);
}

$dir = dirname($keyFile);
if (!is_dir($dir) && !mkdir($dir, 0700, true)) {
    fwrite(STDERR, "Cannot create directory: {$dir}\n");
    exit(1);
}

$keyPair = sodium_crypto_sign_keypair();
$secretB64 = base64_encode(sodium_crypto_sign_secretkey($keyPair));
$publicB64 = base64_encode(sodium_crypto_sign_publickey($keyPair));

if (file_put_contents($keyFile, $secretB64 . "\n") === false) {
    fwrite(STDERR, "Cannot write key file: {$keyFile}\n");
    exit(1);
}
chmod($keyFile, 0600);

echo "Secret key written to: {$keyFile} (chmod 600)\n";
echo "\n";
echo "PUBLIC key — the same value goes to the platform and to every installation:\n";
echo "\n";
echo "    {$publicB64}\n";
echo "\n";
echo "Next steps (pick a key id first, e.g. ws-$(date +%Y-%m); it is written into every\n";
echo "release and every installation must be able to match it):\n";
echo "  1. Store an OFFLINE copy of {$keyFile} (password manager + backup).\n";
echo "  2. Register the public half on the release platform, under that key id.\n";
echo "  3. Pin the public half in core/version.php:\n";
echo "       define('CMS_UPDATE_TRUSTED_KEYS', ['ws-YYYY-MM' => '{$publicB64}']);\n";
echo "  4. Put the secret in the repository's CI secrets: UPDATE_SIGNING_KEY and\n";
echo "     UPDATE_SIGNING_KEY_ID — bin/publish-release.sh signs with them.\n";
