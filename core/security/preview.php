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
                return $key;
            }
        }

        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $key = bin2hex(random_bytes(32));
        // 0644: CLI-Prozesse (Tests) müssen den web-erzeugten Key lesen können.
        // Der Key schützt nur kurzlebige Draft-Vorschauen — kein hohes Geheimnis.
        @file_put_contents($file, $key);
        @chmod($file, 0644);

        return $key;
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
}
