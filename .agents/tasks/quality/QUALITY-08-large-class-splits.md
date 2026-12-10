# QUALITY-08: Split the five largest classes along their existing seams

> **Priority:** 🟠 P1 | **Status:** 🟡 Partial — splits 1+2 landed (PR #91), split 3 (`blueprint`) landed 2026-12-09, split 4 (`entry` filename grammar) landed 2026-12-09, split 5 (`extension-manager` event wiring) landed 2026-12-09, split 6 (`updater` check side) landed 2026-12-09, split 7 (`updater` backup seam) landed 2026-12-09, split 8 (`entry` lifecycle, the stateless file seams) merged 2026-12-09 (PR #122), the `updater` apply side landed 2026-12-09 (PR #124, net-first harness per the resumption point); what remains named: the apply side's download-network phases (UPDATE-01, platform/keys = operator act)
> **Created:** 2026-12-07 | **Evidence base:** measured 2026-12-07 on `main` @ `1276762c` —
> `core/extensions/extension-manager.php` 1 346, `modules/content/src/entries/blueprint.php`
> 1 313, `core/security/auth.php` 1 288, `modules/content/src/entries/entry.php` 1 237,
> `core/update/updater.php` 1 158 lines
> **Source:** second architecture pass, 2026-12-07; Decision 0031 § 3

The boundary test proves that Core names no module — it does not make the classes small.
These five are the largest non-test files in the tree, and between them they carry most of
the 43 open entries in `tests/baselines/code-length.txt`. Decision 0031 § 3 already names
the `auth.php` seam ("mechanism stays, panel-user domain may become `modules/users/` later")
and records it as deferred; the other four have no such decision, only size.

## Subtasks

- [x] 1. **Start where no decision is deferred** — `extension-manager`, `blueprint`, `entry`,
      `updater`. For each, write down the existing seams (what the class already groups:
      discovery vs. lifecycle vs. settings; parse vs. validate vs. form schema) before
      cutting.
      — `extension-manager` seam table measured 2026-12-09 @ `fd7c28b1` (1 346 lines):
      **(a) deletion backup + tree ops** — four privates, one dependency (`extensionsDir`,
      only to derive `.backups/extensions`), one caller (`delete()`) → **cut, split 1**;
      **(b) activation-state persistence IO** — settings file read/write (C39 read-shape,
      C19 atomic write) + per-user state file IO; the POLICY on top (merge semantics,
      multi-user fallback, activation rules) changes for activation reasons, the IO for
      storage reasons → **IO cut, split 2; policy stays**; **(c) event wiring** —
      `dispatchEvent`/`filterEvent`/`loadManifestHooksForEvent`/`requireHookFile`/
      `loadHookFile`/`register`/`unregisterExtensionHooks` (~300 lines) — cohesive, but the
      register/unregister pair is called from the activation lifecycle; next split of this
      class, recorded not cut; **(d)** discovery/verification/drift + the public settings
      API stay as the manager's actual job. Seams for `blueprint`/`entry`/`updater` are
      written down when their split PR starts (the seam analysis must be read against the
      file as it then is — #86 already touches `blueprint`).
      — `blueprint` seam table measured 2026-12-09 @ `032efe71` (1 324 lines, 39 methods):
      **(a) the validation rules** — `validate()` plus 13 `validate*` privates, the two
      `ACCEPT_*` constant maps and `acceptAllows()`; 448 lines that change when a field
      type gains a constraint, carrying one piece of state (`$fields`) and one caller →
      **cut, split 3**; **(b) parse/normalize** — `parse()`, `isSimpleFieldsArray()`,
      `makeFieldDefinition()`, `humanize()` (the format of a blueprint file changes);
      **(c) the accessor block** — 14 `field*`/`is*`/`options()` readers, one per field
      property, which change when a property is added; **(d) form schema** (62 lines,
       baseline-listed) and **`toFileFormat()`**, which change for the panel/file shape.
      (b)+(c)+(d) stay in `Blueprint` for now: (b) and (c) are one 891-line file that is
      still over the 600 ceiling, so the next cut of this class is named, not skipped.
      — `entry` seam table measured 2026-12-09 @ `098e33a5` (1 216 lines, after QUALITY-25):
      **(a) the filename grammar** — `parseFilename()`, the two locale suffix regexes in
      `getAvailableLocales()`, the `{date}.{slug}.{locale}.md` construction in
      `cloneToLocale()` and `deleteTranslationFile()`, the variant pattern in
      `deleteAllVariants()`, the default-locale filenames in `defaultLocaleFilePath()`:
      **six copies of one grammar, zero instance state** → **cut, split 4**;
      **(b) the locale lifecycle** — `getAvailableLocales()` orchestration, `cloneToLocale()`
      (copies `$this->fields` into a `new static(...)`, saves), `loadDefaultLocaleFields()` /
      `defaultLocaleFilePath()` (merge into `$this->fields`, `$fallbackLoaded` state): it
      mutates instance state and constructs `Entry`s — a collaborator would re-implement
      `Entry` in miniature → **named, not cut**; **(c) the deletion lifecycle** —
      `isTrashed`/`trash`/`delete`/`deleteTranslationFile`/`deleteAllVariants`/`saveAs`
      (:887–1042, ~156 lines): `TrashedEntry`, revisions, cache, `Log` — collaborator-heavy,
      changes for recoverability reasons → **named, not cut**; **(d) cache + revision block**
      — `recordRevision`/`invalidateCache`/`invalidateTemplateCaches`/`getCollectionName`
      (~74 lines): the cache-key convention (`entry:`, `collection:entries:`, `template:`)
      is shared with other writers, so the cut would move a convention, not a block →
      **named, not cut**; **(e) the write grammar** — now shared through `core/helpers.php`
      (QUALITY-25), the delegations stay delegations; **(f) what stays listed**: `toArray`
      109, `save` 96, `sanitizeFields` 59 — worked off one at a time per the baseline's own
      rule.
- [ ] 2. **Characterization tests first** where coverage is thin; the suite is the net, but
      a pure move still needs a test that pins the public behaviour before it moves.
      — For splits 1+2 the net was already owned by `ExtensionDeleteTest` (backup tree
      asserted at `:83`) and `ExtensionSettingsReadTest` (C39 behavior + static tripwire) —
      both ran UNCHANGED green across the moves except the static tripwire, which moved
      with the code it guards (`readSettings()` in `extension-state-store.php` now carries
      the C39 pattern, same strictness). New direct seam tests written red-first:
      `ExtensionBackupTest` (5), `ExtensionStateStoreTest` (4).
      — For split 3 the net is the existing blueprint suite — `BlueprintTest`,
      `BlueprintAcceptTest`, `BlueprintFieldErrorsTest`, `BlueprintStructureSchemaTest`,
      `StructureFieldRoundtripTest`, `PageBlueprintRulesTest` — which already drives the
      public `Blueprint::validate()`, and it ran UNCHANGED (268 tests green in
      `tests/modules/content`). Measured, not assumed: a stubbed delegator makes 5 of
      THOSE tests red, so the net really covers the moved code; a reworded rule message
      does NOT, which is why `BlueprintValidatorTest` (9 tests, written red-first) pins
      the messages and the `fieldErrors` shape directly.
      — For split 4 the existing net was **empty where it mattered, measured**:
      `getAvailableLocales()`, `cloneToLocale()` and `deleteTranslationFile()` had no direct
      test at all (grep: only `entry.php` and the API endpoints that call them). So
      `EntryLocaleBehaviourTest` (4 tests) was written FIRST and ran green on the untouched
      `main` — it pins the public behaviour through `Entry` only — and ran UNCHANGED green
      after the move. `EntryFilenameTest` (11 tests) is the red-first seam test: written
      against `EntryFilename`, which did not exist yet (5 of its assertions failed on
      `Class not found` before the implementation landed).
- [ ] 3. **One class per PR, pure moves** — no behaviour change, no rename of public
      methods, FQCNs unchanged where they are contract (Decision 0031 § 2). Each split
      shrinks the baseline by the entries it resolves.
      — This PR = one class (`extension-manager`), two cuts: `core/extensions/extension-backup.php`
      (new `ExtensionBackup`) and `core/extensions/extension-state-store.php` (new
      `ExtensionStateStore`); manager 1 346 → 1 156 lines, public API untouched, the private
      accessors keep their names so all call sites are unchanged. Two scan-follows-code
      updates with anti-dodge companions: `TempFileHardeningTest::TARGETS` swapped the
      manager for the state store AND a new test asserts the manager is no longer a temp
      writer (the swap reflects the code, not an escape). The reflection-constructed test
      instance (no constructor) forced the store to bind the CURRENT paths per call —
      recorded in the accessor's comment. `activate 99`/`deactivate 52` baseline entries
      unchanged (their bodies only lost one internal line each). Remaining: (c) event wiring
      + the other three classes — row stays open.
      — **Split 3, 2026-12-09:** one class (`Blueprint`), one cut. The move is verified
       verbatim, not claimed: `git show origin/main:...blueprint.php`, the same marker pair,
       448 lines moved → **0 diff lines**. Public contract untouched, `validate()` is a
      three-line delegator, `validateEntryData()` keeps its conditional-field filter and
      calls it. `code-length.txt`: `acceptAllows 54` follows the body to the new path (the
      stale-entry direction of the ratchet forces the swap, so an unnoticed duplicate or a
      lost entry both go red). `file-length.txt`: `blueprint.php` 1 324 → 891; the new file
      is 479 lines, under the ceiling, so it is not listed.
      — **Split 4, 2026-12-09:** one class (`Entry`), one cut. The filename grammar moved
      to `modules/content/src/entries/entry-filename.php` (new `EntryFilename`, 214 lines,
      under the ceiling): `parse()`, `availableLocales()` (+ `scanByStableId()`),
      `withLocale()`, `withoutLocale()`, `variantPattern()`, and the two locale constants.
      Every regex and construction is **byte-identical** to the copy it replaces — pinned by
      `testTheVariantPatternIsByteIdenticalToTheInlineOne` against the exact `preg_quote`
      output the inline code produced. `entry.php` 1 216 → **1 139** (−77); the six call
      sites delegate, the 13 `parseFilename()` callers are untouched. Two measurements the
      move made, both recorded not hidden: the dead `$baseName` local the old
      `getAvailableLocales()` body opened with (assigned, never read — one occurrence in the
      file) is **deleted with the record**, and the moved body measured **59 lines** — over
      the 50 limit, and the baseline may only shrink — so the secondary scan came out as
      `scanByStableId()` (48 + 27, behaviour identical, order preserved). Baselines:
      `code-length.txt` loses `deleteAllVariants 51` and `getAvailableLocales 56` (both now
      inside the limit — the stale-entry direction of the ratchet forced the deletions);
      `file-length.txt` `entry.php` 1 216 → 1 139. Five mutations measured red: locale regex
      re-inlined in `entry.php` (tripwire), region option dropped from `variantPattern` (2),
      `parse()` accepting any suffix (1), `scanByStableId()` blind (1), `withLocale()`
      dropping the date (1). The move also **found** a bug and filed it instead of fixing
      it: the secondary scan searches for `"source_id: {$id}"`, a shape no CMS writer ever
      produces → [QUALITY-26](QUALITY-26-source-id-scan-shape.md), pinned as-is by
      `testAvailableLocalesFindsOrphanedTranslationsByStableId`.
      — **CI caught a test defect the local run could not** (run 5415, PR #105): the
      three config-dependent `EntryFilenameTest` tests read the AMBIENT config
      (`parse()` checks `locale.available_locales`), and `site/config.php` is
      gitignored — CI has none, the ambient config says `['en']`, `de` is not a
      configured locale there. Three tests green on a machine with a config, red
      on CI, one run apart. The fix does not weaken the tests: each file
      now pins the locale world it tests against through the ClientIpTest
      reflection seam (saved and restored per test), and `EntryLocaleBehaviourTest`
      got the same pin, because its "base file contributes the default locale"
      assertion reads the ambient default too. The pin is INLINED in both files on
      purpose — a second attempt put it in a shared `tests/Support` class and that
      class cannot autoload from a worktree whose vendor is the main checkout's
      (PSR-4 `$baseDir` resolves through the symlink; the classmap is dumped with
      `optimize-autoloader`): measured, 15 errors, one per test of the two files.
      The characterisation net's ASSERTIONS are unchanged; only the environment
      it runs in is now owned by the file. The skip-count difference seen in the
      same runs is NOT config-related and NOT this PR: run 5413 (green, before
      this branch) skipped 16 on CI like 5415, while a local run with
      site/config.php removed still skipped only 4 — the delta is the CI image
      (PHP 8.4), measured, left alone.
      — For split 6 the thin coverage was MEASURED, not assumed: no test called
      `checkForUpdates()` before this row's split (grep: the existing update tests
      drive `UpdateChannel` directly or the guard refusals). `UpdateCheckBehaviourTest`
      (6 tests) was written FIRST through `Updater`'s public API only and ran green on
      the untouched main; `UpdateCheckerTest` (6) is the red-first seam net (every test
      failed with `Class not found` before the implementation). Both files pin their
      offline world per test — an empty `update.platform_url` makes
      `PlatformClient::fromConfig()` throw before any socket opens (measured), so a
      path that reaches the platform fails fast and a path that does not is provable by
      its payload. The QUALITY-26 config seam is inlined in both (the lesson applies to
      every file that reads config, not just locale tests).
      — For split 7 the thin coverage was again MEASURED: no test reached
      `createBackup`/`restoreBackup`/`rollback`/`getBackups` before this row's split
      (the update tests drive the channel or the guard refusals; the apply side's
      happy paths are untouched). `UpdateBackupBehaviourTest` (6 tests) was written
      FIRST — layout of a real backup, the round trip (modify a backed-up file,
      restore, byte-identical), the rollback orchestration (latest-wins made
      OBSERVABLE with per-backup markers, the log entry, both guard answers), the
      backup list — and ran green on the untouched main. `UpdateBackupTest` (4) is
      the red-first seam net. One finding about the NET, recorded because it cost a
      measurement: the first run died on a typo'd assertion BETWEEN writing the
      round-trip marker and restoring it — the marker stayed in the tree and the next
      run faithfully pinned the dirtied world (the assertions are self-consistent:
      backup-after-dirt, restore-to-dirt). The net now saves and restores its write
      targets unconditionally in tearDown — proven with an injected mid-test failure:
      the test errored, the tree came out clean (PHPUnit runs tearDown after a failed
      test, so the guard covers the incident class).
      — **Split 5, 2026-12-09:** one class (`extension-manager`), one cut — seam (c),
      the event wiring: `dispatchEvent`/`filterEvent`, the lazy manifest-hook loading
      (`loadManifestHooksForEvent`, `requireHookFile`, `loadHookFile` + the two
      process-global caches), and the register/unregister pair moved VERBATIM into
      `ExtensionHookWiring` (280 lines, under the ceiling); the manager keeps the
      public entry points — the name stays, every event call site reads through them —
      and delegates to a wiring instance bound per call, the `stateStore()` shape.
      1 156 → 972. Pure move: the net is the existing hook tests (22 green on the seam
      before any mutation), three mutations against the wiring all red (read-once cache
      removed → 3, guard kept → 2, `Events::on` dropped → 6). Two findings recorded not
      hidden: the orphaned "Reset the loaded state (for testing)." docblock documented a
      reset helper that does not exist in the file — the tests' reflection reset
      retargets to the wiring class, the only test change; and the factory binds the
      extension snapshot eagerly — observable only if `discover()` wrote settings, which
      it does not (measured: a pure read plus an idempotent mkdir). Remaining: the
      `entry` lifecycle cuts + `updater` — row stays open.
      — **Split 6, 2026-12-09:** one class (`updater`), one cut — the CHECK side, the
      safe half of the highest-risk class (the row's note: the updater split is LAST,
      after behaviour is pinned; the apply side is not pinned yet and stays put).
      `checkForUpdates`/`channelResult`/`cacheIsFresh`/`withStaleness`/`formatCheck`/
      `releaseNotes`/`checkForUpdatesCached`/`hasUpdateAvailable`/`latestVersion` +
      `currentVersion` (the version read travels with the payloads that carry it) +
      the two cache constants moved VERBATIM into `UpdateChecker` (279 lines); 12/12
      blocks byte-identical against `git show HEAD:`. The manager keeps the public
      names — every update call site (api/update/*, api/site.php) reads through them —
      and delegates to a stateless per-call checker. 1 158 → 1 003. Mutations M1–M4
      (fresh-cache logic, stale flag, notification short-circuit, message) each 2 red
      across BOTH nets, restored green.
      — **Split 7, 2026-12-09:** one class (`updater`), one cut — the BACKUP seam,
      the first step into the apply side (the row's note: the updater split is LAST,
      after behaviour is pinned; split 6 pinned the check side, this one pins and
      moves the backup tree ops). `createBackup`/`restoreBackup`/`getBackups`/
      `copyDirectory` + the `backupDir` property and its constructor derivation moved
      VERBATIM into `UpdateBackup` (203 lines); 6/6 blocks byte-identical against
      `git show HEAD:` (createBackup: docblock+body verbatim, signature private→public
      — the store is the collaborator and the manager keeps a PRIVATE delegator, so
      the behaviour net's reflection helper needed no retarget). The manager keeps the
      public names — api/update/log.php and rollback.php read through them — and
      delegates to a stateless per-call store; `rollback` stays in `Updater` (it joins
      the backup with the update LOG — a different reason to change) and reads the
      directory through the store's `directory()` accessor, guards verbatim.
      1 003 → 893. Mutations M1–M4 (directory accessor, restore guard, list rsort,
      rollback latest-wins rsort) all red, restored green.
- [ ] 4. **`auth.php` follows 0031 § 3**: if the user domain is split into `modules/users/`,
      that is its own decision record plus a PR — not a drive-by in this row.

## Definition of Done

- [ ] Each split PR is a pure refactor; PHPUnit green; no public contract changed.
- [ ] `tests/baselines/code-length.txt` shrinks by the resolved entries (the ratchet's
      stale-entry direction proves the shrink is real).
- [ ] The four non-deferred classes are each below the largest acceptable size defined by
      QUALITY-07 (or the remaining debt is listed with a reason).

## Notes

- Do not split by line count. Split where the class already changes for different reasons;
  a mechanical 600/600 cut creates two classes that still need each other.
- `updater.php` is the highest-risk path (network + filesystem + code replacement); its
  split should be the last, after the behaviour is pinned by the existing update tests.

## Progress (2026-12-09, split 3 — `blueprint`)

| number | before | after |
| --- | --- | --- |
| `modules/content/src/entries/blueprint.php` | 1 324 lines | **891** |
| `modules/content/src/entries/blueprint-validator.php` | — | 479 (new, under the 600 ceiling) |
| moved lines, verified byte-for-byte | — | **448, zero diff** |
| `code-length.txt` entries resolved | — | 0 moved path-only (`acceptAllows 54`) |
| PHPUnit | 2 137 tests | **2 146** (+9 direct seam tests), 4 skipped |

Seam chosen by **why it changes**: a rule here changes for constraint reasons,
`Blueprint`'s parse code for file-format reasons, its accessors for field-property
reasons. The rule block carried one piece of state (`$fields`) and one caller — the
shape this row cuts on. Bodies moved verbatim: `protected` stayed `protected`, the
messages are the existing contract, `ACCEPT_MEDIA_EXTENSIONS` /
`ACCEPT_SUBTYPE_EXTENSIONS` moved with the only method that reads them.

The characterization net is the existing suite — `BlueprintTest`, `BlueprintAcceptTest`,
`BlueprintFieldErrorsTest`, `BlueprintStructureSchemaTest`,
`StructureFieldRoundtripTest`, `PageBlueprintRulesTest` — all **unchanged**, 268 tests
green in `tests/modules/content`. The new `BlueprintValidatorTest` covers the seam
directly, and it is not decoration:

| check | result |
| --- | --- |
| red-first | written against the pre-split file: the nine tests describe the seam that did not exist yet — they failed on `BlueprintValidator` not being a class, and the delegation test is the one that could not exist before |
| move is verbatim | 448 moved lines diffed against `git show origin/main:` → 0 diff lines |
| mutation: `validate()` returns a stub instead of delegating | 6 red — 1 new + 5 from the **untouched** existing suites (the net is real) |
| mutation: a rule message reworded | the existing suites stay green (measured, and stated because it is uncomfortable: they do not pin that string) — the new seam test goes red. That is the difference between the net and the new tests |
| mutation: a private copy of `validateEmail()` left in `Blueprint` | `testTheRulesDoNotLiveInTheBlueprintAnymore` red — a delegator that keeps a duplicate is refused |
| mutation: validator constructed empty | existing `BlueprintAcceptTest` red — the `$fields` handover is guarded |

Writing the test found a behaviour that is **not** this row's business: `date` accepts
`2024-02-31`, because the calendar half of the rule is `strtotime() === false` and
`strtotime()` rolls the day over. The split pins that as-is (with a comment naming the
new row) instead of quietly fixing it — the hole is **QUALITY-24**, with the fix shape
and the measured table.

## Progress (2026-12-09, split 4 — `entry` filename grammar)

| number | before | after |
| --- | --- | --- |
| `modules/content/src/entries/entry.php` | 1 216 lines | **1 139** |
| `modules/content/src/entries/entry-filename.php` | — | 214 (new, under the 600 ceiling) |
| copies of the locale/filename grammar inside `entry.php` | 6 | **0** (tripwire-tested) |
| `code-length.txt` entries resolved | — | 2 (`deleteAllVariants 51`, `getAvailableLocales 56`) |
| PHPUnit | 2 156 tests | **2 171** (+15: 11 seam + 4 characterisation), 4 skipped |
| Jest | — | 504 passed, unchanged |
| HTTP on the branch route | — | `/`, `/about/`, `/news/` 200; `api/entries`, `api/search`, `api/cache` 401; no 500 |

Seam chosen by **why it changes**: the grammar changes when the FILENAME FORMAT
changes — nothing else in `Entry` does. The other four seams (locale lifecycle,
deletion lifecycle, cache+revision block, write grammar) are recorded on subtask 1
with the reason each is not cut today. The characterisation net
(`EntryLocaleBehaviourTest`) was written before the move and ran green on the
untouched `main`; the grammar net (`EntryFilenameTest`) was red-first.

## Progress (2026-12-09, split 5 — `extension-manager` event wiring)

| number | before | after |
| --- | --- | --- |
| `core/extensions/extension-manager.php` | 1 156 lines | **972** |
| `core/extensions/extension-hook-wiring.php` | — | 280 (new, under the 600 ceiling) |
| PHPUnit | 2 175 tests | **2 175** (pure move — the net is the existing hook tests), 4 skipped |
| Mutations, against the wiring class | — | M1 read-once cache removed → 3 red; M2 unregister keeps the (extension, event) guard → 2 red; M3 `Events::on` dropped → 6 red; restored green |
| HTTP on the branch route | — | `/`, `/about/`, `/news/` 200; `api/entries`, `api/search`, `api/cache` 401; no 500 |

The seam is the one subtask 1's table recorded as "(c) event wiring": `dispatchEvent`/
`filterEvent`, the lazy manifest-hook loading (`loadManifestHooksForEvent`,
`requireHookFile`, `loadHookFile` + the two process-global caches), and the
register/unregister pair the activation lifecycle calls — ~230 lines with one
dependency story (the activated extensions and their settings) and two hard-won
shapes (C34 read-once cache, C46 guard release). Bodies moved verbatim into
`ExtensionHookWiring`. The manager keeps the public entry points — the name stays,
every event call site (`file-service`, `response`, `str`) reads through them — and
delegates to a wiring instance bound per call, the same shape as `stateStore()`
since split #2; the per-call binding is load-bearing (`getAll()` reflects
install/uninstall, settings are a file read — a cached wiring could carry a stale
world). `activate()`/`deactivate()` keep their line counts (the calls only gained
the factory prefix), so the `code-length.txt` entries at 99/52 stay honest.

Two findings, recorded not hidden:

- An **orphaned docblock** — "Reset the loaded state (for testing)." sat above
  `isActiveForUser()` with no method between: documentation of a reset helper that
  does not exist in this file. The tests reset the process-global caches by
  reflection — mechanism unchanged, target retargeted to the wiring class
  (`ImgAltExtensionTest::resetProcessGlobals`). The dead docblock leaves with the
  split; no test was changed except that retarget.
- The **order** of the two dependency reads inside the lazy path is preserved:
  settings first, then the extension set. The per-call factory binds the extension
  snapshot eagerly, which is observable only if `discover()` wrote settings — it
  does not (measured: a pure read plus an idempotent mkdir), so the move is
  behaviour-preserving at the seam.

## Progress (2026-12-09, split 6 — `updater` check side)

| number | before | after |
| --- | --- | --- |
| `core/update/updater.php` | 1 158 lines | **1 003** |
| `core/update/update-checker.php` | — | 279 (new, under the 600 ceiling) |
| moved blocks, verified byte-for-byte | — | **12/12 zero diff** (10 methods + 2 constants, against `git show HEAD:`) |
| `code-length.txt` | — | unchanged — all four listed entries (`applyUpdate 228`, `createBackup 52`, `downloadUpdate 81`, `isUserOwnedFile 58`) are apply-side, untouched |
| PHPUnit | 2 175 tests | **2 187** (+12: 6 behaviour + 6 seam), 4 skipped |
| Mutations, against the checker | — | M1 fresh-cache logic → 2 red; M2 stale flag → 2 red; M3 notification short-circuit → 2 red; M4 message → 2 red; restored green |
| HTTP on the branch route | — | `/`, `/about/`, `/news/` 200; `api/update/check`, `api/entries`, `api/search` 401; no 500 |

The seam is chosen by **why it changes**: the check side changes for channel/payload
reasons (what the platform answers, what the panel reads, cache TTLs); the apply side
(download, staging, backup, rollback) changes for update-mechanism reasons. The row's
note makes the updater the LAST class and its split conditional on pinned behaviour —
measured, the apply side is NOT pinned (no test drives `applyUpdate`/`downloadUpdate`/
`createBackup` beyond the guard refusals), so it stays put and gets its own net first
(split 7). `currentVersion()` moved with the check side because the payloads carry the
version; `Updater` keeps the public name by delegation (rollback.php, info.php read
through it).

One observation, recorded for split 7, not fixed here (the row's rule): `downloadUpdate`
passes the `checkForUpdates()` payload to `validateUpdateManifest()`, which reads
`php_min_version` — but `formatCheck()` never emits that key, and the validator treats
it as optional, so that second guard never fires on this path. The guard that DOES
fire is the channel-side requirement filtering (`UpdateChannelTest` pins
`testRequirementThisEnvironmentDoesNotMeetIsNotOffered`). Split 7 pins the apply side
as-is and judges the dead read then.

## Progress (2026-12-09, split 7 — `updater` backup seam)

| number | before | after |
| --- | --- | --- |
| `core/update/updater.php` | 1 003 lines | **893** |
| `core/update/update-backup.php` | — | 203 (new, under the 600 ceiling) |
| moved blocks, verified byte-for-byte | — | **6/6 zero diff** (4 methods + property + constructor derivation, against `git show HEAD:`; createBackup signature private→public, doc+body verbatim) |
| `code-length.txt` | — | `createBackup 52` re-listed under the new path — the debt entry moves with the code, count unchanged |
| PHPUnit | 2 187 tests | **2 197** (+10: 6 behaviour + 4 seam), 4 skipped |
| Mutations, against the seam | — | M1 directory accessor → 3 red; M2 restore guard → 3 red; M3 list rsort → 2 red; M4 rollback latest-wins rsort → 1 red (rollback stays in the manager — only the behaviour net covers it); restored green |
| HTTP on the branch route | — | `/`, `/about/`, `/news/` 200; `api/update/check`, `api/update/log`, `api/entries` 401; no 500 |

The seam is chosen by **why it changes**: the backup tree ops change for backup-layout
reasons (what a backup carries, how a restore walks); `rollback` stays in `Updater`
because it joins the backup with the update LOG — a different reason to change. The
apply side (`applyUpdate`/`downloadUpdate`) is NOT cut by this split: it calls into the
seam through the manager's unchanged names, and the dead `php_min_version` read
(recorded by split 6) is judged when the apply side gets its own cut — the backup seam
was the first, safest step.

The behaviour net writes to the live tree BY DESIGN (a backup of the real checkout, a
restore that must bring a file back) — there is no BASE_PATH sandbox (measured:
TestEnvironment sandboxes content dirs, not BASE_PATH). The safety is the pinning:
the round-trip target is a tracked file whose constant is already loaded (the
modification is inert for the running process), the seeded backup directories are
empty or marker-only, and every write target is saved and restored in tearDown.

## Progress (2026-12-09, split 8 — `entry` lifecycle: the stateless file seams)

| number | before | after |
| --- | --- | --- |
| `modules/content/src/entries/entry.php` | 1 139 lines | **1 053** |
| `modules/content/src/entries/entry-locale-fallback.php` | — | 96 (new, under the 600 ceiling) |
| `modules/content/src/entries/entry-file-remover.php` | — | 111 (new, under the 600 ceiling) |
| copies of the `=== field` grammar inside `entry.php` | 2 (`extractFields` + `parseContentFile`'s own regex) | **1** (`parseContentFile`'s — recorded, not fixed; the shared home is `parseBlockFields`, QUALITY-25) |
| copies of the locale-filename grammar inside `entry.php` | 1 (the one split 4's six left behind — the translations report's) | **0** |
| phpstan baseline | `notIdentical.alwaysTrue` count 2 on entry.php | count 1 — the ratchet's stale direction forced the discovery: the second always-true comparison WAS the deleted copy's guard |
| PHPUnit | 2 208 tests | **2 228** (+20: 15 seam + 5 characterisation), 4 skipped |
| Mutations, against the two collaborators | — | M1 early-return → 1 red; M2 resolution order → 7 red; M3 missing-dir contract → 1 red; M4 wrong-file deletion → 3 red; M5 dedup drift → 5 red + 1 warning; restored green |
| HTTP on the branch route | — | `/`, `/panel/`, `/about/` 200; `api/search` 401; no 500 |

The row's open half after split 4. Every seam of subtask 1 was re-examined on
2026-12-09 against the split pattern (net first, then pure move, delegation,
mutations) — `entry.php` measured at 1 139 lines.

**Cut — the stateless file operations.** Two collaborators, both in split 4's
`EntryFilename` shape: stateless statics taking the entry's identity
(directory, filename, locale) as parameters, never touching instance state.

- `EntryLocaleFallback` (new): `defaultLocaleFilePath()` + the
  `loadDefaultLocaleFields()` flow. The two property writes (`fallbackLoaded`,
  `defaultLocaleFields`) stay in `Entry` — `load()` answers `null` for the
  early-return paths and the fields array otherwise. `defaultLocaleFilePath()`
  stays as a thin private delegation: it has TWO call sites (the fallback
  loader and the translations report at :598) — split 4's parseFilename-seam
  pattern keeps them unchanged.
- `EntryFileRemover` (new): the disk mechanics of `deleteAllVariants()`
  (pattern, scandir, unlink, error counting, the Log warning) and
  `deleteTranslationFile()` (path, is_file, unlink). The `exists` write and
  the cache invalidation stay in `Entry` — they are the entry's state, not the
  disk's; the collaborators answer whether anything was removed.
- `extractFields()` deleted as a duplicate: its regex + loop are identical to
  `parseBlockFields()` (core/helpers.php, QUALITY-25) — measured character-for-
  character 2026-12-09 (normalised diff: IDENTICAL). The same class already
  used both parsers for one grammar (`fieldsOnDisk()` → `parseBlockFields()`,
  `loadDefaultLocaleFields()` → `extractFields()`); the dedup is pinned by a
  differential seam test. The second call site (translations completion, :622)
  reads the shared helper directly.
- The translations report's inline locale filename (:617,
  `{$date}.{$slug}.{$locale}.md`) is split 4's seventh grammar copy —
  `EntryFilename::withLocale()` is the same ternary character-for-character
  (measured); it becomes the delegation.

**Not cut — measured 2026-12-09:**

- `cloneToLocale()` stays: it constructs AND saves an `Entry` and copies the
  protected `$fields` into the new instance. A collaborator would need either
  protected access or `set()` — and `set()` is NOT equivalent: it marks dirty,
  and the save path's dirty loop lowercases (`$merged[strtolower($name)]`), so
  a mixed-case source key would land in the file twice. A semantic change, not
  a pure move — the row's "miniature Entry" objection, confirmed by measurement.
- `delete()`/`trash()`/`isTrashed()`/`saveAs()` stay: they mutate
  `exists`/`filename`/`slug`, order the revision before the destructive
  delete, and route to `TrashedEntry` — recoverability policy, the seam's own
  recorded reason.
- The cache+revision block (`recordRevision`/`invalidateCache`/
  `invalidateTemplateCaches`/`getCollectionName`) stays: the key convention is
  shared with other writers — measured 2026-12-09: `collection:entries:` /
  `collection:published:` also in `collection.php:382-383`, the
  `template:<md5>:<slug>` shape also in `renderer.php:134,165`. Cutting it
  moves a convention, not a block; consolidating it is a cross-class change,
  outside this row's one-class shape.

**Recorded, not fixed (pure-move discipline):**

- `extractFields()`' docblock claimed "Shared by the main content parser" —
  false: `parseContentFile()` carries its own copy of the same regex plus a
  legacy fallback branch — after this split it is the only copy left inside
  `entry.php`, and the shared home (`parseBlockFields`) already existed.
- `invalidateTemplateCaches()` :997 — dead guard: `$collectionName === null`
  can never hold (`getCollectionName()` answers `'unknown'`, never null).
- `invalidateTemplateCaches()` forgets `collection:entries:<c>` /
  `collection:published:<c>` WITHOUT the locale suffix, while `invalidateCache()`
  and `collection.php` use the locale-suffixed shape — no writer of the
  locale-less keys was found (grep, whole tree).
- `load()` :63 mints the `entry:` key inline — a third copy of that key shape
  inside `entry.php` (the other two: `invalidateCache()`, and the slug-shaped
  pair in `invalidateTemplateCaches()`).
- `Content::loadDefaultLocaleFields()` (content.php:315) is a parallel
  implementation in the standalone `Content` class — a Content-class
  conversation, not this row's.

The net: the fallback chain had NO direct Entry test (measured:
`ContentI18nTest` drives `Content`, not `Entry`; `EntryLocaleBehaviourTest`
covers the public deletion/clone surface) — five characterisation tests were
added to `EntryLocaleBehaviourTest` FIRST and ran green on the untouched tree.
The deletion mechanics were already pinned there
(`testDeleteTranslationFileRemovesOnlyThatLocale`,
`testDeleteRemovesEveryLocaleVariant`). The seam tests
(`EntryLocaleFallbackTest`, `EntryFileRemoverTest`) are red-first.
