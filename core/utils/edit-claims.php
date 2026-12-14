<?php

declare(strict_types=1);

namespace gestalt\utils;

use gestalt\Log;

/**
 * gestalt - editing claims (EDT-01, Decision 0074)
 *
 * Advisory presence: an open editor claims its document with a heartbeat,
 * and the claim answers exactly one question — who else is in here right
 * now. It never blocks or alters a save: Decision 0063's merge is and
 * stays the collision authority. A claim that stops heartbeating is gone
 * at TTL (default 90 s — three missed beats); a dead claim is deleted the
 * moment anyone touches the document's claims, so claims cannot litter
 * (the `.md.lock` lesson, decided at the design level: the whole store is
 * ONE file under `.cache/`, never a sidecar in the content tree).
 *
 * Shape: {CACHE_DIR}/edit-claims.json (the Cache shape: CACHE_DIR when
 * defined — the suite's scratch cache — else BASE_PATH/.cache)
 *        { "<type>:<id>": { "<user>": {"since": ts, "seen": ts} } }
 * Keys are `entry:<id>` / `page:<slug>` — opaque to the filesystem, so no
 * claim can name a path. Writes take an exclusive lock on the store file
 * (the withSiteConfigLock shape) — two tabs must not lose a claim to each
 * other.
 */
final class EditClaims
{
    /** Three missed 30 s heartbeats (Decision 0074 § 2); config `editClaim.ttl`. */
    public const DEFAULT_TTL = 90;

    /** The one store file's name. One file for all documents — litter is impossible. */
    private const STORE = 'edit-claims.json';

    public static function ttl(): int
    {
        $ttl = (int) app()->config('editClaim.ttl', self::DEFAULT_TTL);

        return $ttl > 0 ? $ttl : self::DEFAULT_TTL;
    }

    /**
     * Claim (or heartbeat) a document for a user.
     *
     * @param string $type     'entry' or 'page'.
     * @param string $id       Entry id or page slug — never a path.
     * @param string $user     The authenticated user's name.
     * @param bool   $takeover Break every OTHER user's live claim on this doc (logged).
     * @return array<string, array{since: int, seen: int}> The live claims, self included.
     */
    public static function claim(string $type, string $id, string $user, bool $takeover = false): array
    {
        $key = self::key($type, $id);
        if ($key === null || $user === '') {
            return [];
        }

        return self::mutate($key, static function (array $store) use ($key, $user, $takeover): array {
            $doc = $store[$key] ?? [];
            if ($takeover) {
                $broken = array_keys(array_diff_key($doc, [$user => true]));
                if ($broken !== []) {
                    // Presence informs; breaking a live claim is an operator-
                    // visible act and the managed service's audit trail wants
                    // its line (0074 § 4).
                    Log::info('Edit claim taken over', [
                        'document' => $key,
                        'by' => $user,
                        'broke' => $broken,
                    ]);
                }
                $doc = array_intersect_key($doc, [$user => true]);
            }

            $now = time();
            $doc[$user] = [
                'since' => $doc[$user]['since'] ?? $now,
                'seen' => $now,
            ];
            $store[$key] = $doc;

            return $store;
        });
    }

    /** Stop claiming. Missing a release is harmless — the TTL closes the seat. */
    public static function release(string $type, string $id, string $user): array
    {
        $key = self::key($type, $id);
        if ($key === null) {
            return [];
        }

        return self::mutate($key, static function (array $store) use ($key, $user): array {
            unset($store[$key][$user]);
            if (($store[$key] ?? []) === []) {
                unset($store[$key]);
            }

            return $store;
        });
    }

    /**
     * The live claims of one document, expired ones deleted on the way out
     * (the sweep is this read, not a daemon — 0074 § 2).
     *
     * @return array<string, array{since: int, seen: int}>
     */
    public static function view(string $type, string $id): array
    {
        $key = self::key($type, $id);
        if ($key === null) {
            return [];
        }

        return self::mutate($key, static fn (array $store): array => $store);
    }

    /**
     * Read-modify-write under an exclusive lock on the store file itself.
     *
     * Claims are advisory: an unwritable cache answers "no claims", loudly
     * logged — never a refused editor (the lock-unavailable sentence from
     * the content-write seam, same direction).
     *
     * @param callable(array): array $mutator
     * @return array<string, array{since: int, seen: int}> the document's live claims after the write
     */
    private static function mutate(string $key, callable $mutator): array
    {
        $path = self::path();
        @mkdir(dirname($path), 0755, true);

        // 'c+' — read AND write, never truncate: the read-modify-write is
        // the whole contract here (a write-only handle loses the previous
        // claims — measured, the reason this line carries a comment).
        $handle = @fopen($path, 'c+');
        if ($handle === false) {
            error_log('[gestalt] edit claims store unavailable: ' . $path);

            return [];
        }

        try {
            flock($handle, LOCK_EX);
            $raw = stream_get_contents($handle) ?: '';
            $decoded = json_decode($raw, true);
            $store = is_array($decoded) ? $decoded : [];
            self::prune($store);
            $store = $mutator($store);
            self::prune($store);

            ftruncate($handle, 0);
            rewind($handle);
            fwrite($handle, (string) json_encode($store, JSON_UNESCAPED_SLASHES));
            fflush($handle);
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }

        return $store[$key] ?? [];
    }

    /**
     * Drop expired claims everywhere and empty documents entirely — the
     * sweep is every touch of the store, not a daemon (0074 § 2).
     *
     * @param array<string, mixed> $store
     */
    private static function prune(array &$store): void
    {
        $cutoff = time() - self::ttl();

        foreach ($store as $key => $doc) {
            if (!is_array($doc)) {
                unset($store[$key]);
                continue;
            }
            foreach ($doc as $user => $claim) {
                if (!is_array($claim) || (int) ($claim['seen'] ?? 0) < $cutoff) {
                    unset($store[$key][$user]);
                }
            }
            if (($store[$key] ?? []) === []) {
                unset($store[$key]);
            }
        }
    }

    /**
     * The store key, or null when the pair is not claimable.
     *
     * ids/slugs are short tokens; anything shaped like a path or longer
     * noise is refused at the door — the store key is opaque, so this is
     * tidiness, not traversal defense (C23: a door never trusts its input).
     */
    private static function key(string $type, string $id): ?string
    {
        if (($type !== 'entry' && $type !== 'page') || $id === '') {
            return null;
        }
        if (!preg_match('/^[A-Za-z0-9._-]{1,128}$/', $id)) {
            return null;
        }

        return $type . ':' . $id;
    }

    /** The Cache seam's own sentence: CACHE_DIR is the single root. */
    private static function path(): string
    {
        $root = defined('CACHE_DIR') ? CACHE_DIR : BASE_PATH . '/.cache';

        return $root . '/' . self::STORE;
    }
}
