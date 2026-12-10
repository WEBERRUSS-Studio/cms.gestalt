# ARCH-01: Add a static-analysis gate (PHPStan or Psalm)

> **Priority:** 🟠 P1 | **Status:** ✅ Merged 2026-12-09 (PR #120; the runner image was rebuilt — the phpstan job verified on it)
> **Created:** 2026-12-08 | **Evidence base:** measured 2026-12-08 on `main` @ `d17aaa00`
> **Source:** `.agents/notes/architecture-iteration-plan.md` § 4, Iteration 0
> **Related:** [QUALITY-06](QUALITY-06-ci-single-source.md), [QUALITY-09](QUALITY-09-sca-gate.md)

The architecture is enforced by tests, not by the type system. `composer.json` carries PHPUnit
only; CI runs `php -l`, PHPUnit, Jest and Playwright. The `ContentProvider` docblock in
`core/modules/content-provider.php` records the consequence in its own words: there is "no
static analyser configured", so a provider returning a non-conforming object is not a load-time
error but a runtime `Call to undefined method` at the seam.

That is acceptable while the suite is the only net. It stops being acceptable once third-party
modules exist: a contract that is only checked by the tests that happen to exercise it is not a
contract.

## Subtasks

- [x] 1. Choose the tool (PHPStan is the lower-friction default for PHP 8.1+ without a
      framework) and a starting level. Level 6 at adoption time is a proposal, not a promise;
      the baseline decides. — **PHPStan 2.4.0, level 5.** Measured, not guessed: level 6 at
      adoption answered 477 errors, of which ~380 are `missingType.*` (array value types
      unspecified) — type documentation, not the contract/seam checks this gate exists for (the
      row's note: not a style tool). Level 5 carried 79 after the first run's fixes (below).
      The decision and its numbers live in `phpstan.neon.dist`'s header; revisit when the
      baseline shrinks or the missingType debt is paid.
- [x] 2. Generate a baseline from the current tree; commit it. The baseline may only shrink —
      the `CodeLengthRuleTest` ratchet shape, applied to type errors. — `phpstan-baseline.neon`,
      62 entries from 79 errors. The shrink-only discipline is phpstan's own, measured before
      trust: a new error is not in the baseline and fails the run (exit 1); a baseline entry
      whose error is gone fails the run too ("was not matched in reported errors", exit 1) —
      every fix must remove its line. **Known boundary, recorded:** matching is identifier +
      message + path, so a second instance of an already-listed error at the same path is not
      refused (count is metadata). Tightening means counting raw output per entry — a
      follow-up if the debt ever demands it.
- [x] 3. Add the job to the canonical CI file (after QUALITY-06, or before if that lands later).
      — `phpstan` job in `.gitea/workflows/ci.yml` (canonical) + `.github/workflows/ci.yml`
      (mirror), between phpunit-coverage and jest; `CIWorkflowParityTest` updated in the same
      PR (job list, HOST_DELTA entries, checkout count 4→5) — its mutations are the proof it
      bites. The forge job arms itself where the analyser is vendored (QUALITY-09's probe
      shape): the ci-php image bakes vendor/ at build time, so phpstan arrives with the image
      rebuild this composer.lock change needs anyway — "Verify dependencies" names that rebuild
      as a precondition of merging any lock change. Until then the step warns and skips instead
      of pretending. The mirror runs from the first run after this lands (it installs from the
      lock file). The full gate — config, baseline, fixture — runs inside the PHPUnit job via
      `tests/core/StaticAnalysisGateTest.php` wherever phpstan is present.
- [x] 4. Prove non-vacuity: break one `ContentProvider` method signature in a test branch and
      show the analyser fails; restore it. — the gate test carries it as a scratch fixture
      (`tests/tmp/`, the ModuleHookDeclarationTest shape — no fake module under tracked
      `modules/`): a class implementing `ContentProvider` with `page(): string` and no
      `pageDirectories()`. Measured: **2 errors** — "contains abstract method pageDirectories()
      from interface ContentProvider" (`method.abstract`) and "Return type string of method
      page() is not covariant with return type gestalt\ProviderPage" (`method.childReturnType`)
      — the row's own predicted defect, refused at analysis time. The fixture is deleted in a
      `finally`.
- [x] 5. Name the exception policy: a permanent ignore list is not allowed; every suppression
      carries a reason and a removal row. — **the baseline is the only suppression mechanism**:
      it is the tracked, shrinking debt list, every entry says what it suppresses (identifier +
      message + path), and the "removal row" is the fix that removes the line — phpstan refuses
      the stale entry until it does. Inline ignores are refused by a gate, not by prose:
      `StaticAnalysisGateTest::testSuppressionRunsThroughTheBaselineNotInlineIgnores` scans the
      tree for the inline-ignore comment (0 allowed; mutation-proven by planting one under
      `tests/tmp/` — red naming the file, removed, green). `ignoreErrors` stays out of the
      config; the policy is in `phpstan.neon.dist`'s header.

## Definition of Done

- [x] CI runs the analyser on every PR and on `main`. — both workflow files carry the job; the
      forge leg arms with the image rebuild the lock change requires (operator act, named in the
      job), the mirror leg runs from the first run after merge.
- [x] The `ContentProvider` / `Provider*` covariance is checked statically, not only by
      `tests/core/modules/ContentProviderShapeTest.php`. — the fixture above (subtask 4):
      `method.childReturnType` names the covariance break.
- [ ] The baseline is smaller after the first real fix than it was at adoption. — open by design:
      the adoption baseline (62 entries) already reflects the first run's fixes (below); further
      shrinking is the debt-paydown work the list records.
- [x] A new layer package cannot ship a class that violates the contract without a red job. —
      `modules/` and `extensions/` are in the analysed paths; a contract-violating package fails
      the analyser (fixture-proven), and the gate test runs in the PHPUnit job wherever phpstan
      is vendored.

## Notes

- Do not turn this into a style tool. The value is the layer seam, the manifest/provider
  contracts and the security boundaries — not whitespace.
- If the chosen tool cannot run in the Gitea runner's offline dependency posture (QUALITY-09),
  a local-only pre-push hook is not a gate; record that as a decision instead of pretending. —
  it can run offline once vendored: phpstan is a dev dependency in `composer.lock`, and the
  runner image bakes the vendor tree. No decision record needed — the posture is unchanged, the
  image content arrives with the rebuild the lock change requires anyway.

## The first run paid for itself (findings fixed in this PR, red-first where behaviour is involved)

The gate's first analysis was not a style report — it found defects:

1. **`logger()` promised eight levels, `Log` implements five** — `logger('notice')` resolved a
   method that does not exist: a runtime fatal on a path the docblock never named. Allow-list
   narrowed to the five; `LoggerLevelContractTest` pins the set in both directions.
2. **`field-group-registry.php` called a class that does not exist** — `YamlParser::parse()`
   resolved as `gestalt\YamlParser`; the class is `gestalt\utils\YamlParser`. Latent because the
   shipped tree carries no example groups — the first admin who adds one hits a fatal. `use`
   statement added; `FieldGroupRegistryTest::testLoadReadsGroupFilesFromDisk` exercises the file
   path through a scratch directory (decisions 0014/0016).
3. **`Updater::checkPhpVersionCompatibility()` read `self::CACHE_KEY` — undefined.** The key
   lives in `UpdateChecker` (extracted by QUALITY-08 split 6) and was `private`; the reader's
   `self::` reached a constant Updater never had — a runtime Error on the live update path
   (`updater.php:433`, before any download). `UpdateChecker::CACHE_KEY` is public now (the
   writer/reader contract); `UpdaterPhpVersionCompatibilityTest` pins visibility + verdict.
4. **`FILE_PATH_PATTERN` was a broken regex** — an unescaped `/` inside the character class
   terminated the pattern ("Unknown modifier '-'", measured: false for every input), and the
   pattern also demanded a leading dot. Every third-party manifest with `main: index.php` — the
   shape the field exists for — would be refused "contains invalid characters". Latent for the
   bundled demos (no `main` field). Fixed to `#^[a-zA-Z0-9_./-]+$#`;
   `ManifestValidatorMainPathTest` pins the answer (4 tests).
5. **`Events::dispatch()`'s docblock claimed `array`, the signature is `mixed`** — the payloads
   that actually flow are objects (extension dispatches) and strings (the `page.html` filter).
   Docblock corrected; the gate now pins docblock/signature agreement.
6. **`startSession()` carried `\PHP_SESSION_DESTROYED` — a constant PHP does not define.**
   `defined()` measured false; evaluating the comparison throws. Dead in production (the session
   is active when `startSession()` runs — the `PHP_SESSION_ACTIVE` guard returns first), but a
   landmine on any path where it is not. The branch is removed; the final NONE block covers the
   case with the secure cookie params.
7. **The `auth()` global helper was dead and broken** — zero callers in the whole tree, and its
   body returned an anonymous class where the signature promises `Auth`: a TypeError on every
   call. Removed.
8. **13 case mismatches** (`gestalt\field`, `gestalt\blueprint`, `gestalt\collection`,
   `gestalt\entry` in phpdoc and type hints) — PHP resolves them case-insensitively, so they
   worked; the references are now correct.
9. **`Extension::REQUIRED_FIELDS`** — a private constant with zero references: removed.
10. **`strval::class` in `password/panel.php`** — `::class` on a function name evaluates to the
    string `"strval"` (works, misleads): replaced with the string literal.

Recorded, not fixed: `field-group-registry.php` carries a dead line
(`$slug = rtrim(substr($safeName, 0, -4), 'a')` immediately overwritten by the `preg_replace`
below it) — a follow-up for the file's next touch, not this gate's.

## The baseline's content (the debt the ratchet now records)

79 errors at adoption (level 5), 62 entries. The families, so the next reader knows what the
list holds: redundant `??`/`is_array` checks on already-narrowed values (~30), defensive
`?->` on non-nullable provider results (router ×5), `new static()` in singleton-shaped classes
(×5), always-true/false comparisons that are dead defensive checks (×7), phpdoc-vs-inference
mismatches around `fieldsOnDisk()`/`roots()` (×3 — the declared contracts are the callers'
shape; the inference disagrees), `spl_autoload_register`'s stub vs the house loader's bool
return (×1, runtime-correct), and the rest. These are debt, not approval: each entry is a
removal candidate, and the ratchet refuses both regrowth and staleness.

## Scope boundary, recorded

`api/` is deliberately outside the analysed paths: its endpoints resolve domain classes through
the runtime alias seam (Decision 0038 — 33 names in `api/bootstrap.php`), which no static config
sees without mirroring the runtime bootstrap. The endpoints' wire shape is pinned by the
Playwright suite and `ApiGateCoverageTest` meanwhile. Re-point this gate at `api/` when ARCH-11
pays the seam down — the row's `removedBy` names this gate as a consumer.
