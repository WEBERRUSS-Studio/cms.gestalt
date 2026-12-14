#!/usr/bin/env bash
#
# SCA against a shrink-only baseline (SEC-08, assessment F9).
#
# Why a baseline file and not just the exit code: an advisory that is
# known-and-tolerated must be NAMED, not floored away — the house ratchet
# (tests/baselines/, cf. js-code-length.txt): a NEW finding reddens the job,
# and a STALE entry reddens it too, so the list only shrinks and never grows
# by silence.
#
# Policy floor — identical to bin/security-audit.sh (stated where the gate
# lives, so the two cannot drift):
#   composer: high, critical or NO severity ("not rated" blocks) — low and
#             medium report but do not enter the baseline.
#   npm:      high and critical only (npm audit --audit-level=high semantics).
#
# Advisory line grammar (tests/baselines/sca-advisories.txt):
#   composer|<package>|<advisoryId>|<severity>
#   npm|<package>|<severity>
# `#` lines are comments; order is irrelevant (both sides sort).
#
# Test hooks: --composer-json / --npm-json feed canned audit output instead
# of running the network tools (the owning test pins the diff logic offline);
# --baseline points at another baseline file.
set -u
cd "$(dirname "$0")/.."

BASELINE="tests/baselines/sca-advisories.txt"
COMPOSER_JSON=""
NPM_JSON=""

for arg in "$@"; do
    case "$arg" in
        --baseline=*) BASELINE="${arg#--baseline=}" ;;
        --composer-json=*) COMPOSER_JSON="${arg#--composer-json=}" ;;
        --npm-json=*) NPM_JSON="${arg#--npm-json=}" ;;
        *) echo "unknown argument: $arg" >&2; exit 2 ;;
    esac
done

if [ ! -f "$BASELINE" ]; then
    echo "baseline file missing: $BASELINE (an empty baseline means: nothing tolerated)" >&2
    exit 2
fi

CURRENT=$(mktemp)
trap 'rm -f "$CURRENT"' EXIT

# ── composer side ─────────────────────────────────────────────
if [ "$COMPOSER_JSON" = "" ]; then
    # audit exits non-zero when advisories exist — capture output either way.
    COMPOSER_JSON=$(mktemp)
    # --format=json, NOT --json: measured on Composer 2.x the audit command has
    # no --json flag — it exits 2 and an unchecked empty read would pass
    # vacuously (measured with the planted phpunit 12.5.21 lock, 2026-12-14).
    composer audit --locked --no-interaction --format=json >"$COMPOSER_JSON" 2>/dev/null
fi
php -r '
$json = json_decode((string) file_get_contents($argv[1]), true);
if (!is_array($json)) {
    fwrite(STDERR, "composer audit produced no parseable JSON — refusing to pass vacuously" . PHP_EOL);
    exit(99);
}
// Measured shape (Composer 2.x audit --format=json, planted phpunit 12.5.21
// lock, 2026-12-14): advisories is a MAP package => list of advisory objects,
// each carrying packageName/advisoryId/severity — NOT a flat list with a
// "package" key (that read produced composer|?|? lines, mutation-caught).
foreach ((array) ($json["advisories"] ?? []) as $package => $items) {
    foreach ((array) $items as $a) {
        $severity = (string) ($a["severity"] ?? "");
        if (in_array(strtolower($severity), ["low", "medium"], true)) {
            continue; // below the floor: reported, never baselined (bin/security-audit.sh policy)
        }
        echo "composer|" . (string) ($a["packageName"] ?? $package) . "|"
            . ($a["advisoryId"] ?? "?") . "|"
            . ($severity === "" ? "unrated" : $severity) . PHP_EOL;
    }
}
' "$COMPOSER_JSON" >>"$CURRENT" || exit 2

# ── npm side ──────────────────────────────────────────────────
if [ "$NPM_JSON" = "" ]; then
    NPM_JSON=$(mktemp)
    npm audit --json >"$NPM_JSON" 2>/dev/null
fi
php -r '
$json = json_decode((string) file_get_contents($argv[1]), true);
if (!is_array($json)) {
    fwrite(STDERR, "npm audit produced no parseable JSON — refusing to pass vacuously" . PHP_EOL);
    exit(99);
}
foreach ((array) ($json["vulnerabilities"] ?? []) as $name => $v) {
    $severity = strtolower((string) ($v["severity"] ?? ""));
    if (!in_array($severity, ["high", "critical"], true)) {
        continue;
    }
    echo "npm|" . (string) ($v["name"] ?? $name) . "|" . $severity . PHP_EOL;
}
' "$NPM_JSON" >>"$CURRENT" || exit 2

sort -u "$CURRENT" -o "$CURRENT"

# ── the ratchet: new reds, stale reds, the list only shrinks ──
BASE_SORTED=$(mktemp)
grep -Ev '^\s*(#|$)' "$BASELINE" | sort -u >"$BASE_SORTED"
trap 'rm -f "$CURRENT" "$BASE_SORTED"' EXIT

NEW=$(comm -23 "$CURRENT" "$BASE_SORTED")
STALE=$(comm -13 "$CURRENT" "$BASE_SORTED")
FAIL=0

if [ "$NEW" != "" ]; then
    echo "unbaselined advisories — fix the dependency, or add the named line to $BASELINE with a reason:"
    echo "$NEW" | sed 's/^/  NEW   /'
    FAIL=1
fi
if [ "$STALE" != "" ]; then
    echo "stale baseline entries — the advisory is gone, SHRINK the list:"
    echo "$STALE" | sed 's/^/  STALE /'
    FAIL=1
fi

if [ "$FAIL" = "0" ]; then
    echo "sca: $(wc -l <"$CURRENT" | tr -d ' ') blocking advisory/ies, all baselined; baseline $(wc -l <"$BASE_SORTED" | tr -d ' ') entries, none stale"
fi

exit "$FAIL"
