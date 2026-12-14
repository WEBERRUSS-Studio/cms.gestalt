<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - Draft Preview Tokens
 *
 * Signierte, kurzlebige Vorschau-Links für unveröffentlichte Einträge:
 * Das Panel erzeugt einen HMAC-Token, der Frontend-Router akzeptiert damit
 * genau einen Draft für begrenzte Zeit — ohne Session-Zwang im Frontend.
 *
 * Token-Format: "<expiry-unix>.<hmac-sha256>". Der Schlüssel liegt in
 * .cache/preview.key (wird bei Bedarf erzeugt; bewusst NICHT *.cache,
 * damit Cache-Aufräumen ihn nicht rotiert).
 *
 * Dateirechte: 0600. Die Datei liegt im Document-Root, ihr Schutz war bisher
 * die Server-Deny-Rule; der Modus ist die eigene Absicherung. Panel signiert
 * und Frontend verifizieren im selben PHP-User, 0644 war nur Bequemlichkeit
 * (Audit 2026-11-28, Finding 9). Ein vor dem Fix erzeugter 0644-Key wird beim
 * nächsten Lesen nachgezogen, sonst bliebe er für immer lesbar.
 */
class Preview
{
    /** Gültigkeitsdauer eines Vorschau-Links in Sekunden */
    public const TTL = 900;

    private static function key(): string
    {
        $dir = BASE_PATH . '/.cache';
        $file = $dir . '/preview.key';

        // Kein ungeschützter Read: der API-Error-Handler verwandelt Warnings
        // in 500er. Ein vom CLI erzeugter Key kann für den Web-User unlesbar sein.
        if (is_file($file) && is_readable($file)) {
            $key = @file_get_contents($file);
            if (is_string($key) && strlen($key) >= 32) {
                self::tightenMode($file);

                return $key;
            }
        }

        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $key = bin2hex(random_bytes(32));
        // Erst Modus setzen, dann schreiben: zwischen write und chmod läge die
        // Datei sonst kurz mit Umask-Rechten im Document-Root.
        if (!is_file($file)) {
            @touch($file);
        }
        @chmod($file, 0600);
        @file_put_contents($file, $key, LOCK_EX);
        self::tightenMode($file);

        return $key;
    }

    /**
     * Ensure the key file is owner-readable only — also for files created
     * before this rule existed.
     */
    private static function tightenMode(string $file): void
    {
        $perms = @fileperms($file);
        if ($perms !== false && ($perms & 0777) !== 0600) {
            @chmod($file, 0600);
        }
    }

    /**
     * Create a preview token for one specific entry.
     */
    public static function token(string $collection, string $slug, int $ttl = self::TTL): string
    {
        $expires = time() + $ttl;
        $sig = hash_hmac('sha256', $collection . '/' . $slug . '/' . $expires, self::key());

        return $expires . '.' . $sig;
    }

    /**
     * Validate a preview token against collection + slug.
     */
    public static function validate(string $collection, string $slug, ?string $token): bool
    {
        if (!is_string($token) || !preg_match('/^(\d+)\.([a-f0-9]{64})$/', $token, $m)) {
            return false;
        }
        if ((int) $m[1] < time()) {
            return false;
        }
        $expected = hash_hmac('sha256', $collection . '/' . $slug . '/' . $m[1], self::key());

        return hash_equals($expected, $m[2]);
    }

    /**
     * DES-07 — sign a DESIGN preview: slug + expiry, nothing else.
     *
     * The token reads "<slug>.<expiry>.<hmac-sha256>": the slug is plain
     * data made authoritative by the signature over `d1|slug|expiry` —
     * the `d1|` tag and the `|` separator put the payload out of reach of
     * the entry token's slash shape (manifest slugs are kebab-case, the
     * expiry is numeric), so one key file provably guards two doors.
     * The board rule: a preview token is not an auth token and must not
     * widen access.
     */
    public static function designToken(string $slug, int $ttl = self::TTL): string
    {
        $expires = time() + $ttl;
        $sig = hash_hmac('sha256', 'd1|' . $slug . '|' . $expires, self::key());

        return $slug . '.' . $expires . '.' . $sig;
    }

    /**
     * Verify a design preview token; answers the slug it was signed for,
     * null for anything else — expired, forged, or an entry token.
     */
    public static function validateDesignToken(?string $token): ?string
    {
        if (!is_string($token) || !preg_match('/^([a-z0-9]([a-z0-9-]*[a-z0-9])?)\.(\d+)\.([a-f0-9]{64})$/', $token, $m)) {
            return null;
        }
        if ((int) $m[3] < time()) {
            return null;
        }
        $expected = hash_hmac('sha256', 'd1|' . $m[1] . '|' . $m[3], self::key());

        return hash_equals($expected, $m[4]) ? $m[1] : null;
    }
}
