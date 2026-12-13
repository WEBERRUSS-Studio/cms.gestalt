#!/usr/bin/env bash
#
# gestalt content backup — tars content/, uploads/, site/config.php and the
# live state that version control deliberately does not carry, with daily/weekly
# rotation, optional off-site upload, and a status file the panel can read.
#
# Usage:
#   backup.sh <backup-target-dir> [rclone-remote:path]
#   backup.sh <backup-target-dir> --rotate-only     # retention only, no archive
#
# Retention is configuration, not source:
#   GESTALT_BACKUP_KEEP_DAILY   (default 7)
#   GESTALT_BACKUP_KEEP_WEEKLY  (default 4)
#   GESTALT_BACKUP_REMOTE_KEEP_DAYS (default 60)
#   GESTALT_BACKUP_REMOTE       (or the second argument)
#   GESTALT_BACKUP_APP_DIR      (default: the directory above this script) — the install
#                               to back up. Set it when the script is run from a checkout
#                               that is not the live install: a fresh worktree has no .env,
#                               no extensions/.settings.json and no uploads/.image-variants, so
#                               running it from one silently produces a partial backup that
#                               still reports "ok". Measured 2026-10-05 (O8): a run from a
#                               worktree produced 135 files / 45 MB against 422 / 69 MB from
#                               the live install, and the restore drill named the difference.
#   GESTALT_BACKUP_STATUS_DIR   (default: <app>/.logs)
#   GESTALT_BACKUP_INCLUDE_VARIANTS (default 1)
#
# Cron example (daily 03:30, off-site via rclone SFTP remote):
#   30 3 * * * /var/www/gestalt/bin/backup.sh /var/backups/gestalt offsite:backups/gestalt
#
# Off-site (SFTP/FTPS/S3/...) uses rclone. Configure the remote once as the
# cron user — credentials stay in ~/.config/rclone/rclone.conf (0600),
# NEVER inside the webroot:
#   rclone config create offsite sftp host=backup.example.com user=backup key_file=~/.ssh/backup_ed25519
#   rclone config create offsite ftp host=backup.example.com user=backup pass=... tls=true   # FTPS
#
# Restore drill (run it, do not read about it):
#   tar -tzf <backup-root>/daily/gestalt-YYYY-MM-DD.tar.gz | head
#   tar -xzf <archive> -C /tmp/restore-test && ls /tmp/restore-test
#
# ── WHY THIS FILE LOOKS LIKE THIS (measured 2026-10-05, O8) ───────────────
# 1. The failure guard used to be installed AFTER the first thing that can fail.
#    `mkdir -p "$DAILY_DIR" ...` was line 40; `trap ... ERR` was line 49. A
#    read-only target made mkdir fail, the script exited 1, and backup-status.json
#    still held the PREVIOUS run's {"status":"ok"} — the panel reported a healthy
#    backup for a run that produced no archive. The guard now comes first and an
#    EXIT trap guarantees a `failed` record for any non-zero exit.
# 2. The archive used to hold content/, uploads/ and site/config.php only. The
#    files version control deliberately ignores were missing, and they are the
#    ones a restore cannot rebuild: .env (CMS_ADMIN_PASSWORD, GIT_REMOTE_TOKEN),
#    extensions/.settings.json (which extensions are activated), extensions/*/config.json
#    (API keys) and extensions/*/runtime/config.json (the password gate's argon2id
#    hash). A restore therefore produced a site with no credentials and no
#    activated extensions. Configs are state; runtime caches are not — see below.
# 3. The weekly copy was made only when the run happened on a Sunday. With
#    Persistent=true a missed Sunday is caught up on Monday, and that week then
#    had no weekly archive at all. The rule is now "this ISO week has no weekly
#    archive yet".
# 4. uploads/.image-variants stays IN the archive. It is regenerable in principle,
#    but a rebuild is only equivalent where the host has the same image delegates
#    (docs/audits/2026-10-03-f4-variant-failure-report.md), so a backup that omits
#    it forces a thinner ladder on restore. Set
#    GESTALT_BACKUP_INCLUDE_VARIANTS=0 to leave it out.
# ───────────────────────────────────────────────────────────────────────────

set -uo pipefail

APP_DIR="${GESTALT_BACKUP_APP_DIR:-$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)}"
BACKUP_ROOT="${1:?Usage: backup.sh <backup-target-dir> [rclone-remote:path]}"
shift
REMOTE="${GESTALT_BACKUP_REMOTE:-}"
ROTATE_ONLY=0
for arg in "$@"; do
    case "$arg" in
        --rotate-only) ROTATE_ONLY=1 ;;
        *) REMOTE="$arg" ;;
    esac
done

KEEP_DAILY="${GESTALT_BACKUP_KEEP_DAILY:-7}"
KEEP_WEEKLY="${GESTALT_BACKUP_KEEP_WEEKLY:-4}"
REMOTE_KEEP_DAYS="${GESTALT_BACKUP_REMOTE_KEEP_DAYS:-60}"
INCLUDE_VARIANTS="${GESTALT_BACKUP_INCLUDE_VARIANTS:-1}"

for n in KEEP_DAILY KEEP_WEEKLY REMOTE_KEEP_DAYS; do
    if ! [[ "${!n}" =~ ^[0-9]+$ ]]; then
        echo "invalid $n: ${!n} (expected a non-negative integer)" >&2
        exit 2
    fi
done

STAMP="$(date +%F)"
ISO_WEEK="$(date +%G-W%V)"
STARTED="$(date +%s)"
DAILY_DIR="$BACKUP_ROOT/daily"
WEEKLY_DIR="$BACKUP_ROOT/weekly"
STATUS_DIR="${GESTALT_BACKUP_STATUS_DIR:-$APP_DIR/.logs}"
STATUS_FILE="$STATUS_DIR/backup-status.json"
ARCHIVE="$DAILY_DIR/gestalt-$STAMP.tar.gz"

# ── the guard comes before anything that can fail ─────────────────────────
RUN_DONE=0
FAIL_DETAIL=""
FAIL_LINE=""

write_status() { # $1=ok|failed  $2=detail
    local size="0"
    if [ -n "${ARCHIVE:-}" ] && [ -f "$ARCHIVE" ]; then
        size="$(stat -c%s "$ARCHIVE" 2>/dev/null || echo 0)"
    fi
    # Escape quotes in the detail so the status file stays parseable JSON.
    local detail="${2//\"/\\\"}"
    printf '{"status":"%s","detail":"%s","archive":"%s","size_bytes":%s,"remote":"%s","finished_at":"%s","duration_s":%s}\n' \
        "$1" "$detail" "${ARCHIVE:-}" "$size" "${REMOTE:-}" "$(date -Iseconds)" "$(( $(date +%s) - ${STARTED:-$(date +%s)} ))" \
        > "$STATUS_FILE" 2>/dev/null || echo "cannot write status file $STATUS_FILE" >&2
}

on_err() { FAIL_LINE=$LINENO; }
on_exit() {
    local code=$?
    [ "$RUN_DONE" = 1 ] && return 0
    local why="aborted (exit $code)"
    [ -n "$FAIL_LINE" ] && why="aborted at line $FAIL_LINE (exit $code)"
    [ -n "$FAIL_DETAIL" ] && why="$FAIL_DETAIL"
    write_status failed "$why"
    return $code
}
trap on_err ERR
trap on_exit EXIT

fail() { FAIL_DETAIL="$1"; echo "$1" >&2; exit 1; }

mkdir -p "$STATUS_DIR" 2>/dev/null || { echo "cannot create status dir $STATUS_DIR" >&2; exit 1; }
mkdir -p "$DAILY_DIR" "$WEEKLY_DIR" 2>/dev/null || \
    fail "cannot create backup target $BACKUP_ROOT (read-only? wrong owner? disk full?)"

# ── retention ─────────────────────────────────────────────────────────────
rotate_dir() { # $1=dir  $2=keep
    [ -d "$1" ] || return 0
    find "$1" -name 'gestalt-*.tar.gz' -type f | sort -r | tail -n "+$(($2 + 1))" | xargs -r rm -f
}

if [ "$ROTATE_ONLY" = 1 ]; then
    rotate_dir "$DAILY_DIR" "$KEEP_DAILY"
    rotate_dir "$WEEKLY_DIR" "$KEEP_WEEKLY"
    RUN_DONE=1
    write_status ok "rotate-only: kept $KEEP_DAILY daily, $KEEP_WEEKLY weekly"
    echo "rotate ok: $(ls "$DAILY_DIR" 2>/dev/null | wc -l) daily, $(ls "$WEEKLY_DIR" 2>/dev/null | wc -l) weekly kept"
    exit 0
fi

# ── what goes in the archive ──────────────────────────────────────────────
# content/ and uploads/ are versioned in a project repo, but a backup exists for
# the case where the repo is not the source of truth (a live install, a deleted
# worktree, a clobbered file). The state below is deliberately NOT in version
# control and cannot be rebuilt from anything else.
#
# site/managed.php and site/update-trust.php join (OPR-02, Decision 0064 §6):
# they are installation state, not code. A restore that dropped the managed flag
# would bring a managed install back UNMANAGED (ManagedMode reads silence as
# mode-off — the documented fail-open case OPR-05's doctor surfaces), and one
# that dropped the trust file would lose the operator's update anchor. add_path
# only archives what exists, so a self-hosted install without either file packs
# exactly what it packed before. The deliberate opposite is the EXIT-06 source
# bundle, which excludes the flag on purpose (the exited install belongs to the
# customer) — backup includes, bundle excludes, both by decision.
ARCHIVE_PATHS=(content uploads site/config.php)

add_path() { # relative to APP_DIR, added only when it exists
    [ -e "$APP_DIR/$1" ] && ARCHIVE_PATHS+=("$1")
}

add_path ".env"
add_path "extensions/.settings.json"
add_path "site/managed.php"
add_path "site/update-trust.php"
# A extension's config is state (API keys, gate passwords). Its runtime caches are
# not (weather payloads, feed caches, locks) and stay out.
while IFS= read -r f; do
    add_path "${f#"$APP_DIR"/}"
done < <(
    find "$APP_DIR/extensions" -mindepth 2 -maxdepth 2 -type f -name 'config.json' 2>/dev/null
    find "$APP_DIR/extensions" -mindepth 3 -maxdepth 3 -type f -path '*/runtime/config.json' 2>/dev/null
)

TAR_EXCLUDES=(--exclude='content/.cache' --exclude='*.md.lock' --exclude='*.lock')
[ "$INCLUDE_VARIANTS" = 1 ] || TAR_EXCLUDES+=(--exclude='uploads/.image-variants')

tar -czf "$ARCHIVE" -C "$APP_DIR" "${TAR_EXCLUDES[@]}" "${ARCHIVE_PATHS[@]}" 2>/dev/null \
    || fail "tar failed (archive removed)"

# A tar that produced nothing is a failure, not an empty backup.
[ -s "$ARCHIVE" ] || fail "backup archive is empty: $ARCHIVE"

# ── weekly copy: once per ISO week, not "on Sundays" ──────────────────────
if ! ls "$WEEKLY_DIR/gestalt-$ISO_WEEK.tar.gz" >/dev/null 2>&1; then
    cp "$ARCHIVE" "$WEEKLY_DIR/gestalt-$ISO_WEEK.tar.gz" || fail "weekly copy failed"
fi

rotate_dir "$DAILY_DIR" "$KEEP_DAILY"
rotate_dir "$WEEKLY_DIR" "$KEEP_WEEKLY"

# ── off-site upload ───────────────────────────────────────────────────────
if [ -n "$REMOTE" ]; then
    command -v rclone >/dev/null 2>&1 || fail "GESTALT_BACKUP_REMOTE is set but rclone is not installed"
    rclone copyto "$ARCHIVE" "$REMOTE/$(basename "$ARCHIVE")" --retries 3 \
        || fail "off-site upload to $REMOTE failed"
    rclone delete "$REMOTE" --min-age "${REMOTE_KEEP_DAYS}d" --include 'gestalt-*.tar.gz' || true
fi

RUN_DONE=1
write_status ok "${REMOTE:+uploaded to $REMOTE}"
echo "backup ok: $ARCHIVE ($(du -h "$ARCHIVE" | cut -f1))${REMOTE:+ → $REMOTE}"
exit 0
