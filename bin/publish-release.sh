#!/usr/bin/env bash
#
# gestalt release publisher — build, sign, publish to GitHub Releases.
#
# Usage:
#   bin/publish-release.sh [--channel stable|beta] [--notes-file FILE] [--dry-run]
#
# The version comes from core/version.php. A SemVer pre-release is a beta
# release; any other version is stable. The channel is fixed by the tag.
#
# Required environment:
#   GITHUB_TOKEN or GH_TOKEN   token with contents:write for the repository
#   GITHUB_REPOSITORY          owner/repository (default: WEBERRUSS-Studio/cms.gestalt)
#   UPDATE_SIGNING_KEY_FILE    path to the ed25519 secret key  ─┐ exactly one of
#   UPDATE_SIGNING_KEY         the secret key itself (base64)  ─┘ these two
#   UPDATE_SIGNING_KEY_ID      key id pinned in CMS_UPDATE_TRUSTED_KEYS
#
# Optional environment:
#   GITHUB_API_URL             default https://api.github.com
#   GITHUB_RUN_URL             recorded in the release notes as provenance
#
# The release contains two assets: gestalt-<version>.zip and its sibling
# gestalt-<version>.zip.sig.json. The metadata carries the digest, key id,
# Ed25519 signature and minimum requirements. The secret key never enters the
# repository or either asset.
#
set -euo pipefail

APP_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
REPOSITORY="${GITHUB_REPOSITORY:-WEBERRUSS-Studio/cms.gestalt}"
API="${GITHUB_API_URL:-https://api.github.com}"
API="${API%/}"
TOKEN="${GITHUB_TOKEN:-${GH_TOKEN:-}}"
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

[[ "$REPOSITORY" =~ ^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$ ]] \
    || fail "GITHUB_REPOSITORY must be owner/repository"
[ -n "$TOKEN" ] || fail "GITHUB_TOKEN (or GH_TOKEN) is not set — GitHub requires contents:write"
[ -n "$KEY_ID" ] || fail "UPDATE_SIGNING_KEY_ID is not set — use the key id pinned in every installation"

# The secret arrives either as a file or as an env value; either way it ends up
# in a 600 file. Only a file THIS script created is deleted on the way out.
KEY_FILE=""
KEY_FILE_OURS=false
cleanup() {
    if [ "$KEY_FILE_OURS" = true ]; then
        rm -f "$KEY_FILE"
    fi
}
trap cleanup EXIT

if [ -n "${UPDATE_SIGNING_KEY_FILE:-}" ]; then
    KEY_FILE="$UPDATE_SIGNING_KEY_FILE"
elif [ -n "${UPDATE_SIGNING_KEY:-}" ]; then
    KEY_FILE="$(mktemp)"
    KEY_FILE_OURS=true
    chmod 600 "$KEY_FILE"
    printf '%s' "$UPDATE_SIGNING_KEY" > "$KEY_FILE"
else
    fail "neither UPDATE_SIGNING_KEY_FILE nor UPDATE_SIGNING_KEY is set — an unsigned artifact is refused"
fi
[ -r "$KEY_FILE" ] || fail "cannot read the signing key: $KEY_FILE"

KEY_BYTES="$(php -r 'echo strlen((string) base64_decode(trim((string) file_get_contents($argv[1])), true));' "$KEY_FILE")"
[ "$KEY_BYTES" = "64" ] || fail "$KEY_FILE is not a base64 ed25519 secret key (64 bytes after decoding) — bin/generate-update-keys.php"

# ── 1. What are we publishing ───────────────────────────────────────────
VERSION="$(php -r "require '$APP_DIR/core/version.php'; echo GESTALT_VERSION;")"
PHP_MIN="$(sed -n 's/.*"php": *">=\([0-9.]*\)".*/\1/p' "$APP_DIR/composer.json" | head -1)"
PHP_MIN="${PHP_MIN:-8.3}"

case "$VERSION" in
    *-*) CHANNEL="beta" ;;
    *)   CHANNEL="stable" ;;
esac
if [ -n "$CHANNEL_OVERRIDE" ] && [ "$CHANNEL_OVERRIDE" != "$CHANNEL" ]; then
    fail "channel is fixed by the version tag ($CHANNEL), not by --channel"
fi
case "$CHANNEL" in
    stable|beta) ;;
    *) fail "channel must be stable or beta, got '$CHANNEL'" ;;
esac
[ "$CHANNEL" = "beta" ] && PRERELEASE=true || PRERELEASE=false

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

# ── 3. Build, sign, and write the metadata asset ────────────────────────
BUILD_DIR="$(mktemp -d)"
RESP_BODY=""
trap 'cleanup; rm -rf "$BUILD_DIR"; [ -z "$RESP_BODY" ] || rm -f "$RESP_BODY"' EXIT
bash "$APP_DIR/bin/build-release.sh" "$BUILD_DIR" > /dev/null

ZIP="$(find "$BUILD_DIR" -maxdepth 1 -name 'gestalt-*.zip' | head -1)"
[ -n "$ZIP" ] || fail "bin/build-release.sh produced no ZIP"
FILENAME="$(basename "$ZIP")"
METADATA="$BUILD_DIR/$FILENAME.sig.json"

SIGNED="$(php "$APP_DIR/bin/sign-artifact.php" "$KEY_FILE" "$ZIP" "$KEY_ID")"
SHA256="$(printf '%s' "$SIGNED" | php -r 'echo json_decode(stream_get_contents(STDIN), true)["sha256"] ?? "";')"
[ -n "$SHA256" ] || fail "signing produced no digest"

php -r '
    $signed = json_decode(stream_get_contents(STDIN), true);
    $metadata = [
        "format" => 1,
        "version" => $argv[1],
        "artifact" => $argv[2],
        "sha256" => $signed["sha256"],
        "key_id" => $signed["key_id"],
        "signature" => $signed["signature"],
        "minimum_requirements" => ["php" => ">=" . $argv[3]],
    ];
    file_put_contents($argv[4], json_encode($metadata, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n");
' "$VERSION" "$FILENAME" "$PHP_MIN" "$METADATA" < <(printf '%s' "$SIGNED")
[ -s "$METADATA" ] || fail "signing produced no metadata asset"

echo "cms-gestalt $VERSION → $CHANNEL on GitHub $REPOSITORY"
echo "  artifact: $FILENAME ($(du -h "$ZIP" | cut -f1))"
echo "  metadata: $(basename "$METADATA")"
echo "  sha256:   $SHA256"
echo "  key:      $KEY_ID"
echo "  notes:    $(printf '%s' "$NOTES" | head -c 120 | tr '\n' ' ')…"

if [ "$DRY_RUN" = true ]; then
    echo "dry run: no tag, release, or upload was created"
    exit 0
fi

# ── 4. GitHub API helpers ───────────────────────────────────────────────
http() { # <method> <path> [json-body]
    local method="$1" path="$2" body="${3:-}"
    if [ -n "$body" ]; then
        curl -sS -o "$RESP_BODY" -w '%{http_code}' -X "$method" "$API/repos/$REPOSITORY$path" \
            -H "Authorization: Bearer $TOKEN" -H 'Accept: application/vnd.github+json' \
            -H 'X-GitHub-Api-Version: 2022-11-28' -H 'Content-Type: application/json' \
            --data "$body"
    else
        curl -sS -o "$RESP_BODY" -w '%{http_code}' -X "$method" "$API/repos/$REPOSITORY$path" \
            -H "Authorization: Bearer $TOKEN" -H 'Accept: application/vnd.github+json' \
            -H 'X-GitHub-Api-Version: 2022-11-28'
    fi
}

# json <dotted path> — read a scalar from the last response body.
json() {
    php -r '
        $d = json_decode(file_get_contents($argv[1]), true);
        foreach (explode(".", $argv[2]) as $key) {
            if (!is_array($d) || !array_key_exists($key, $d)) { echo ""; exit; }
            $d = $d[$key];
        }
        if (is_bool($d)) { echo $d ? "true" : "false"; }
        elseif (is_string($d) || is_numeric($d)) { echo (string) $d; }' "$RESP_BODY" "$1";
}

RESP_BODY="$(mktemp)"
TAG="v$VERSION"
PROVENANCE_COMMIT="$(git -C "$APP_DIR" rev-parse HEAD)"
PROVENANCE_RUN="${GITHUB_RUN_URL:-}"

# A tag may be reused only when it already points at this exact commit. A
# published release is immutable; only a draft may be completed by a retry.
TAG_COMMIT="$(git -C "$APP_DIR" rev-parse "refs/tags/$TAG^{}" 2>/dev/null || true)"
if [ -n "$TAG_COMMIT" ]; then
    [ "$TAG_COMMIT" = "$PROVENANCE_COMMIT" ] || fail "tag $TAG already points at a different commit"
else
    git -C "$APP_DIR" tag "$TAG" "$PROVENANCE_COMMIT"
fi

EXISTING_CODE="$(http GET "/releases/tags/$TAG")"
if [ "$EXISTING_CODE" = "200" ]; then
    RELEASE_ID="$(json id)"
    DRAFT="$(json draft)"
    [ -n "$RELEASE_ID" ] || fail "GitHub did not name the existing release"
    [ "$DRAFT" = "true" ] || fail "release $TAG is already published — bump the version instead"
elif [ "$EXISTING_CODE" = "404" ]; then
    RELEASE_BODY="$(php -r '
        $notes = stream_get_contents(STDIN);
        $body = trim($notes);
        if ($argv[5] !== "") {
            $body .= ($body === "" ? "" : "\n\n") . "Source run: " . $argv[5];
        }
        echo json_encode([
            "tag_name" => $argv[1],
            "target_commitish" => $argv[2],
            "name" => "cms.gestalt " . $argv[3],
            "body" => $body,
            "draft" => true,
            "prerelease" => $argv[4] === "true",
        ], JSON_UNESCAPED_SLASHES);' "$TAG" "$PROVENANCE_COMMIT" "$VERSION" "$PRERELEASE" "$PROVENANCE_RUN" < <(printf '%s' "$NOTES"))"
    CREATE_CODE="$(http POST "/releases" "$RELEASE_BODY")"
    [ "$CREATE_CODE" = "201" ] || fail "release could not be created (HTTP $CREATE_CODE): $(head -c 300 "$RESP_BODY")"
    RELEASE_ID="$(json id)"
else
    fail "release lookup failed (HTTP $EXISTING_CODE): $(head -c 300 "$RESP_BODY")"
fi
[ -n "$RELEASE_ID" ] || fail "GitHub did not name the draft release"

# ── 5. Upload both assets to the draft ──────────────────────────────────
upload() { # <asset-name> <file> <content-type>
    local name="$1" file="$2" content_type="$3" encoded
    encoded="$(php -r 'echo rawurlencode($argv[1]);' "$name")"
    curl -sS -o "$RESP_BODY" -w '%{http_code}' -X POST \
        "$API/repos/$REPOSITORY/releases/$RELEASE_ID/assets?name=$encoded" \
        -H "Authorization: Bearer $TOKEN" -H 'Accept: application/vnd.github+json' \
        -H 'X-GitHub-Api-Version: 2022-11-28' -H "Content-Type: $content_type" \
        --data-binary "@$file"
}

UPLOAD_CODE="$(upload "$FILENAME" "$ZIP" 'application/zip')"
case "$UPLOAD_CODE" in
    200|201) ;;
    *) fail "ZIP upload refused (HTTP $UPLOAD_CODE): $(head -c 300 "$RESP_BODY")" ;;
esac
METADATA_UPLOAD_CODE="$(upload "$(basename "$METADATA")" "$METADATA" 'application/json')"
case "$METADATA_UPLOAD_CODE" in
    200|201) ;;
    *) fail "metadata upload refused (HTTP $METADATA_UPLOAD_CODE): $(head -c 300 "$RESP_BODY")" ;;
esac

# ── 6. Publish ──────────────────────────────────────────────────────────
PUBLISH_CODE="$(http PATCH "/releases/$RELEASE_ID" '{"draft":false}')"
[ "$PUBLISH_CODE" = "200" ] || fail "publish refused (HTTP $PUBLISH_CODE): $(head -c 300 "$RESP_BODY")"

echo ""
echo "published: cms.gestalt $VERSION ($CHANNEL) — $REPOSITORY release $TAG"
echo "installed by: any cms.gestalt on the $CHANNEL channel whose pinned key is $KEY_ID"
echo "verify first: the public half of $KEY_ID is in CMS_UPDATE_TRUSTED_KEYS"
