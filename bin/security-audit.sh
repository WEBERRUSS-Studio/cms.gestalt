#!/usr/bin/env bash
#
# Dependency audit of the two shipped lockfiles (QUALITY-09).
#
# Policy — stated here, because this file IS the gate, and a gate that fails
# on every low advisory gets disabled:
#
#   HIGH / CRITICAL            fail (exit 1)
#   LOW / MEDIUM               reported, does not fail
#   composer advisory with NO severity in the database: blocking. "Not rated"
#                              is not the same as "rated low".
#
# Flags verified against the installed tooling, not assumed (Composer 2.10.2,
# npm 10.9.8, measured 2026-12-09):
#
#   composer audit --locked
#       --ignore-severity=low --ignore-severity=medium
#     --ignore-severity is an ARRAY option. A comma-joined value matches
#     nothing: measured on a lockfile holding only medium advisories, the
#     comma form still exited 1 while the repeated form exited 0.
#   npm audit --audit-level=high
#     Exits 1 on the first high/critical, reports the rest.
#
# Why this is a script and not (only) a CI job: the audit needs reliable egress
# to two advisory sources (the packagist security advisories, the npm registry),
# and a runner that cannot reach them turns the audit step into a no-op nobody
# notices — exactly what QUALITY-22 warned against (measured 2026-12-08: a
# runner without egress died before any test command ran). So the schedule leg
# runs where egress is guaranteed: before every release, and for a cadence,
# cron it there:
#
#   0 6 * * 1   cd <checkout> && bin/security-audit.sh
#
# It is also wired into the test suite (tests/core/SecurityAuditGateTest.php),
# so the moment the runner can reach an advisory DB the real lockfiles are
# audited on every PR without touching a workflow.
#
# Scope: composer.lock and package-lock.json, dev dependencies included —
# they execute during CI and on the release build host. This catches the
# known, not the new: a lockfile diff still needs a human.
set -u
cd "$(dirname "$0")/.."

FAIL=0

echo "== composer: every advisory (report leg)"
composer audit --locked --no-interaction

echo
echo "== composer: policy leg — fails on high/critical and unrated only"
if ! composer audit --locked --no-interaction \
        --ignore-severity=low --ignore-severity=medium; then
    echo "composer: high, critical or unrated advisories present"
    FAIL=1
fi

echo
echo "== npm: policy leg — fails on high/critical only"
if ! npm audit --audit-level=high; then
    echo "npm: high or critical advisories present"
    FAIL=1
fi

echo
if [ "$FAIL" -eq 0 ]; then
    echo "AUDIT OK — no high/critical advisory in the lockfiles"
else
    echo "AUDIT FAILED — see the advisories above"
fi
exit $FAIL
