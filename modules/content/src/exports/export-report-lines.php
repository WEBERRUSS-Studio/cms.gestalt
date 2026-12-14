<?php

declare(strict_types=1);

namespace gestalt;

/**
 * gestalt - export report lines (DES-05 companion, FileCohesion seam)
 *
 * The four verdict lines of `export:verify` — route reconciliation, media
 * integrity, the link check, live reconciliation — formatted one line per
 * class with counts and first offenders (EXIT-04 criterion 5). Moved
 * verbatim out of ExportVerifier when the collector (R3) pushed the file
 * over the 600-line ceiling: pure static formatting, no state, one reason
 * to change (what the report looks like) apart from the verifier's own
 * (what the checks decide). ExportVerifier calls every method here.
 */
class ExportReportLines
{
public const MAX_OFFENDERS = 10;



    /**
     * @param list<string> $missing
     * @param list<string> $extra
     *
     * @return array{ok: bool, lines: list<string>}
     */
    public static function reconcileLine(string $class, int $declared, array $missing, array $extra): array
    {
        $lines = [sprintf(
            '%s: %s — %d declared, %d present on disk',
            self::pad($class),
            ($missing === [] && $extra === []) ? 'OK' : 'FAIL',
            $declared,
            $declared - count($missing)
        )];
        foreach (self::offenders($missing) as $line) {
            $lines[] = '  missing: ' . $line;
        }
        foreach (self::offenders($extra) as $line) {
            $lines[] = '  extra:   ' . $line;
        }

        return ['ok' => $missing === [] && $extra === [], 'lines' => $lines];
    }

    /**
     * @param list<string> $problems
     *
     * @return array{ok: bool, lines: list<string>}
     */
    public static function integrityLine(string $class, int $total, int $verified, array $problems): array
    {
        $lines = [sprintf(
            '%s: %s — %d of %d entries verified (sha256 + bytes)',
            self::pad($class),
            $problems === [] ? 'OK' : 'FAIL',
            $verified,
            $total
        )];
        foreach (self::offenders($problems) as $line) {
            $lines[] = '  ' . $line;
        }

        return ['ok' => $problems === [], 'lines' => $lines];
    }

    /**
     * @param list<string> $unresolved
     *
     * @return array{ok: bool, lines: list<string>}
     */
    public static function linkLine(int $internal, int $resolved, int $external, int $boundary, array $unresolved): array
    {
        $lines = [sprintf(
            '%s: %s — %d of %d internal references resolve (%d boundary + %d external listed, not judged)',
            self::pad('links'),
            $unresolved === [] ? 'OK' : 'FAIL',
            $resolved,
            $internal,
            $boundary,
            $external
        )];
        foreach (self::offenders($unresolved) as $line) {
            $lines[] = '  unresolved: ' . $line;
        }

        return ['ok' => $unresolved === [], 'lines' => $lines];
    }

    /**
     * @param array<string, mixed> $manifest
     * @param array<string, mixed> $fresh
     *
     * @return array{ok: bool, lines: list<string>}
     */
    public static function liveLine(array $manifest, array $fresh): array
    {
        $pairs = [
            'routes' => [count($manifest['routes'] ?? []), count($fresh['routes'] ?? [])],
            'entries' => [self::entryCount($manifest), self::entryCount($fresh)],
            'media' => [count($manifest['media'] ?? []), count($fresh['media'] ?? [])],
        ];

        $divergences = [];
        foreach ($pairs as $name => [$want, $got]) {
            if ($want !== $got) {
                $divergences[] = $name . ': manifest ' . $want . ', live ' . $got;
            }
        }

        $lines = [sprintf(
            '%s: %s — routes %d, entries %d, media %d (manifest vs. a fresh inventory)',
            self::pad('live'),
            $divergences === [] ? 'OK' : 'FAIL',
            count($fresh['routes'] ?? []),
            self::entryCount($fresh),
            count($fresh['media'] ?? [])
        )];
        foreach ($divergences as $line) {
            $lines[] = '  diverged: ' . $line;
        }

        return ['ok' => $divergences === [], 'lines' => $lines];
    }

   private static function offenders(array $items): array
    {
        return array_slice($items, 0, self::MAX_OFFENDERS);
    }

   private static function entryCount(array $manifest): int
    {
        $total = 0;
        foreach ($manifest['collections'] ?? [] as $collection) {
            $total += (int) ($collection['entries'] ?? 0);
        }

        return $total;
    }

   private static function pad(string $class): string
    {
        return str_pad($class, 8, ' ', STR_PAD_RIGHT);
    }
}
