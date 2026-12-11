# 0043 — The static-analysis surface includes `api/`; the alias seam is read, not mirrored

**Date:** 2026-12-10
**Status:** accepted
**Deciders:** agent (scoped session autonomy, reasons recorded) — the maintainer may
re-open; the record then gets a successor, not an edit
**Related:** Decision [0038](0038-api-alias-seam-is-accepted-shrinking-debt.md) (the seam
itself — unchanged by this record), ARCH-01 (the gate: `phpstan.neon.dist`,
`phpstan-baseline.neon`, `phpstan-bootstrap.php`, `tests/core/StaticAnalysisGateTest.php`),
ARCH-11 (the seam-removal row), ARCH-12
(`.agents/tasks/quality/ARCH-12-api-joins-static-analysis.md`), `tests/core/ApiAliasSeamTest.php`

## Context

`phpstan.neon.dist` carried a comment keeping `api/` out of the analysed paths, citing
Decision 0038: the endpoints resolve Core and package classes through the global names that
`api/bootstrap.php` creates with `class_alias()`, "which no static config can see without
mirroring the runtime bootstrap". 0038 itself never mentioned PHPStan — the exclusion was an
inference from it, and the inference hardened into a fact nobody re-measured: `api/` is the
checkout's only executable URL surface (81 PHP files), and it was the one first-party PHP
directory no analyser ever looked at.

Measured on 2026-12-10 (`main` @ `68f9bf3c`) by pointing the gate at `api/` and giving it the
aliases: **86 errors over 24 endpoint files.** Of those, 57 were one idiom — `exit;` written
after a helper that is already declared `: never` (`jsonApiError()`, `jsonApiSuccess()`,
`jsonApiResponse()`, `core/helpers.php:656/679/697`), i.e. provably unreachable by PHPStan's
own control-flow proof. The remaining **29 are findings worth reading**: `api/extensions/activate.php:68/71`
`isset()`s `unmet_dependencies` and `conflicts` on a response shape its producer never returns
those keys in; `api/trash/show.php:70` branches on `instanceof gestalt\Entry` after having
narrowed to `gestalt\TrashedEntry` — always false, so the branch cannot run; plus redundant
`is_array()`/null checks and `??` on offsets that always exist.

The reason given for the exclusion is the only part worth testing: is a mirror required? It is
not. The seam is declared in exactly one place — the `$gestaltApiAliases` array and the literal
`class_alias()` calls in `api/bootstrap.php`.

## Decision

**`api/` is in the analysed paths.** The aliases reach the analyser through
`phpstan-api-aliases.php`, which reads the seam out of `api/bootstrap.php` at analysis time and
registers the names. Nothing copies the list, so there is nothing to drift:

- the seam stays one declaration in `api/bootstrap.php`, still counted and still shrinking under
  `ApiAliasSeamTest` + `tests/baselines/api-alias-seam.txt` — this record does not touch the
  seam's status from 0038;
- `StaticAnalysisGateTest::testTheAnalyserSeesTheSameSeamAsTheBoundaryGate()` compares this
  reader against `CoreBoundaryTest::aliasSeam()`, so a declaration that changes shape and blinds
  one reader fails the suite rather than quietly shrinking the analysed surface;
- the analyser is never given `api/bootstrap.php` itself — that file starts a session, applies
  rate limiting and registers handlers. Analysis takes the safe half only, as
  `phpstan-bootstrap.php` already states.

The 57 unreachable `exit;` statements are **deleted, not baselined**: PHPStan proves the code
above terminates, the helpers are declared `: never`, and a baseline entry would have made a
redundant statement into 57 pieces of debt to be "paid off" by deleting a keystroke. The 29
findings go into `phpstan-baseline.neon` and follow the existing rule: the file may only shrink,
a new error fails the run, a stale entry fails the gate test.

## Consequences

- The endpoints gain type checking for free from a job that already runs (the CI PHPStan job and
  `StaticAnalysisGateTest` inside PHPUnit). Future endpoint work cannot introduce an
  always-true branch or a wrong response-shape read without the run saying so.
- The seam's remaining cost is now *name resolution only*, not blindness: ARCH-11 stays open and
  its removal work is unchanged, but the "invisible to every other rule" argument that made the
  seam feel safe loses one of its two supports.
- Two non-vacuity measurements pin the new state: dropping `- api` from the paths turns
  `testTheApiSurfaceIsInsideTheAnalysedPaths` red, and dropping `phpstan-api-aliases.php` from
  `bootstrapFiles` turns the run red with **386 errors** — so neither half of the change can rot
  unnoticed.
- Behaviour risk of the 57 deletions, measured: PHPUnit 2 242 tests green and the full panel E2E
  suite green on the branch (its specs drive the error paths of these very endpoints — 400/401/
  403/404 answers asserted over the wire).
