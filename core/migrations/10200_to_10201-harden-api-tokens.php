<?php

declare(strict_types=1);

use gestalt\Log;

/**
 * Migration 10200 → 10201: API-Token-Datei hart absichern.
 *
 * API-Tokens liegen als JSON unter content/api_tokens.json. Version 1.2.0 setzt
 * die Datei beim Schreiben auf 0600 — Dateien, die von einer älteren Installation
 * (oder einem PHP-Prozess mit weiter Umask) stammen, können weiterhin 0644 sein
 * und damit für andere Accounts auf dem Host lesbar. Diese Migration zieht die
 * Rechte nach und ist idempotent: korrekte Rechte sind ein No-op.
 *
 * Vorlage für alle Migrationen — Konvention und Regeln:
 * die Migrations-Notiz in der Ops-Zone (nicht in diesem Baum)
 *
 * Notiert 2026-11-26 (Decision 0023, superseding 0022): this migration's window
 * (10200 → 10201) is unreachable under the 0.x line (0.1.0 = code 100), and the
 * date to settle it now has a name — the publish of v0.1.0, which IS the first
 * public release. Kept until then as the reference implementation of a migration:
 * a fresh 0.1.0 install runs no migration anyway (from == to), and current code
 * already chmods api_tokens.json to 0600 on every write, so deleting it later
 * loses no protection. Re-point it (100 → next code) or delete it at that act.
 */

return function (string $basePath): void {
    $tokensFile = $basePath . DIRECTORY_SEPARATOR . 'content' . DIRECTORY_SEPARATOR . 'api_tokens.json';

    if (!is_file($tokensFile)) {
        return; // nothing issued yet — nothing to harden
    }

    clearstatcache(true, $tokensFile);
    $mode = fileperms($tokensFile);

    if ($mode === false || ($mode & 0o077) === 0) {
        return; // already 0600/0700 — no write, no log noise
    }

    if (!@chmod($tokensFile, 0600)) {
        throw new \RuntimeException(sprintf(
            'Could not chmod %s to 0600 (owner mismatch? check who runs PHP).',
            $tokensFile
        ));
    }

    Log::info('api_tokens.json permissions set to 0600', ['file' => $tokensFile, 'previous_mode' => decoct($mode & 0o777)]);
};
