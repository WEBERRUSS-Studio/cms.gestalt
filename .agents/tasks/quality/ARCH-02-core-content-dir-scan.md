# ARCH-02: Core stops scanning the content directory

> **Priority:** 🟠 P1 | **Status:** 🟡 In progress (branch `refactor/arch-02-core-stops-content-scan`, PR → `main`)
> **Created:** 2026-12-08 | **Evidence base:** measured 2026-12-08 on `main` @ `d17aaa00`
> **Source:** `.agents/notes/architecture-iteration-plan.md` § 4, Iteration 1; Decision 0031 § 2
> **Related:** [PILLAR-08](../pillars/PILLAR-08-wiring-decoupling.md) (the contract this extends)

The boundary test is green and the allow-list is empty, but Core still knows the **shape of
the content store** in one place: `core/router.php` builds the page list itself. Measured:

- `core/router.php:218` — `$contentCacheKey = 'content_directories';`
- `core/router.php:225` — `foreach (scandir($contentDir) …)` over `CONTENT_DIR`, building the
  page directory list and caching it for an hour.

`CoreBoundaryTest`'s own comment names this as a known finding and deliberately keeps it out of
`PACKAGE_CACHE_KEY_ROOTS` so a half-move cannot pass. That was the right call at the time; the
finding is now the largest remaining piece of domain knowledge in Core.

## Subtasks

- [x] 1. Move the directory listing behind the provider contract: a method that answers the
      page directories for the current request (or the `ProviderPage` list the router needs),
      implemented in `modules/content`. — `ContentProvider::pageDirectories(): list<string>`
      (absolute paths, stable order), implemented by `ContentDomainProvider` delegating to
      `Page::contentDirectories()`; the router only matches `NN.slug` names against it.
- [x] 2. Move the cache key with it. The module writes and forgets the key; Core must not name
      it (the rule `CoreBoundaryTest::PACKAGE_CACHE_KEY_ROOTS` already encodes, once the key is
      added to the list). — The scan, the key `content_directories`, the 1-hour TTL and the
      rebuild-on-bad-shape all sit in `Page::contentDirectories()` now; `grep` for
      `content_directories|CONTENT_DIR|Cache::` in `core/router.php` returns **0**.
      One shape decision measured while moving: the key outlives its own format change (old
      entries hold bare names), so a cached list that is not absolute paths rebuilds instead of
      404-ing for its TTL — pinned by `ContentDirectoryListingTest`.
- [x] 3. Keep the public behaviour identical: same page order, same home-page rule, same
      1-hour cache semantics unless a test proves the difference is intended. — scandir order
      and dot-skip kept verbatim (`ContentDirectoryListingTest` pins order, absolute-ness,
      dot-skip); all 38 Router tests green unmodified; live on the worktree route: home 200
      (14 571 B, second request served from the module's cache), `about` 200, garbage 404,
      panel 200.
- [x] 4. Add the key root to `PACKAGE_CACHE_KEY_ROOTS` (and to the non-vacuity expectation) so
      Core naming it again fails a test. — Added; red-first **measured before the move**: rule
      2c failed naming `core/router.php -> "content_directories" (cache key owned by a
      package)`, green after it.

## Definition of Done

- [x] `core/router.php` contains no `CONTENT_DIR` scan and no `content_directories` literal. —
      0 occurrences (token-level rule 2c green with the key in the list).
- [x] `CoreBoundaryTest` fails if either returns — proven red-first. — Measured (see subtask 4).
- [x] No URL changes; E2E suite unmodified and green. — No route code semantics changed; the
      E2E specs were untouched; the CI E2E job on this PR's head is the proof.
- [x] `core/` line count drops by the moved code (record the number; no arbitrary target). —
      `core/router.php` 524 → **509** lines (−15); `core/modules/content-provider.php` +12
      (the contract method + its docblock — mechanism, not data). `routeFrontend` fell 111 →
      96 and `code-length.txt` was corrected in the same change, the ratchet working against
      its author.

## Notes

- A registry with **no** content provider must still degrade in a defined way
  (`RouterWithoutContentProviderTest` already pins the seam). The moved listing must keep that
  test meaningful.
- This is not a re-litigation of Decision 0031. It is the last mile of § 2.
