<?php

declare(strict_types=1);

namespace gestalt\utils;

/**
 * LegacyFormatReader — the FROZEN `=== field` reader (Decision 0050,
 * FORMAT-03, plan § 4).
 *
 * The migration converter reads the old format through this class: the
 * grammar and the semantics are verbatim the stack-phase fallback of
 * ContentReader (which delegates here during the stack — one copy, not
 * two). After FORMAT-04 removes that fallback, this reader is the only
 * copy of the `===` grammar left in the tree; the scanner tripwire pins
 * it as the grammar's sole home.
 *
 * Frozen is the contract: the read never changes again — a converter that
 * drifted from what the old runtime read would migrate content wrongly.
 * It is migration debt by design, not runtime debt: delete it once no
 * installation can hold old content (post-0.1.0-major, or when the
 * maintainer declares it).
 */
class LegacyFormatReader
{
    /**
     * The `=== field` grammar — after the hard cut (FORMAT-04) the only copy
     * left in the tree: the runtime reader's fallback is gone, the migration
     * converter reads through this class. The scanner pins the home rule.
     */
    private const BLOCKS = '/^===\s+(\w+)\s*\n(.*?)(?=\n*===\s+\w+|\z)/ms';

    /**
     * Read a `===` file into its field map.
     *
     * @param string $raw The file contents.
     * @return array<string,string> Field name (lowercased) => trimmed value.
     */
    public static function read(string $raw): array
    {
        $fields = [];
        if (preg_match_all(self::BLOCKS, $raw, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $fields[strtolower($match[1])] = trim($match[2]);
            }
        }

        return $fields;
    }
}
