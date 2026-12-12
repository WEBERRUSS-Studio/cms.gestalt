<?php

declare(strict_types=1);

namespace ProtectedMedia;

/**
 * protected-media — token service (MEDIA-03, Decision 0057).
 *
 * The signing service of the protected-media campaign: issue and verify
 * per-file signed URLs (the Preview token shape, `<expiry>.<hmac-sha256>`)
 * and manage revocable per-audience links (the family-link case: one link
 * per audience, expirable and revocable without rotating any file
 * signature).
 *
 * Structure mirrors the password gate: this facade is the public API and
 * the pure decisions; every byte lands through TokenState. HTTP lives at
 * the edges (the endpoint, media.php, is MEDIA-04; nothing here sends a
 * header). Deactivated means inert: the loader never reaches this lib when
 * the extension is off, and the endpoint answers 404 without it.
 */
final class TokenService
{
    /** verify() outcomes — the endpoint's response matrix keys off these. */
    public const VALID = 'valid';
    public const EXPIRED = 'expired';
    public const INVALID = 'invalid';

    /** The auth_mode vocabulary (spec § 5). */
    public const MODE_SIGNED = 'signed';
    public const MODE_SESSION = 'session';
    public const MODE_EITHER = 'either';

    /** TTL bounds for file links: 1 minute … 7 days (spec § 3). */
    public const TTL_MIN = 60;
    public const TTL_MAX = 604800;

    /**
     * Wire the service to this installation. Idempotent.
     *
     * @return void
     */
    public static function boot(string $extensionDir): void
    {
        TokenState::boot($extensionDir);
    }

    /**
     * Clear every memo. Tests only.
     *
     * @return void
     */
    public static function reset(): void
    {
        TokenState::reset();
    }

    /**
     * Replace the merged config wholesale. Tests only.
     *
     * @param array<string, mixed>|null $config
     * @return void
     */
    public static function useConfigForTests(?array $config): void
    {
        TokenState::useConfigForTests($config);
    }

    /**
     * Point every runtime write at a scratch directory. Tests only.
     *
     * @return void
     */
    public static function useRuntimeDirForTests(?string $dir): void
    {
        TokenState::useRuntimeDirForTests($dir);
    }

    /**
     * The merged config (defaults < committed < runtime < site).
     *
     * @return array<string, mixed>
     */
    public static function config(): array
    {
        return TokenState::config();
    }

    /**
     * The settings gate — one validator for every write path.
     *
     * @param array<string, mixed> $raw
     * @return array{ok: bool, errors?: list<string>, message?: string}
     */
    public static function updateConfig(array $raw): array
    {
        return TokenState::updateConfig($raw);
    }

    // ── Signing ─────────────────────────────────────────────────────────────

    /**
     * Sign one path: the `e`/`s` pair the endpoint puts into the URL
     * (`media.php?f=&e=&s=`). The signature binds the path to the expiry —
     * neither can be swapped without invalidating the other. The canonical
     * string is `path/expiry` (the Preview shape; the expiry is a decimal
     * integer, so the join is unambiguous) — pinned by the suite, not by
     * prose.
     *
     * @param int|null $ttl defaults to the config's link_ttl
     * @param int|null $now test seam — the expiry boundary is deterministic
     * @return array{e: int, s: string}|null null when the TTL is out of
     *          bounds or the key cannot be stored (fail closed)
     */
    public static function sign(string $path, ?int $ttl = null, ?int $now = null): ?array
    {
        $ttl ??= (int) self::config()['link_ttl'];
        if ($ttl < self::TTL_MIN || $ttl > self::TTL_MAX) {
            return null;
        }

        $key = TokenState::signingKey();
        if ($key === null) {
            return null;
        }

        $expiry = ($now ?? time()) + $ttl;
        $sig = hash_hmac('sha256', $path . '/' . $expiry, $key);

        return ['e' => $expiry, 's' => $sig];
    }

    /**
     * Verify one (path, e, s) triple. Order: shape → signature → expiry —
     * a tampered token that is also expired reports INVALID (403 upstream),
     * not EXPIRED (410); the de-indexing signal is reserved for well-formed
     * signatures. The signature check is constant-time (hash_equals).
     *
     * @param int|string $e the expiry as it arrives from the query string
     * @param int|null $now test seam
     * @return string VALID | EXPIRED | INVALID
     */
    public static function verify(string $path, int|string $e, string $s, ?int $now = null): string
    {
        if (!preg_match('/^\d+$/', (string) $e) || !preg_match('/^[a-f0-9]{64}$/', $s)) {
            return self::INVALID;
        }

        $key = TokenState::signingKey();
        if ($key === null) {
            return self::INVALID;
        }

        $expected = hash_hmac('sha256', $path . '/' . $e, $key);
        if (!hash_equals($expected, $s)) {
            return self::INVALID;
        }

        return ($now ?? time()) >= (int) $e ? self::EXPIRED : self::VALID;
    }

    /**
     * Rotate the signing key: every outstanding signed URL dies with it.
     *
     * @return array{ok: bool, message?: string}
     */
    public static function rotateKey(): array
    {
        return TokenState::rotateKey();
    }

    // ── Audience links ──────────────────────────────────────────────────────

    /**
     * Issue one revocable audience link. The token is returned ONCE and
     * stored as a hash only (argon2id via the house Auth::hash pattern) —
     * the plaintext never touches the state file.
     *
     * @param int|null $ttl defaults to the config cap; capped by it
     * @param int|null $now test seam
     * @return array{ok: bool, id?: string, token?: string, expires?: int, error?: string}
     */
    public static function createAudience(string $label, ?int $ttl = null, ?int $now = null): array
    {
        $label = trim($label);
        if ($label === '' || strlen($label) > 200) {
            return ['ok' => false, 'error' => 'An audience needs a label (1…200 bytes).'];
        }

        $cap = (int) self::config()['audience_ttl_max'];
        $ttl ??= $cap;
        if ($ttl < TokenState::AUDIENCE_TTL_MIN || $ttl > $cap) {
            return ['ok' => false, 'error' => 'Audience TTL must be between ' . TokenState::AUDIENCE_TTL_MIN . ' and ' . $cap . ' seconds.'];
        }

        $now ??= time();
        $id = bin2hex(random_bytes(8));
        $token = bin2hex(random_bytes(16));

        $store = TokenState::audienceStore();
        $store[$id] = [
            'label' => $label,
            'hash' => \gestalt\Auth::hash($token),
            'created' => $now,
            'expires' => $now + $ttl,
            'revoked' => false,
        ];

        $saved = TokenState::saveAudiences($store);
        if ($saved !== true) {
            return ['ok' => false, 'error' => $saved];
        }

        return ['ok' => true, 'id' => $id, 'token' => $token, 'expires' => $now + $ttl];
    }

    /**
     * The audience listing — labels and state, never hashes.
     *
     * @return list<array<string, mixed>>
     */
    public static function listAudiences(): array
    {
        $listed = [];
        foreach (TokenState::audienceStore() as $id => $record) {
            if (!is_array($record)) {
                continue;
            }
            unset($record['hash']);
            $record['id'] = (string) $id;
            $listed[] = $record;
        }

        return $listed;
    }

    /**
     * Revoke one audience: its links fail verification immediately; no file
     * signature is touched (the whole point of the audience store).
     *
     * @return array{ok: bool, error?: string}
     */
    public static function revokeAudience(string $id): array
    {
        $store = TokenState::audienceStore();
        if (!isset($store[$id]) || !is_array($store[$id])) {
            return ['ok' => false, 'error' => 'Unknown audience.'];
        }

        $store[$id]['revoked'] = true;
        $saved = TokenState::saveAudiences($store);

        return $saved === true ? ['ok' => true] : ['ok' => false, 'error' => $saved];
    }

    /**
     * Verify an audience token against the stored hashes. Revoked and
     * expired audiences fail; a match returns the record (id, label,
     * expires) — the endpoint (MEDIA-04) decides what a match grants.
     *
     * @param int|null $now test seam
     * @return array<string, mixed>|null
     */
    public static function verifyAudienceToken(string $token, ?int $now = null): ?array
    {
        if ($token === '') {
            return null;
        }

        $now ??= time();
        foreach (TokenState::audienceStore() as $id => $record) {
            if (!is_array($record)) {
                continue;
            }
            if (!empty($record['revoked']) || (int) ($record['expires'] ?? 0) <= $now) {
                continue;
            }
            if (is_string($record['hash'] ?? null) && password_verify($token, $record['hash'])) {
                return [
                    'id' => (string) $id,
                    'label' => (string) ($record['label'] ?? ''),
                    'expires' => (int) $record['expires'],
                ];
            }
        }

        return null;
    }

    // ── auth_mode decision ──────────────────────────────────────────────────

    /**
     * The one pure decision of the access layer (row acceptance 4): given
     * the configured mode and the facts of this request, is the reference
     * served? The endpoint (MEDIA-04) consumes it; an unknown mode fails
     * closed.
     */
    public static function resolveAccess(string $mode, bool $signatureOk, bool $gateAuthed): bool
    {
        return match ($mode) {
            self::MODE_SIGNED => $signatureOk,
            self::MODE_SESSION => $gateAuthed,
            self::MODE_EITHER => $signatureOk || $gateAuthed,
            default => false,
        };
    }

    /**
     * The read-only coupling to the password gate (row acceptance 4, named):
     * the gate answers through its own public API — this extension never
     * copies gate logic and never re-implements the stamp. When the gate is
     * not loaded there is no covered session, so the seam answers false and
     * session mode denies — fail closed, the honest answer. The endpoint's
     * wiring (MEDIA-04) owns making the seam real on a gated site.
     */
    public static function gateSessionAuthed(): bool
    {
        if (!class_exists('\PasswordGate\Gate')) {
            return false;
        }

        return \PasswordGate\Gate::sessionAuthed(\PasswordGate\Gate::config());
    }

    // ── Logging ─────────────────────────────────────────────────────────────

    /**
     * House-style log line. The core autoloader always provides gestalt\Log
     * in the contexts this extension runs in (the password gate's pattern).
     *
     * @param string $level
     * @param string $message
     * @param array<string, mixed>|null $context
     * @return void
     */
    public static function log(string $level, string $message, ?array $context = null): void
    {
        if (!class_exists('\gestalt\Log')) {
            return;
        }

        $message = '[ProtectedMedia] ' . $message;
        $context = $context ?? [];

        switch ($level) {
            case 'debug':
                \gestalt\Log::debug($message, $context);
                break;
            case 'warning':
                \gestalt\Log::warning($message, $context);
                break;
            case 'error':
                \gestalt\Log::error($message, $context);
                break;
            case 'critical':
                \gestalt\Log::critical($message, $context);
                break;
            default:
                \gestalt\Log::info($message, $context);
        }
    }

    /**
     * The decision log line — path and decision only. Row acceptance 5: no
     * log line carries signature material; the method's own signature is the
     * first guard, the suite's tripwire the second.
     *
     * @param array<string, mixed>|null $context extra facts (audience label,
     *        decision) — never a token, never a signature
     * @return void
     */
    public static function logDecision(string $path, string $decision, ?array $context = null): void
    {
        self::log('info', $decision . ' — ' . $path, $context);
    }
}