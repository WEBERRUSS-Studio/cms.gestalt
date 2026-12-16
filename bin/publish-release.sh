#!/usr/bin/env bash
#
# gestalt release publisher — build, sign, publish to the release platform.
#
# Usage:
#   bin/publish-release.sh [--channel stable|beta] [--notes-file FILE] [--dry-run]
#
# The version comes from core/version.php, the channel from that version: a
# pre-release (0.2.0-beta.1) is published to `beta`, anything else to `stable`.
# Which channel a release belongs to is decided here, once, at publish time —
# an installation only chooses which channels it reads (.agents/decisions/0032).
#
# Required environment:
#   RELEASE_PLATFORM_TOKEN   CI credential (`wic_…`) for the publish API
#   UPDATE_SIGNING_KEY_FILE  path to the ed25519 secret key  ─┐ exactly one of
#   UPDATE_SIGNING_KEY       the secret key itself (base64)  ─┘ these two
#   UPDATE_SIGNING_KEY_ID    key id registered on the platform (ws-YYYY-NN)
#
# Optional environment:
#   RELEASE_PLATFORM_URL     default https://releases.weberruss.studio
#   UPDATE_PRODUCT           default cms-gestalt
#   GITHUB_RUN_URL           recorded as immutable provenance on the release
#
# The secret key never lands in this repository and never in the artifact. It
# exists as a CI secret and, for a manual publish, as a file outside the
# webroot (bin/generate-update-keys.php).
#
set -euo pipefail

APP_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
PLATFORM="${RELEASE_PLATFORM_URL:-https://releases.weberruss.studio}"
PRODUCT="${UPDATE_PRODUCT:-cms-gestalt}"
API="$PLATFORM/api/v1"
TOKEN="${RELEASE_PLATFORM_TOKEN:-}"
KEY_ID="${UPDATE_SIGNING_KEY_ID:-}"
DRY_RUN=false
CHANNEL_OVERRIDE=""
NOTES_FILE=""

while [ $# -gt 0 ]; do
    case "$1" in
        --channel) CHANNEL_OVERRIDE="${2:-}"; shift 2 ;;
        --channel=*) CHANNEL_OVERRIDE="${1#*=}"; shift ;;
        --notes-file) NOTES_FILE="${2:-}"; shift 2 ;;
        --notes-file=*) NOTES_FILE="${1#*=}"; shift ;;
        --dry-run) DRY_RUN=true; shift ;;
        *) echo "unknown argument: $1" >&2; exit 1 ;;
    esac
done

fail() { echo "publish aborted: $*" >&2; exit 1; }

[ -n "$TOKEN" ] || fail "RELEASE_PLATFORM_TOKEN is not set — the publish API answers only to a CI credential (wic_…)"
[ -n "$KEY_ID" ] || fail "UPDATE_SIGNING_KEY_ID is not set — the platform key id must match the key pinned in every installation"

# The secret arrives either as a file or as an env value; either way it ends up
# in a 600 file. Only a file THIS script created is deleted on the way out — a
# key the operator passed by path outlives the run (measured on the first
# rehearsal: the old trap unlinked the operator's real key file at exit).
KEY_FILE=""
KEY_FILE_OURS=false
cleanup() { [ "$KEY_FILE_OURS" = true ] && rm -f "$KEY_FILE"; }
trap cleanup EXIT

if [ -n "${UPDATE_SIGNING_KEY_FILE:-}" ]; then
    KEY_FILE="$UPDATE_SIGNING_KEY_FILE"
elif [ -n "${UPDATE_SIGNING_KEY:-}" ]; then
    KEY_FILE="$(mktemp)"
    KEY_FILE_OURS=true
    chmod 600 "$KEY_FILE"
    printf '%s' "$UPDATE_SIGNING_KEY" > "$KEY_FILE"
else
    fail "neither UPDATE_SIGNING_KEY_FILE nor UPDATE_SIGNING_KEY is set — an unsigned artifact is refused by the platform and by every installation"
fi
[ -r "$KEY_FILE" ] || fail "cannot read the signing key: $KEY_FILE"

# Fail before the build, not after it: a wrong key file is the most likely
# mistake in this script and the cheapest one to catch.
KEY_BYTES="$(php -r 'echo strlen((string) base64_decode(trim((string) file_get_contents($argv[1])), true));' "$KEY_FILE")"
[ "$KEY_BYTES" = "64" ] || fail "$KEY_FILE is not a base64 ed25519 secret key (64 bytes after decoding) — bin/generate-update-keys.php"

# ── 1. What are we publishing ───────────────────────────────────────────
VERSION="$(php -r "require '$APP_DIR/core/version.php'; echo GESTALT_VERSION;")"
PHP_MIN="$(sed -n 's/.*"php": *">=\([0-9.]*\)".*/\1/p' "$APP_DIR/composer.json" | head -1)"
PHP_MIN="${PHP_MIN:-8.1}"

case "$VERSION" in
    *-*) CHANNEL="beta" ;;
    *)   CHANNEL="stable" ;;
esac
[ -n "$CHANNEL_OVERRIDE" ] && CHANNEL="$CHANNEL_OVERRIDE"

case "$CHANNEL" in
    stable|beta) ;;
    *) fail "channel must be stable or beta, got '$CHANNEL'" ;;
esac

# ── 2. Notes: the changelog section for this version ────────────────────
notes_from_changelog() {
    awk -v want="$VERSION" '
        /^## \[/ {
            line = $0
            gsub(/^## \[|\].*$/, "", line)
            inside = (line == want || line == "Unreleased")
            if (line == want) found = 1
            next
        }
        inside { print }
        END { if (!found) exit 0 }
    ' "$APP_DIR/changelog.md"
}

if [ -n "$NOTES_FILE" ]; then
    [ -r "$NOTES_FILE" ] || fail "cannot read --notes-file: $NOTES_FILE"
    NOTES="$(cat "$NOTES_FILE")"
else
    NOTES="$(notes_from_changelog)"
fi

# ── 3. Build and sign ──────────────────────────────────────────────────
BUILD_DIR="$(mktemp -d)"
trap 'cleanup; rm -rf "$BUILD_DIR"' EXIT
bash "$APP_DIR/bin/build-release.sh" "$BUILD_DIR" > /dev/null

ZIP="$(find "$BUILD_DIR" -maxdepth 1 -name 'gestalt-*.zip' | head -1)"
[ -n "$ZIP" ] || fail "bin/build-release.sh produced no ZIP"
FILENAME="$(basename "$ZIP")"

SIGNED="$(php "$APP_DIR/bin/sign-artifact.php" "$KEY_FILE" "$ZIP" "$KEY_ID")"
SHA256="$(printf '%s' "$SIGNED" | php -r 'echo json_decode(stream_get_contents(STDIN), true)["sha256"] ?? "";')"
[ -n "$SHA256" ] || fail "signing produced no digest"

echo "cms-gestalt $VERSION → $CHANNEL on $PLATFORM"
echo "  artifact: $FILENAME ($(du -h "$ZIP" | cut -f1))"
echo "  sha256:   $SHA256"
echo "  key:      $KEY_ID"
echo "  notes:    $(printf '%s' "$NOTES" | head -c 120 | tr '\n' ' ')…"

if [ "$DRY_RUN" = true ]; then
    echo "dry run: nothing was sent"
    exit 0
fi

# ── 4. The product exists? (created on first publish, 409 afterwards) ───
http() { # <method> <path> [json-body]
    local method="$1" path="$2" body="${3:-}"
    if [ -n "$body" ]; then
        curl -sS -o "$RESP_BODY" -w '%{http_code}' -X "$method" "$API$path" \
            -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' \
            --data "$body"
    else
        curl -sS -o "$RESP_BODY" -w '%{http_code}' -X "$method" "$API$path" \
            -H "Authorization: Bearer $TOKEN"
    fi
}

# json <dotted path> — read the last response body, e.g. `json data status`.
# (The private-era single-key version answered "Array" for any nested path —
# measured on the first rehearsal run.)
json() {
    php -r '
        $d = json_decode(file_get_contents($argv[1]), true);
        foreach (explode(".", $argv[2]) as $key) {
            if (!is_array($d) || !array_key_exists($key, $d)) { echo ""; exit; }
            $d = $d[$key];
        }
        echo is_string($d) || is_numeric($d) ? (string) $d : "";' "$RESP_BODY" "$1"; }

RESP_BODY="$(mktemp)"

PRODUCT_CODE="$(http GET "/publish/products/$PRODUCT")"
if [ "$PRODUCT_CODE" != "200" ]; then
    PRODUCT_CODE="$(http POST "/publish/products" "$(php -r '
        echo json_encode([
            "slug" => $argv[1],
            "name" => "cms.gestalt",
            "description" => "Flat-file CMS — Markdown content, no database",
            "platform" => "generic",
            "type" => "application",
        ]);' "$PRODUCT")")"
    case "$PRODUCT_CODE" in
        201|409) ;;  # created, or created by an earlier run
        *) fail "product could not be created (HTTP $PRODUCT_CODE): $(head -c 300 "$RESP_BODY")" ;;
    esac
fi

# ── 5. Draft release ───────────────────────────────────────────────────
PROVENANCE_TAG="v$VERSION"
PROVENANCE_COMMIT="$(git -C "$APP_DIR" rev-parse HEAD)"
PROVENANCE_RUN="${GITHUB_RUN_URL:-}"

RELEASE_BODY="$(php -r '
    $notes = stream_get_contents(STDIN);
    echo json_encode(array_filter([
        "version" => $argv[1],
        "channel" => $argv[2],
        "access_key" => "public",
        "release_notes" => trim($notes) !== "" ? trim($notes) : null,
        "minimum_requirements" => ["php" => ">=" . $argv[3]],
        "source_tag" => $argv[4],
        "source_commit" => $argv[5],
        "source_run_url" => ($argv[6] ?? "") !== "" ? $argv[6] : null,
    ], static fn($v) => $v !== null));' "$VERSION" "$CHANNEL" "$PHP_MIN" "$PROVENANCE_TAG" "$PROVENANCE_COMMIT" "$PROVENANCE_RUN" < <(printf '%s' "$NOTES"))"

RELEASE_CODE="$(http POST "/publish/products/$PRODUCT/releases" "$RELEASE_BODY")"

case "$RELEASE_CODE" in
    201) RELEASE_ID="$(json data.id)" ;;
    409)
        # This version is already on the platform — never silently publish twice.
        RELEASE_ID="$(php -r '
            $d = json_decode(file_get_contents($argv[1]), true);
            echo $d["data"]["id"] ?? "";' "$RESP_BODY")"
        if [ -z "$RELEASE_ID" ]; then
            # The 409 body names the conflict, not the release — ask the product.
            http GET "/publish/products/$PRODUCT" >/dev/null
            RELEASE_ID="$(php -r '
                $d = json_decode(file_get_contents($argv[1]), true);
                foreach ($d["data"]["releases"] ?? [] as $r) {
                    if (($r["version"] ?? null) === $argv[2]) { echo $r["id"]; break; }
                }' "$RESP_BODY" "$VERSION")"
        fi
        [ -n "$RELEASE_ID" ] || fail "version $VERSION already exists but its release id could not be read"
        http GET "/publish/releases/$RELEASE_ID" >/dev/null
        STATUS="$(json data.status)"
        [ "$STATUS" = "draft" ] || fail "release $RELEASE_ID is '$STATUS' — a published release is immutable, bump the version instead"
        ;;
    *) fail "release could not be created (HTTP $RELEASE_CODE): $(head -c 300 "$RESP_BODY")" ;;
esac

[ -n "$RELEASE_ID" ] || fail "the platform did not name the release it created"

# ── 6. Upload the artifact (the platform re-hashes and re-verifies) ─────
SIGNATURE_JSON="$(php -r '$d=json_decode(stream_get_contents(STDIN),true); echo json_encode(["key_id"=>$d["key_id"],"signature"=>$d["signature"]]);' < <(printf '%s' "$SIGNED"))"

UPLOAD_CODE="$(curl -sS -o "$RESP_BODY" -w '%{http_code}' -X PUT "$API/publish/releases/$RELEASE_ID/artifacts" \
    -H "Authorization: Bearer $TOKEN" \
    -F "file=@$ZIP;filename=$FILENAME" \
    -F "sha256=$SHA256" \
    -F "signature=$SIGNATURE_JSON")"

case "$UPLOAD_CODE" in
    200|201) ;;
    *) fail "artifact upload refused (HTTP $UPLOAD_CODE): $(head -c 300 "$RESP_BODY")" ;;
esac

# ── 7. Publish ─────────────────────────────────────────────────────────
PUBLISH_CODE="$(http POST "/publish/releases/$RELEASE_ID/publish")"
[ "$PUBLISH_CODE" = "200" ] || [ "$PUBLISH_CODE" = "201" ] \
    || fail "publish refused (HTTP $PUBLISH_CODE): $(head -c 300 "$RESP_BODY")"

echo ""
echo "published: $PRODUCT $VERSION ($CHANNEL) — release $RELEASE_ID"
echo "installed by: any cms.gestalt on the $CHANNEL channel whose pinned key is $KEY_ID"
echo ""
echo "One-time check for the first publish of a key:"
echo "  the public half of $KEY_ID must be in CMS_UPDATE_TRUSTED_KEYS (core/version.php),"
echo "  otherwise every installation sees the release and refuses the package."
