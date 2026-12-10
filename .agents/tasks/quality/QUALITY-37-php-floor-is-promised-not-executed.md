# QUALITY-37: The PHP floor is promised in four places, executed in one — and one test read a stat cache

> **Priority:** 🟠 P1 | **Status:** ✅ Merged 2026-12-10 — PR #141, merge commit `44cacc53`
> **Created:** 2026-12-10 | **Evidence base:** measured 2026-12-10 — `php -v` in the agent
> container (**8.5.13**), `php:8.2-cli` pulled from Docker Hub (**8.2.36**) and the suite run
> inside it, `php:8.4-cli` (**8.4.28**) as the control, `php -l` over 209 first-party files on
> 8.2.36, `phpstan` at `phpVersion: 80202`
> **Source:** the deferred item "PHP 8.2 floor CI leg" from the architecture pass, taken as a
> measurement rather than a config edit

The repository promises a floor in four places and executes it in one:

| where | what it says | executed by |
| --- | --- | --- |
| `composer.json` | `"php": ">=8.2"` | `composer install` refuses less |
| `README.md` | "PHP 8.2+ … developed on 8.2, the CI image is built from 8.4" | nothing |
| `phpstan.neon.dist` | `phpVersion: 80228` | the analyser, on every run |
| `.github/workflows/ci.yml` | matrix `php: ['8.2', '8.4']` | GitHub-hosted runners only |
| `.gitea/workflows/ci.yml` | one job, `PHPUnit (PHP 8.4)`, label `ci-php` | **the gate that merges** |

So the pipeline that decides what lands never runs the floor. `CIWorkflowParityTest` pins the two
files against drift and records this difference as an intentional `HOST_DELTA` ("mirror runs a
8.2/8.4 matrix, the forge runs its single 8.4 runner") — the gap is known, and known is not the
same as closed.

## What measuring the floor found

**1. One test fails on the floor, and the product is right.** PHP 8.2.36, suite: 2 237 tests,
`PreviewTest::testAnExistingWorldReadableKeyIsTightenedOnNextUse` failed (`420` vs `384` = 0644
vs 0600). The control run on 8.4.28 in the same harness passes it. Probed directly, outside
PHPUnit, on 8.2.36:

```text
before chmod: 644   →  Preview::token()  →  second fileperms(): 644
                                            third read after clearstatcache(): 600
```

PHP 8.2.36 does not invalidate the stat cache when another code path `chmod`s a file; 8.4.28 does.
The test's `mode()` read the cached mode, so it asserted against the past while `Preview` had
already tightened the key. **Fixed** by clearing the cache for that file in `mode()`, with the
measurement in the comment. This is the defect a floor leg exists to find: the promise was never
executed, so a version-dependent test stayed green on the version everyone runs.

Re-measured after the fix, same harness, branch tree: **2 241 tests, 1 failure, 25 skipped** on
8.2.36 — and the 8.4.28 control in that harness reports the same single failure, so what is left is
the harness, not the floor.

**2. `SecurityAuditGateTest` fails in this harness on 8.2 *and* on 8.4 alike** — the bare image
has no composer. Recorded as the harness's missing tool, not the floor's finding; a real floor leg
runs in `ci/php-ci.Dockerfile`'s image, which bakes composer.

**3. The syntax floor holds.** `php -l` with 8.2.36 over all 209 first-party PHP files under
`core/ modules/ extensions/ api/ site/`: **0 failures**.

**4. The analyser is already told the floor — and nothing keeps it there.** `phpVersion: 80228`
was in `phpstan.neon.dist` all along (a clean run at `80202` too), but no test read it: raising it
to `80400` or deleting it would have widened the analyser's assumption while the promise stayed
8.2. `tests/core/PhpFloorTest.php` now refuses that, and four mutations prove each assertion bites
(composer floor → 8.1: 3 red; `phpVersion` → 80400: 1 red; matrix → `['8.4']`: 1 red; README's
floor → 8.3+ in one of its two places: 1 red — the first version of that assertion, a plain
`containsString`, was **green** under this mutation, which is why it now compares every stated
floor).

**5. Two records stated a version that is not the one running.** `AGENTS.md` said "host &
container run **8.2.31**" and "PHP 8.2 on host, PHP 8.2+ in container"; measured, the agent
container runs **8.5.13**. `.github/workflows/ci.yml`'s comment said "composer.json still says
>=8.1"; measured, it says `>=8.2`. Both corrected — a record that quotes a version is a record
somebody acts on.

**6. The floor is time-bound.** PHP 8.2's security support ends **31 December 2026** (php.net
supported-versions table, read 2026-12-10) — 21 days out. Keeping 8.2 and testing it, or raising
the floor to 8.3 (what the live site runs, 8.3.33, and what the `ci-php-site` image is built for),
are both defensible. **That choice is the owner's**; this row does not make it, and
`PhpFloorTest` keeps whichever choice is made from being stated twice with two numbers.

## What this row changes

- `tests/core/security/PreviewTest.php` — `mode()` clears the stat cache for the key file; the
  comment carries the measurement that made it necessary.
- `tests/core/PhpFloorTest.php` — new: four assertions over the four places the floor is stated,
  with the harness command and the EOL date in the docblock so the next measurement is one paste.
- `AGENTS.md`, `.github/workflows/ci.yml` — the two stale version statements corrected.
- Nothing else: no product code, no workflow job, no floor change.

## What stays open, and the act it needs

A floor leg on the **canonical** gate needs three things, two of them outside the repository:

1. `ci/ensure-ci-image.sh 8.2` — builds `gestalt/php-ci:8.2` from the same Dockerfile
   (`--build-arg PHP_VERSION=8.2`). Measured possible: Docker Hub is reachable from this host
   (`php:8.2-cli` pulled), and the Dockerfile's own comment records that image builds use the
   default bridge, which can complete the TLS handshakes job containers cannot.
2. A runner label binding that image (`ci-php-floor:docker://gestalt/php-ci:8.2`) — **host-side
   runner configuration**, not a tracked file.
3. A job in `.gitea/workflows/ci.yml` on that label, plus a `HOST_DELTA` entry in
   `CIWorkflowParityTest` for the difference it creates (the allow-list bites both ways, so the
   entry is part of the change, not an afterthought).

Steps 1–2 are operator acts of the same kind as "rebuild and push `published`" (QUALITY-01/27):
they change what the host runs, so they are recorded here rather than taken. Step 3 is repository
work and is ready to be done the moment the label exists.

## Definition of Done (for the runtime leg, whoever takes it)

- [ ] `gestalt/php-ci:8.2` exists on the CI host and a label binds it.
- [ ] `.gitea/workflows/ci.yml` runs the suite on that label; `CIWorkflowParityTest` green with
      the new `HOST_DELTA` entry (and red when the entry is deleted — the allow-list's own
      non-vacuity).
- [ ] The row's floor decision recorded: 8.2 kept (with its EOL date and what happens after
      31 December 2026) or raised to 8.3, in whichever of `README.md` / `composer.json` /
      `PhpFloorTest` states it — all three, because the test now refuses disagreement.

## Limits of this row

- The floor measurement is a harness, not a gate: it needs docker and a network on the measuring
  machine. The command is in `PhpFloorTest`'s docblock; it is not wired into CI, because wiring
  it in is step 3 above and needs the label.
- 25 tests skip on 8.2 where 11 skip on 8.5 — the suite's own version gates. That is the suite
  behaving correctly (a test needing 8.3+ says so and skips), and it is why "green on the floor"
  means "green on what 8.2 can run", not "the same 2 237 assertions".
- `PhpFloorTest` checks that the four statements agree. It cannot check that the floor is *right* —
  that is the decision in § "What stays open".
