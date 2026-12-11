#!/usr/bin/env bash
# Worktree routes: every git worktree of this repository that Apache serves is a full
# checkout with its OWN tracked .htaccess — so a rule in the docroot parent is not final
# for it (the fact Decision-record C23/O16 already names, arriving from the other side).
#
# What this probes is the shape the docroot check misses. Its own comment says a shallow
# probe once reported green over an open door, and it fixed that by probing DEEP paths —
# .git/HEAD, .git/config, a ref, the largest pack. None of those is the pointer: a git
# worktree's `.git` is a FILE whose whole content is `gitdir: /abs/path/...`, and it
# carries no trailing slash, so a rule written `^\.git/` never fires on it.
#
# Measured 2026-12-07 with the docroot guard installed and current:
#   GET /worktrees/cms.gestalt/<branch>/.git   200  72-103 B   20 of 22 worktrees
#   GET /worktrees/cms.gestalt/<branch>/.git/HEAD   403        (the slash form was covered)
# and the docroot's own enumeration (`find -maxdepth 3 -name .git`) cannot see a worktree
# pointer at all — that path sits at depth 4. A check that both misses the file and
# misses the shape reports a clean host.
#
# Usage: bin/check-worktree-routes.sh [base-url] [docroot-dir]
#   defaults: $DEV_URL from .env, then http://localhost:8080 ; docroot parent (2nd arg)
# Exit 0 = no worktree's .git pointer answers 200.
set -u

BASE="${1:-${DEV_URL:-http://localhost:8080}}"
ROOT="${2:-${DOCROOT_PARENT:-$(pwd)}}"
BASE="${BASE%/}"
# DEV_URL usually carries a path (/cms.gestalt/); routes are docroot-relative.
origin=$(printf '%s' "$BASE" | sed -E 's#^(https?://[^/]+).*#\1#')

fail=0
probed=0

probe() { # <url-path> <expect: refuse|allow>
  local p="$1" expect="$2" code size
  # </dev/null: curl inherits the loop's stdin and would eat the remaining worktree
  # lines — measured, the first run probed one route and reported 20 checkouts as clean.
  read -r code size < <(curl -s -o /dev/null -w '%{http_code} %{size_download}' "$origin/$p" </dev/null)
  if [ "$expect" = refuse ] && [ "$code" = 200 ]; then
    printf '  FAIL  %-62s 200 %s B (LEAK)\n' "$p" "$size"
    fail=1
    return
  fi
  if [ "$expect" = allow ] && [ "$code" != 200 ] && [ "$code" != 301 ] && [ "$code" != 302 ]; then
    printf '  FAIL  %-62s %s (a worktree route has to serve the application)\n' "$p" "$code"
    fail=1
    return
  fi
  printf '  ok    %-62s %s\n' "$p" "$code"
}

# Every worktree of this repository, whichever branch it holds. A worktree on an
# unmerged branch carries that branch's .htaccess: the leak closes per branch when the
# branch reaches the fixed rule, which is why this lists them by name.
while IFS= read -r wt; do
  [ -d "$wt" ] || continue
  rel="${wt#"$ROOT"/}"
  if [ "$rel" = "$wt" ]; then
    printf '  skip  %-62s outside the docroot %s\n' "$wt" "$ROOT"
    continue
  fi
  probed=$((probed + 1))
  printf '%s\n' "$rel"
  probe "$rel/.git" refuse        # the pointer FILE — the shape that was missed
  probe "$rel/.git/HEAD" refuse   # the directory form, for the main checkout
  probe "$rel/index.php" allow    # the route must still work: this is a verification surface
done < <(git worktree list --porcelain | awk '/^worktree /{print substr($0,10)}')

echo
echo "routes probed: $probed   origin: $origin"
if [ "$probed" -eq 0 ]; then
  echo "FAIL: no worktree found - wrong docroot-dir ($ROOT)?"
  exit 1
fi
if [ "$fail" -eq 0 ]; then
  echo "PASS: no worktree .git pointer answers 200"
else
  echo "Each FAIL is that branch's own .htaccess, not the host's: merge the fixed rule in,"
  echo "then update the branch (git merge main) — a parent guard cannot fix it."
  exit 1
fi
