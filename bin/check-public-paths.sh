#!/usr/bin/env bash
#
# bin/check-public-paths.sh — verify that a running server refuses the paths the
# product considers internal.
#
# Sister check: bin/check-worktree-routes.sh. This one probes ONE base url; that one
# enumerates every git worktree of this repository and the generated public mirror, and
# probes the shapes a single-url probe cannot see — a `.git` POINTER file (no trailing
# slash) at depth, which a `^\.git/` rule never matches.
#
# Why this exists (security audit 2026-11-28, finding 11): the shipped server
# configurations carry the confidentiality of an install. .htaccess and
# nginx.conf deny content/, the dot directories, the dependency directories and
# the package metadata; a stock nginx or Apache install serves them as plain
# text instead — drafts and every page of content in one directory listing,
# .env with the credentials, .logs, .backups, .git history. AGENTS.md used to
# promise that "a default nginx configuration" was enough, which is the opposite
# of what nginx.conf's own header says ("REQUIRED on nginx!").
#
# Prose about that has the usual failure mode: nobody checks it. This script is
# the check. The same path set is pinned by tests/core/HtaccessSyntaxTest.php,
# so the two shipped configs and this list cannot drift apart silently.
#
# Usage:
#   bin/check-public-paths.sh <base-url> [extra curl args...]
#
#   bin/check-public-paths.sh https://example.com
#   bin/check-public-paths.sh http://<dev-host>:8080/gestalt-dev/
#   bin/check-public-paths.sh http://localhost:8080 --insecure
#
# Exit code: 0 when every protected path is refused, 1 when at least one answers,
# or 1 when the site does not serve at the base url at all — a refusal result on
# a dead host is vacuous (QUALITY-16, measured 2026-12-07: a base URL that does
# not serve answered 404 at every path and printed "OK — 22 protected paths
# refused" with exit 0). The subject is asserted alive — root or index.php
# answering 2xx/3xx — before its refusals are judged. A worktree route is
# origin-relative (http://host/worktrees/<repo>/<branch>/), not under the dev
# URL's path; the wrong form is the easy way into the vacuous case.
# A path is refused when the final status is 403 or 404. Redirects are followed:
# Apache canonicalises a directory URL with a 301 to the trailing-slash form, and
# judging the 301 itself would report a leak where the final answer is a refusal
# (measured: /tests/core 301 -> /tests/core/ 403).
#
# Probing the directory alone is not enough, and that is the shape of the bug
# this script found. Measured 2026-11-28 on the dev stack with the .htaccess as
# it stood:
#
#     /vendor/                        403   (directory: Options -Indexes refuses)
#     /vendor/composer/installed.json 200   69 751 B   (the file inside does not)
#     /package-lock.json              200  193 664 B
#     /package.json                   200      871 B
#
# So the whole dependency inventory of the install was readable on a running
# host, while a check of "is /vendor/ blocked" would have said yes.
#
# Not a check of the built-in PHP dev server (php -S reads no .htaccess and no
# nginx configuration); run it against the server that actually serves the site.

set -uo pipefail

BASE="${1:-}"
if [ -z "$BASE" ]; then
    echo "usage: bin/check-public-paths.sh <base-url> [extra curl args...]" >&2
    exit 2
fi
shift || true
CURL_ARGS=("$@")

BASE="${BASE%/}"

# Keep in sync with HtaccessSyntaxTest::PROTECTED_DIRS and the deny rules in
# .htaccess and nginx.conf. Deliberately probing the *inside* of a directory
# too: a rule that refuses the index but not the files protects nothing.
PROTECTED_PATHS=(
    "/content/"
    "/content/pages/"
    "/site/"
    "/site/config.php"
    # The managed-mode flag (MGD-06): its existence IS the mode. The /site/
    # rule covers the directory; the file probe pins the shape the way
    # config.php's does.
    "/site/managed.php"
    "/.env"
    # The git worktree pointer: a FILE named .git, no trailing slash — the shape
    # `^\.git/` missed (measured 2026-12-07: 200, 89 B, absolute installation
    # path, at both ./github and every task worktree).
    "/.git"
    "/.git/HEAD"
    "/.cache/"
    "/.logs/"
    "/.backups/"
    # A dot directory that exists and is NOT one of the named deny rules — the
    # case the general dot rule exists for. Measured 2026-12-08 before the rule
    # was added: the directory answered 403 (`Options -Indexes`, i.e. protected
    # for an unrelated reason) while the file inside it answered **200, 6 518 B**
    # — the CI configuration with its runner labels and internal service names,
    # at the app route and at every task-worktree route. Probing the directory
    # alone would have reported this as blocked: the file is the finding.
    "/.github/"
    "/.github/workflows/ci.yml"
    "/vendor/"
    "/vendor/composer/installed.json"
    "/node_modules/"
    "/tests/"
    "/tests/core/"
    # The CLI entry point — a shell tool, not a URL; both configs deny it
    # and the file itself refuses a non-CLI SAPI.
    "/cli/"
    "/cli/gestalt"
    # SEC-01 (audit F3/F5) — the product's own code roots, denied by both
    # shipped configs; probed inside too, the file-is-the-finding shape.
    "/core/"
    "/core/helpers.php"
    "/bin/"
    "/bin/secret-scan.sh"
    "/modules/"
    "/modules/content/"
    "/coverage/"
    "/dist/"
    "/composer.json"
    "/composer.lock"
    "/package.json"
    "/package-lock.json"
    # Extension per-install state: the directory AND the file inside it —
    # a directory can answer 403 from -Indexes while its files answer 200
    # (the vendor/lesson of 2026-11-28, and the exact shape that served the
    # password gate's argon2id hash on 2026-12-11).
    "/extensions/password/runtime/"
    "/extensions/password/runtime/config.json"
    # DES-04 (Decision 0067 R2): presentation roots — a REAL shipped template
    # file is the probe (the file-is-the-finding rule), directory + file.
    "/extensions/demo-design/templates/"
    "/extensions/demo-design/templates/news-item.php"
    # Historical shape, kept refused as defense: the pre-cutover generated published
    # mirror (its tool retired by Decision 0048, 2026-12-11) put a second copy of
    # the application inside the served root. /github/.git was the worktree
    # pointer — a dot file with no trailing slash, the shape the root-anchored
    # dot rule misses (measured 2026-12-07: it answered 200 with the
    # installation's absolute path, while /content/pages answered 403).
    "/github/"
    "/github/panel/"
    "/github/.git"
    # The protected media tree (Decision 0057, spec docs/protected-media.md § 1):
    # originals and derivatives of protected media are refused by both shipped
    # configs — the extension's endpoint is the only door. The live drill plants
    # a file at these paths and re-probes: a refusal of a PLANTED file is the
    # proof the deny rule fires on what exists (the vendor/lesson of 2026-11-28
    # — a nonexistent path answers 404 either way, which is why the file shape
    # is in the list and not only the directory).
    "/uploads/protected/"
    "/uploads/protected/probe/"
    "/uploads/protected/probe/probe.png"
    "/uploads/protected/probe/.variants/probe.png"
)

# 403 and 404 are the two honest answers. Apache answers 403 (mod_rewrite [F]),
# nginx answers 404 (return 404) — both are a refusal, and the difference is the
# server's, not a defect.
refused_status() {
    case "$1" in
        403|404) return 0 ;;
        *) return 1 ;;
    esac
}

# One definition of how a probe is made, for the liveness check and the loop.
http_status() {
    curl -L --max-time 15 -s -o /dev/null -w '%{http_code}' "${CURL_ARGS[@]+"${CURL_ARGS[@]}"}" "$1" 2>/dev/null
}

# The subject must be alive before its refusals mean anything: a dead host
# answers 404 at every path, which looks exactly like a hardened one.
serves_status() {
    case "$1" in
        2??|3??) return 0 ;;
        *) return 1 ;;
    esac
}

root_status=$(http_status "$BASE/")
alive=0
if serves_status "$root_status"; then
    alive=1
else
    # A front-controller install may answer 404 at the bare directory and 200 at
    # index.php; either answer proves the site serves.
    index_status=$(http_status "$BASE/index.php")
    if serves_status "$index_status"; then
        root_status="$index_status"
        alive=1
    fi
fi

if [ "$alive" -ne 1 ]; then
    echo "FAIL — the site does not serve at $BASE (root: ${root_status:--}, index.php: ${index_status:--})"
    echo
    echo "The refusal result would be vacuous: a dead host answers 404 at every path,"
    echo "which looks exactly like a hardened one. Point the check at the server that"
    echo "actually serves the site — a worktree route is origin-relative"
    echo "(http://host/worktrees/<repo>/<branch>/), not under the dev URL's path."
    exit 1
fi

exposed=0
probed=0

printf '%-28s %-7s %s\n' "PATH" "STATUS" "VERDICT"
for path in "${PROTECTED_PATHS[@]}"; do
    url="$BASE$path"
    status=$(http_status "$url")
    probed=$((probed + 1))

    if [ -z "$status" ] || [ "$status" = "000" ]; then
        printf '%-28s %-7s %s\n' "$path" "-" "NO ANSWER (curl failed or timed out)"
        exposed=$((exposed + 1))
        continue
    fi

    if refused_status "$status"; then
        printf '%-28s %-7s %s\n' "$path" "$status" "refused"
    else
        printf '%-28s %-7s %s\n' "$path" "$status" "EXPOSED"
        exposed=$((exposed + 1))
    fi
done

# SEC-12 (Decision 0089) — the embed CSP posture joins the drill set: the
# policy must have learned frame-src, and the activated design package's
# declared embed hosts must ride it. The shipped video block renders
# youtube-nocookie/vimeo iframes; with no frame-src the fallback refused
# every cross-origin frame and the block loaded empty — the probe's FAIL is
# that bug's shape on a running server. Keep in sync with
# extensions/default-design/extension.json's embed_hosts and the pins in
# tests/core/security/CspPolicyTest.php. The assertion holds on installs
# running the starter design (the documented install posture); an install
# running no design package declares no embed hosts — its frame-src carries
# 'self' only, and this script's EMBED_ORIGINS list is the operator's knob.
EMBED_ORIGINS=(
    "www.youtube-nocookie.com"
    "player.vimeo.com"
)

csp_header=$(curl -L --max-time 15 -s -D - -o /dev/null "${CURL_ARGS[@]+"${CURL_ARGS[@]}"}" "$BASE/" 2>/dev/null \
    | grep -i '^content-security-policy:' | head -1 | cut -d: -f2-)

csp_ok=1
if [ -z "$csp_header" ]; then
    echo "FAIL — no Content-Security-Policy header at $BASE/ (the policy door is silent)"
    csp_ok=0
elif ! printf '%s' "$csp_header" | grep -q 'frame-src'; then
    echo "FAIL — the CSP carries no frame-src: the policy never learned the directive (SEC-12's bug shape)"
    csp_ok=0
else
    for origin in "${EMBED_ORIGINS[@]}"; do
        if ! printf '%s' "$csp_header" | grep -q "frame-src[^;]*${origin}"; then
            echo "FAIL — frame-src does not admit ${origin} (the declared embed host is missing from the policy)"
            csp_ok=0
        fi
    done
fi

echo
if [ "$exposed" -eq 0 ] && [ "$csp_ok" -eq 1 ]; then
    echo "OK — $probed protected paths refused at $BASE (site serves: root $root_status); the embed CSP posture holds"
    exit 0
fi

if [ "$exposed" -gt 0 ]; then
    echo "FAIL — $exposed of $probed protected paths are reachable at $BASE"
    echo
    echo "The server in front of this install is not applying the shipped rules."
    echo "Apache: the directory's own .htaccess decides (a parent guard is not final)."
    echo "nginx:  copy the deny block from nginx.conf into the server block."
fi
exit 1
