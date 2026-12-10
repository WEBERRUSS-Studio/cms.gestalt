<?php

declare(strict_types=1);

/**
 * The `api/` alias seam, made visible to the static analyser (ARCH-12).
 *
 * Decision 0038 kept `api/` out of the PHPStan paths for one stated reason:
 * the endpoints resolve Core and package classes through the global names that
 * `api/bootstrap.php` creates with `class_alias()`, and "no static config can
 * see [them] without mirroring the runtime bootstrap". A mirror is exactly what
 * this file is NOT. The seam is declared in one place — the array and the
 * literal `class_alias()` calls in `api/bootstrap.php` — so the analyser is
 * given that same declaration: this file reads that source text, takes the
 * names out of it, and registers the aliases before analysis. No list is copied
 * anywhere, so there is nothing to drift.
 *
 * Two things make that safe to rely on rather than merely convenient:
 *
 *  - `tests/core/ApiAliasSeamTest` pins the same declaration against
 *    `tests/baselines/api-alias-seam.txt` (the seam may only shrink), and
 *  - `tests/core/StaticAnalysisGateTest::testTheAnalyserSeesTheSameSeamAsTheBoundaryGate()`
 *    compares THIS reader with the boundary gate's reader, so a declaration
 *    that changes shape and blinds one of them fails the suite instead of
 *    quietly shrinking the analysed surface. If the reader did go blind at
 *    analysis time, the endpoints would light up with "class not found" errors
 *    — a loud failure, not a silent pass.
 *
 * Reading text rather than including `api/bootstrap.php` is deliberate: that
 * file starts a session, applies rate limiting and registers error handlers
 * (its own header says so), and analysis must not touch state — the same reason
 * `phpstan-bootstrap.php` takes "the safe half" only.
 *
 * Set `GESTALT_ALIAS_READER_ONLY` before requiring this file to get the names
 * without the side effect; that is how the gate test reads it.
 */

if (!function_exists('gestaltPhpstanAliasNames')) {
    /**
     * The names api/bootstrap.php aliases into the global namespace.
     *
     * @return list<string>
     */
    function gestaltPhpstanAliasNames(): array
    {
        $src = (string) file_get_contents(__DIR__ . '/api/bootstrap.php');
        $names = [];

        if (preg_match('/\$gestaltApiAliases\s*=\s*\[(.*?)\];/s', $src, $m)) {
            preg_match_all("/'([A-Za-z_][A-Za-z0-9_]*)'/", $m[1], $quoted);
            foreach ($quoted[1] as $name) {
                $names[$name] = true;
            }
        }
        if (preg_match_all('/class_alias\(\s*\'gestalt\\\\([A-Za-z0-9_]+)\'/', $src, $literal)) {
            foreach ($literal[1] as $name) {
                $names[$name] = true;
            }
        }

        $out = array_keys($names);
        sort($out);

        return $out;
    }
}

if (!defined('GESTALT_ALIAS_READER_ONLY')) {
    foreach (gestaltPhpstanAliasNames() as $alias) {
        if (class_exists('gestalt\\' . $alias, true) && !class_exists($alias, false)) {
            class_alias('gestalt\\' . $alias, $alias);
        }
    }
}
