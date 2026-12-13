<?php

declare(strict_types=1);

namespace gestalt\utils;

/**
 * gestalt - field version tokens (Decision 0063)
 *
 * The strong write precondition for the content wire doors. Concurrency needs
 * a per-locale file token AND per-field fingerprints: the file token alone
 * would reject saves that change disjoint fields, and C55's silent
 * different-field merge is the behaviour this contract must not break — the
 * per-field map is what makes the collision test field-aware.
 *
 * The canonical serialization is defined exactly once, here: the stored field
 * map as ContentReader::read() returns it (strings, one file per locale),
 * unioned with the declared writable field names, sorted by name, each pair
 * hashed over `name␟value`. A field absent from the file carries a fixed
 * sentinel fingerprint, so "I loaded it empty" is a checkable claim. Key order
 * and trailing-newline variants cannot move the token; a real edit must.
 *
 * NOT the ETag machinery (`Etag::generate`, Decision 0052): that is a weak
 * GET-caching validator; this is a strong write precondition. The two never
 * meet.
 */
final class FieldVersion
{
    /** Fingerprint input for a field that is absent from the stored file. */
    private const ABSENT = "\x00__field_absent__";

    /** Core fields the entry write door (api/entries/update.php) can carry. */
    public const ENTRY_CORE_FIELDS = ['title', 'date', 'slug', 'excerpt', 'content', 'image', 'tags', 'status'];

    /** Core fields the page write door (api/pages/update.php) can carry. */
    public const PAGE_CORE_FIELDS = ['title', 'template', 'subtitle', 'content', 'blocks'];

    private function __construct()
    {
    }

    /**
     * The declared set for an entry: core write fields + blueprint fields.
     * Read doors and conflict answers compute over this one definition so the
     * field map the panel loaded and the map a 409 hands back cannot drift.
     *
     * @param array<string,mixed> $blueprintFields
     * @return list<string>
     */
    public static function declaredForEntry(array $blueprintFields): array
    {
        return array_merge(self::ENTRY_CORE_FIELDS, array_keys($blueprintFields));
    }

    /**
     * The declared set for a page: core write fields + blueprint names.
     *
     * @param list<string> $blueprintFieldNames
     * @return list<string>
     */
    public static function declaredForPage(array $blueprintFieldNames): array
    {
        return array_merge(self::PAGE_CORE_FIELDS, $blueprintFieldNames);
    }

    /**
     * The token pair for a stored field map.
     *
     * @param array<string,mixed> $stored  Fields as read from the file (values are used as stored).
     * @param list<string>        $declared Field names the write doors can carry (blueprint + structural).
     * @return array{token: string, fields: array<string,string>}
     */
    public static function compute(array $stored, array $declared = []): array
    {
        // Keys are lowercased on read (parseContentFile); the union follows the
        // same shape so client and disk maps compare name-for-name.
        $names = [];
        foreach (array_keys($stored) as $name) {
            $names[strtolower((string) $name)] = true;
        }
        foreach ($declared as $name) {
            $names[strtolower($name)] = true;
        }
        $names = array_keys($names);
        sort($names, SORT_STRING);

        $fields = [];
        foreach ($names as $name) {
            // Values as stored: the file shape is the canonical shape, so the
            // read door and the lock closure hash byte-identical inputs.
            $value = $stored[$name] ?? ($stored[self::originalCase($stored, $name)] ?? self::ABSENT);
            $fields[$name] = self::fingerprint($name, $value);
        }

        $parts = [];
        foreach ($names as $name) {
            $parts[] = $name . "\x1f" . $fields[$name];
        }

        return ['token' => hash('sha256', implode("\x1e", $parts)), 'fields' => $fields];
    }

    /**
     * The claim-aware per-field resolution (Decision 0063, three-way).
     *
     * For every field this call carries, three states meet: the value the
     * CALLER submits, the state the caller CLAIMS it loaded, and the state
     * DISK holds now. The rules are the git-style merge stated at field
     * level:
     *
     *   - submitted fingerprints the claim  → the caller did not change this
     *     field: it is DROPPED from the write and the disk value survives.
     *     This is what keeps C55 silent for full-form saves — a form that
     *     still shows someone else's newer value is not overwritten by the
     *     old one, and a stale-but-untouched field is not a conflict;
     *   - the caller changed it (submitted != claim) and disk equals the
     *     claim → this call's value applies (the only clean write);
     *   - the caller changed it and disk moved away from the claim too →
     *     BOTH writers changed the same field: the conflict, defined;
     *   - a submitted field the claim has no fingerprint for conflicts by
     *     construction — the claim cannot be checked against it.
     *
     * The absent/present directions are the same rule (the sentinel is just
     * another fingerprint). The declared set MUST be the one the read door
     * minted the claim over: a declared field absent from the file carries
     * its absent fingerprint on both sides only when both maps compute over
     * the same declaration — a differing declaration is a false conflict,
     * measured when the page doors first ran with an unshared declaration.
     *
     * @param array<string,mixed>   $incoming Field name => submitted value.
     * @param array<string,string>  $claim    Fingerprints as the caller loaded them.
     * @param array<string,mixed>   $disk     The freshly read stored field map.
     * @param list<string>          $declared The same declared set the read door used.
     * @return array{changed: array<string,mixed>, conflicting: list<string>}
     *         changed keeps the submitted keys and values; conflicting names are lowercased.
     */
    public static function resolve(array $incoming, array $claim, array $disk, array $declared = []): array
    {
        // Incoming names join the declaration: this call's fields all get a
        // disk fingerprint on the same footing as the declared ones.
        $diskFields = self::compute($disk, array_merge($declared, array_keys($incoming)))['fields'];
        $claimMap = array_change_key_case($claim, CASE_LOWER);

        $changed = [];
        $conflicting = [];
        foreach ($incoming as $name => $value) {
            $key = strtolower((string) $name);
            $claimFp = $claimMap[$key] ?? null;
            if ($claimFp === null) {
                $conflicting[] = $key;
                continue;
            }
            $submittedFp = self::fingerprint($key, $value);
            if ($submittedFp === $claimFp) {
                // Carried unchanged — the disk state wins for this field.
                continue;
            }
            $diskFp = $diskFields[$key] ?? null;
            if ($submittedFp === $diskFp) {
                // The disk already holds the submitted value: convergent
                // write (or a field the endpoint itself injected from the
                // fresh read) — no conflict, no rewrite.
                continue;
            }
            if ($diskFp !== $claimFp) {
                $conflicting[] = $key;
                continue;
            }
            $changed[$name] = $value;
        }

        return ['changed' => $changed, 'conflicting' => $conflicting];
    }

    /**
     * The canonical per-field fingerprint: the name, a unit separator, the
     * value as stored (arrays serialize deterministically, never to "Array").
     */
    public static function fingerprint(string $name, mixed $value): string
    {
        if (!is_string($value)) {
            $value = is_array($value) ? json_encode($value) : (string) $value;
        }

        return hash('sha256', $name . "\x1f" . $value);
    }

    /**
     * Parse and validate the wire precondition. Returns null when the shape
     * is not a well-formed claim — the endpoints turn that into the defined
     * 400; a well-formed but stale claim is not a parse failure.
     *
     * Two transports, one contract: the panel posts FormData (non-scalars
     * arrive JSON-stringified, api.js E32), an API client posts a JSON body
     * (the map arrives as a map). Both shapes are accepted; the VALUE shape
     * is validated identically.
     *
     * @return array{token: string, fields: array<string,string>}|null
     */
    public static function parsePrecondition(mixed $token, mixed $fields): ?array
    {
        if (!is_string($token) || preg_match('/^[0-9a-f]{64}$/', $token) !== 1) {
            return null;
        }
        if (is_string($fields)) {
            if ($fields === '') {
                return null;
            }
            $decoded = json_decode($fields, true);
            if (!is_array($decoded)) {
                return null;
            }
            $fields = $decoded;
        }
        if (!is_array($fields)) {
            return null;
        }
        $map = [];
        foreach ($fields as $name => $fp) {
            if (!is_string($name) || !is_string($fp) || preg_match('/^[0-9a-f]{64}$/', $fp) !== 1) {
                return null;
            }
            $map[strtolower($name)] = $fp;
        }

        if ($map === []) {
            // A claim that presents zero fingerprints is not a claim: the
            // read doors always mint a non-empty map, so an empty one means
            // the client is not carrying state it loaded.
            return null;
        }

        return ['token' => $token, 'fields' => $map];
    }

    /** The disk map may carry a differently-cased key than the lowercased name. */
    private static function originalCase(array $stored, string $lowered): string
    {
        foreach (array_keys($stored) as $name) {
            if (strtolower((string) $name) === $lowered) {
                return (string) $name;
            }
        }
        return $lowered;
    }
}
