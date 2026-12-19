#!/usr/bin/env bash
#
# gestalt release build — produces a deployable ZIP.
#
# Two questions decide every path in the artifact, and they are answered by two
# different mechanisms on purpose:
#
#   which AREA ships        -> the INCLUDE list below (no tests, docs, .agents,
#                              node_modules, plans)
#   which FILE in that area  -> git's tracked set. Not the filesystem.
#
# The second question is the one that caused two release defects, and both came
# from asking the filesystem instead of git (measured 2026-11-26):
#
#   1. `cp -a extensions` copied extensions/password/runtime/config.json — the build
#      host's gate password_hash — into a public download, and
#      extensions/.settings.json with it. runtime/ merges ABOVE config.json, so
#      every install built from that artifact booted with a frontend gate armed
#      on a hash its owner never set.
#   2. The same blindness, inverted: `content/` was never listed, so a fresh
#      install got four EMPTY directories, no home page, and served 404 at `/`
#      while `/panel/` answered 200 — an install that boots and shows nothing.
#   3. And again as an omission after the git switch: `site/components/` was not
#      in the list, so component('head') and component('header') rendered nothing
#      and every page of a fresh install arrived without doctype, <head>, <title>,
#      CSS or navigation — the panel worked, the site did not. Found by booting
#      the artifact, which is the only check that sees this class.
#
# `git ls-files` answers both: it knows the software's files, and it ignores what
# .gitignore declares to be one installation's state (rate-limit cache, live site
# config, the host's real content — 19 such files sat under the release paths on
# this host, and 90 more under content/).
#
# Usage: bin/build-release.sh [output-dir]
#
set -euo pipefail

APP_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
OUT_DIR="${1:-$APP_DIR/dist}"
VERSION="$(php -r "require '$APP_DIR/core/version.php'; echo defined('GESTALT_VERSION') ? GESTALT_VERSION : 'dev';" 2>/dev/null || echo dev)"
STAGE="$(mktemp -d)"
CONTROL="$(mktemp -d)"
# The ZIP archives every file in STAGE; bookkeeping stays outside the payload.
trap 'rm -rf "$STAGE" "$CONTROL"' EXIT

# --- Areas that ship --------------------------------------------------------
# The areas are not listed here: they live in bin/publish-paths.txt, the one list
# that says what is public. `release` lines are the ZIP; the same file's `public`
# lines add the tests and CI that go to the public source repository. Two lists of
# public paths would drift, and Decision 0025 already named the failure mode of
# hand-maintained lists — so the release build reads one file, its sole reader
# (tests/core/PublishPathsTest.php pins the list and refuses a second one appearing).
PATHS_FILE="$APP_DIR/bin/publish-paths.txt"
[ -r "$PATHS_FILE" ] \
    || { echo "ERROR: $PATHS_FILE is missing or unreadable — the release boundary is not a guess." >&2; exit 1; }

INCLUDE=()
EXCLUDE=()
while read -r scope path _; do
    case "$scope" in
        release) INCLUDE+=("$path") ;;
        -)       EXCLUDE+=(":(exclude)$path") ;;
        public)  : ;;                # the ZIP carries software, not a test suite
        *) echo "ERROR: $PATHS_FILE line for '$path' has unknown scope '$scope'." >&2; exit 1 ;;
    esac
done < <(grep -vE '^[[:space:]]*(#|$)' "$PATHS_FILE")

[ "${#INCLUDE[@]}" -gt 0 ] \
    || { echo "ERROR: $PATHS_FILE names no 'release' path — there is nothing to build." >&2; exit 1; }

echo "Building gestalt $VERSION ..."

# --- Which files: git, never the filesystem ---------------------------------
command -v git >/dev/null 2>&1 \
    || { echo "ERROR: a release build needs git — it is what defines the release." >&2; exit 1; }
git -C "$APP_DIR" rev-parse --git-dir >/dev/null 2>&1 \
    || { echo "ERROR: $APP_DIR is not a git repository — refusing to guess what belongs in a release." >&2; exit 1; }

# Provenance names HEAD, so the bytes archived below must come from that same
# clean source state. Ignored installation state is deliberately not shown by
# this status and remains outside the release boundary (Decision 0025).
DIRTY="$(git -C "$APP_DIR" status --porcelain=v1 --untracked-files=all)"
if [ -n "$DIRTY" ]; then
    echo "ERROR: release build requires a clean source tree; commit or stash the changes first:" >&2
    printf '%s\n' "$DIRTY" >&2
    exit 1
fi

PRESENT="$CONTROL/.release-files"
MISSING="$CONTROL/.release-files.missing"
: > "$PRESENT"
: > "$MISSING"

# Tracked, cut to the include areas, and present in this working tree: a tracked
# file that is not on disk would make tar fail the build for a reason unrelated
# to the release, so it is reported instead (and the maintainer sees it below).
git -C "$APP_DIR" ls-files -z -- "${INCLUDE[@]}" "${EXCLUDE[@]}" \
| while IFS= read -r -d '' file; do
    if [ -e "$APP_DIR/$file" ]; then
        printf '%s\0' "$file" >> "$PRESENT"
    else
        printf '%s\n' "$file" >> "$MISSING"
    fi
done

FILE_COUNT="$(tr -cd '\0' < "$PRESENT" | wc -c)"
if [ "$FILE_COUNT" -eq 0 ]; then
    echo "ERROR: git tracks none of the release areas — there is nothing to build." >&2
    exit 1
fi

# All tar options before the file list: GNU tar treats an option placed after the
# -T list as positional, and fails the build over it (measured 2026-11-26).
( cd "$APP_DIR" && tar --null --no-recursion --create --file - --files-from "$PRESENT" ) | ( cd "$STAGE" && tar --extract --file - )
echo "  $FILE_COUNT tracked files"

if [ -s "$MISSING" ]; then
    echo "  NOTE: tracked but absent in this working tree (deleted, not committed?)" >&2
    sed 's/^/    /' "$MISSING" >&2
fi

# Runtime directories a flat-file install needs, present and empty.
mkdir -p "$STAGE/content/revisions" "$STAGE/content/trash" "$STAGE/content/collections" "$STAGE/uploads"

# --- Safety net: instance state or debug files must never ship ---------------
# Not the mechanism — git already excludes them. This stays because a tracked
# file can itself be instance state (a committed site/config.php), and because a
# future edit that reintroduces a filesystem copy would otherwise ship silently.
# The defect this guards against looked like a correct build: right version,
# 816 KB, exit 0, and its only symptom was a credential two directories deep.
OFFENDERS="$(
    find "$STAGE" \( -name 'debug-*.php' -o -name 'test_*' \) -print
    find "$STAGE" \( -name '.env' -o -name '*.key' -o -name '.settings.json' \) -print
    find "$STAGE" -type d \( -name runtime -o -name vendor -o -name .cache -o -name .logs \) -print
    find "$STAGE" -type d -path '*/core/cache/rate_limits' -print
    find "$STAGE" -type f -path '*/site/config.php' -print
    find "$STAGE" -type f -name 'api_tokens.json' -print
    [ -d "$STAGE/uploads" ] && find "$STAGE/uploads" -type f ! -name '.htaccess' -print
)"
if [ -n "$OFFENDERS" ]; then
    echo "ERROR: release stage carries instance state or debug artifacts:" >&2
    printf '  %s\n' $OFFENDERS >&2
    exit 1
fi

# The invariant itself, stated once: every file in the stage is a file git tracks.
# Anything else in here came from the filesystem, which is exactly the mistake.
STAGE_FILES="$CONTROL/.stage-files"
TRACKED_SORTED="$CONTROL/.release-files.sorted"

( cd "$STAGE" && find . -type f -printf '%P\n' ) | sort > "$STAGE_FILES"
tr '\0' '\n' < "$PRESENT" | sort -u > "$TRACKED_SORTED"

UNTRACKED="$(comm -13 "$TRACKED_SORTED" "$STAGE_FILES")"
if [ -n "$UNTRACKED" ]; then
    echo "ERROR: the stage holds files git does not track:" >&2
    printf '  %s\n' $UNTRACKED >&2
    exit 1
fi

mkdir -p "$OUT_DIR"
ZIP="$OUT_DIR/gestalt-$VERSION.zip"
rm -f "$ZIP"
(cd "$STAGE" && zip -qr "$ZIP" .)

echo "Release: $ZIP ($(du -h "$ZIP" | cut -f1))"
echo "SHA-256: $(sha256sum "$ZIP" | cut -d' ' -f1)"
