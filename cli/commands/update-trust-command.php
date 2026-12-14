<?php

declare(strict_types=1);

namespace gestalt\CLI;

use gestalt\Log;

/**
 * The update-trust:* command set (Decision 0064) — the operator half of the
 * update trust anchor.
 *
 * The anchor is the union of the code pin (CMS_UPDATE_TRUSTED_KEYS) and this
 * operator-owned file, site/update-trust.php. The CLI is its ONLY writer: the
 * panel has no path to the file (same property — not invariant — 0060 relied
 * on for site/managed.php), and the shipped server rules already deny serving
 * it (Apache `site/.*\.php$`, nginx `^~ /site/`).
 *
 * Every mutation validates before writing, copies the file aside into
 * .backups/ before every write (0064 §2), and logs one line per write (0060
 * E5's shape). `remove` refuses while the id is also pinned in the code — the
 * operator file is additive and can never disable the official anchor.
 */

/** Read the operator anchor map, logging and returning [] when malformed. */
function update_trust_read(string $file): array
{
    if (!is_file($file)) {
        return [];
    }

    if (!is_readable($file)) {
        Log::warning('Operator update-trust anchor is unreadable — treated as empty', ['file' => $file]);

        return [];
    }

    try {
        $contents = include $file;
    } catch (\Throwable $error) {
        Log::warning('Operator update-trust anchor is malformed — treated as empty', [
            'file' => $file,
            'error' => $error->getMessage(),
        ]);

        return [];
    }

    return is_array($contents) ? $contents : [];
}

/** The file's contents, ready for atomicFilePutContents(). */
function update_trust_render(array $keys): string
{
    $lines = [
        "<?php\n",
        "// Operator update-trust anchor (Decision 0064) — written only by\n",
        "// cli/gestalt update-trust:add | remove. The file joins the union of\n",
        "// CMS_UPDATE_TRUSTED_KEYS; a key_id collision with different material\n",
        "// fails closed. Never served: Apache denies site/*.php, nginx /site/.\n",
        "// Public keys are not secret; the file is installation state and joins\n",
        "// the backup (bin/backup.sh, OPR-02).\n",
        "return ",
        var_export($keys, true),
        ";\n",
    ];

    return implode('', $lines);
}

/** One ed25519 public-key check: strict base64 of exactly 32 bytes. */
function update_trust_key_is_valid(string $publicKeyB64): bool
{
    if (!function_exists('sodium_crypto_sign_verify_detached')) {
        // Without sodium the verifier refuses everything anyway; a key that
        // cannot even be shape-checked here must not be written.
        return false;
    }

    $raw = base64_decode($publicKeyB64, true);

    return $raw !== false && strlen($raw) === SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES;
}

/** The code pin's ids, read the same way the verifier reads them. */
function update_trust_code_pin_ids(): array
{
    $pin = defined('CMS_UPDATE_TRUSTED_KEYS') ? constant('CMS_UPDATE_TRUSTED_KEYS') : [];

    return is_array($pin) ? array_keys($pin) : [];
}

/** Backup the current anchor before a write (0064 §2). */
function update_trust_backup(string $file): void
{
    if (!is_file($file)) {
        return;
    }

    $dir = BASE_PATH . '/.backups/update-trust';

    if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
        return; // The write itself reports failures; the backup is best-effort.
    }

    @copy($file, $dir . '/update-trust.' . date('Ymd-His') . '.' . getmypid() . '.php');
}

/** update-trust:list — the operator anchor's contents. */
class UpdateTrustListCommand extends Command
{
    public function getName(): string
    {
        return 'update-trust:list';
    }

    public function getDescription(): string
    {
        return 'Show the operator trust anchor (key_id => public key, site/update-trust.php)';
    }

    public function execute(array $args, Console $console): int
    {
        self::parse($args);

        $file = site_update_trust_file();
        $keys = update_trust_read($file);
        $codePin = update_trust_code_pin_ids();

        $console->info('File: ' . $file . (is_file($file) ? '' : ' (absent — no operator keys)'));

        foreach ($keys as $keyId => $publicKey) {
            $collision = in_array($keyId, $codePin, true);
            $console->info(sprintf(
                '  %s => %s%s',
                $keyId,
                $publicKey,
                $collision ? '  [also pinned in the code — identical material required]' : ''
            ));
        }

        return 0;
    }
}

/** update-trust:add <key_id> <base64-pubkey> — add an operator key. */
class UpdateTrustAddCommand extends Command
{
    public function getName(): string
    {
        return 'update-trust:add';
    }

    public function getDescription(): string
    {
        return 'Pin an additional signing key for this installation (validates, backs up, logs)';
    }

    public function execute(array $args, Console $console): int
    {
        [$positional] = self::parse($args);

        if (count($positional) !== 2) {
            $console->error('Usage: update-trust:add <key_id> <base64-pubkey>');

            return 1;
        }

        [$keyId, $publicKey] = $positional;

        if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*$/', $keyId)) {
            $console->error('The key_id may contain letters, digits, dot, dash and underscore only.');

            return 1;
        }

        if (!update_trust_key_is_valid($publicKey)) {
            $console->error(
                'Not a base64 ed25519 public key (32 bytes after decoding). '
                . 'bin/generate-update-keys.php prints the public half.'
            );

            return 1;
        }

        $file = site_update_trust_file();
        $keys = update_trust_read($file);

        if (isset($keys[$keyId])) {
            if (hash_equals($keys[$keyId], $publicKey)) {
                $console->info("Key {$keyId} is already pinned with the same material — nothing written.");

                return 0;
            }

            $console->error("Key {$keyId} is already pinned with DIFFERENT material — refusing to overwrite.");
            $console->error('Retire it with update-trust:remove ' . $keyId . ' first (rotation overlap, 0032).');

            return 1;
        }

        if (in_array($keyId, update_trust_code_pin_ids(), true)) {
            $console->error(
                "Key {$keyId} is pinned in the code (CMS_UPDATE_TRUSTED_KEYS). The operator file "
                . 'cannot shadow the official anchor — a collision fails closed (Decision 0064 §3).'
            );

            return 1;
        }

        $keys[$keyId] = $publicKey;
        ksort($keys);

        update_trust_backup($file);

        if (atomicFilePutContents($file, update_trust_render($keys)) === false) {
            $console->error("Could not write {$file} — check the site/ directory is writable.");

            return 1;
        }

        Log::info('Operator update-trust key added', ['key_id' => $keyId, 'file' => $file]);
        $console->info("Key {$keyId} pinned — it joins the trusted union for this installation.");
        $console->info('Rotation rule: pin the incoming key BEFORE a release signed with it arrives.');

        return 0;
    }
}

/** update-trust:remove <key_id> — retire an operator key. */
class UpdateTrustRemoveCommand extends Command
{
    public function getName(): string
    {
        return 'update-trust:remove';
    }

    public function getDescription(): string
    {
        return 'Retire an operator-pinned key (refused while the code also pins the id)';
    }

    public function execute(array $args, Console $console): int
    {
        [$positional] = self::parse($args);

        if (count($positional) !== 1) {
            $console->error('Usage: update-trust:remove <key_id>');

            return 1;
        }

        [$keyId] = $positional;
        $file = site_update_trust_file();
        $keys = update_trust_read($file);

        if (!isset($keys[$keyId])) {
            $console->info("Key {$keyId} is not pinned in the operator file — nothing to remove.");

            return 0;
        }

        if (in_array($keyId, update_trust_code_pin_ids(), true)) {
            $console->error(
                "Key {$keyId} is also pinned in the code — the operator file cannot remove or "
                . 'disable the official anchor (0064 §4, no suppression).'
            );

            return 1;
        }

        unset($keys[$keyId]);

        update_trust_backup($file);

        if (empty($keys)) {
            if (!@unlink($file)) {
                $console->error("Could not remove {$file} — check the site/ directory is writable.");

                return 1;
            }

            Log::info('Operator update-trust key removed, file now absent', ['key_id' => $keyId]);
            $console->info("Key {$keyId} removed — the anchor file is now absent (code pin stands alone).");

            return 0;
        }

        if (atomicFilePutContents($file, update_trust_render($keys)) === false) {
            $console->error("Could not write {$file} — check the site/ directory is writable.");

            return 1;
        }

        Log::info('Operator update-trust key removed', ['key_id' => $keyId, 'file' => $file]);
        $console->info("Key {$keyId} removed from the operator anchor.");
        $console->info('Rotation rule: remove an outgoing key only after the overlap has closed.');

        return 0;
    }
}
